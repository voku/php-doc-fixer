<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Source;

use Symfony\Component\Finder\Finder;
use voku\PhpDocFixer\PhpStubs\PhpStubsReader;
use voku\PhpDocFixer\Type\TypeNormalizer;
use voku\SimplePhpParser\Model\PHPFunction;
use voku\SimplePhpParser\Model\PHPMethod;
use voku\SimplePhpParser\Model\PHPParameter;

/**
 * Reads the complete signatures from the stubs of php-src: PhpStubsReader only knows the types.
 */
final class SignatureReader
{
    private const EXTENSION = '.stub.php';

    /**
     * @var array<string, string>
     */
    private array $files = [];

    /**
     * @var array<string, true> E.g. "ffi::sizeof $ptr".
     */
    private array $preferReference = [];

    /**
     * @var array<string, string> E.g. "join" => "implode".
     */
    private array $aliases = [];

    public function __construct(private readonly string $path)
    {
    }

    /**
     * @return array<string, Signature|false> Keyed by the lower-case name, false if it is declared more than once.
     */
    public function read(): array
    {
        $stubs = new PhpStubsReader($this->path, true, self::EXTENSION);
        $phpCode = $stubs->parseCode();
        $ambiguous = $this->scanFiles();

        $signatures = [];
        foreach ($phpCode->getFunctions() as $function) {
            $signatures[\strtolower($function->name)] = $this->createSignature($function->name, $function->name, $function, null);
        }

        foreach ($phpCode->getClasses() as $class) {
            foreach ($stubs->findMethods($class, $phpCode) as $method) {
                $name = $class->name . '::' . $method->name;
                $declaredName = \ltrim((string) $method->parentName, '\\') . '::' . $method->name;
                $signatures[\strtolower($name)] = isset($ambiguous[\strtolower($declaredName)])
                    ? false
                    : $this->createSignature($name, $declaredName, $method, $name === $declaredName ? $this->findModifiers($method) : null);
            }
        }

        foreach ($phpCode->getInterfaces() as $interface) {
            foreach ($interface->methods as $method) {
                $name = $interface->name . '::' . $method->name;
                $signatures[\strtolower($name)] = $this->createSignature($name, $name, $method, null);
            }
        }

        return \array_replace($signatures, \array_fill_keys(\array_keys(\array_intersect_key($signatures, $ambiguous)), false));
    }

    /**
     * Finds what the parser does not know: aliases, "@prefer-ref" parameters and names that are declared more than once.
     *
     * E.g. "apache_response_headers()" has a stub for every SAPI, and "#if" can lead to different signatures. The parser
     * only keeps one of them, so there is no way to say which one the manual describes.
     *
     * @return array<string, true>
     */
    private function scanFiles(): array
    {
        $count = [];
        foreach ((new Finder())->files()->in($this->path)->name('*' . self::EXTENSION) as $file) {
            $namespace = $class = '';
            $preferReference = [];
            $alias = null;
            foreach (\explode("\n", $file->getContents()) as $line) {
                if (\preg_match('/^\s*namespace\s+([\w\\\\]+)?/', $line, $match) === 1) {
                    $namespace = isset($match[1]) ? $match[1] . '\\' : '';
                } elseif (\preg_match('/^\s*(?:(?:final|abstract|readonly)\s+)*(?:class|interface|trait|enum)\s+(\w+)/', $line, $match) === 1) {
                    $class = $match[1] . '::';
                } elseif (\preg_match('/^\s*(?:(?:final|abstract|static|public|protected|private)\s+)*function\s+&?(\w+)\s*\(/', $line, $match) === 1) {
                    $name = \strtolower($namespace . $class . $match[1]);
                    $count[$name] = ($count[$name] ?? 0) + 1;
                    foreach ($preferReference as $parameter) {
                        $this->preferReference[$name . ' ' . $parameter] = true;
                    }
                    $preferReference = [];
                    if ($alias !== null) {
                        $this->aliases[$name] = $alias;
                        $alias = null;
                    }
                } elseif (\preg_match('/@(?:implementation-)?alias\s+([\w\\\\:]+)/', $line, $match) === 1) {
                    $alias = $match[1];
                } elseif (\preg_match_all('/@prefer-ref\s+(\$\w+)/', $line, $matches) > 0) {
                    \array_push($preferReference, ...$matches[1]);
                } elseif (\preg_match('/^\s{0,4}\}\s*$/', $line) === 1) {
                    $class = '';
                }
            }
        }

        return \array_fill_keys(\array_keys(\array_filter($count, static fn (int $n): bool => $n > 1)), true);
    }

    /**
     * @param string                  $declaredName The same as the name, or the method of the parent that is inherited.
     * @param array<int, string>|null $modifiers
     */
    private function createSignature(string $name, string $declaredName, PHPFunction $function, ?array $modifiers): Signature
    {
        $parameters = [];
        foreach ($function->parameters as $parameter) {
            $parameters[$parameter->name] = $this->createParameter($declaredName, $parameter);
        }

        return new Signature(
            $name,
            $this->splitTypes($function->returnType ?? $function->returnTypeFromPhpDocSimple),
            $function->returnType !== null,
            $parameters,
            $modifiers,
            $this->aliases[\strtolower($declaredName)] ?? $declaredName
        );
    }

    private function createParameter(string $functionName, PHPParameter $parameter): Parameter
    {
        return new Parameter(
            $parameter->name,
            $this->splitTypes($parameter->type ?? $parameter->typeFromPhpDocSimple),
            $parameter->type !== null,
            $this->findDefault($parameter),
            $parameter->is_passed_by_ref === true,
            isset($this->preferReference[\strtolower($functionName) . ' $' . $parameter->name]),
            $parameter->is_vararg === true
        );
    }

    /**
     * The value of e.g. "SORT_REGULAR" would depend on the running PHP, and "UNKNOWN" is not a constant at all, so use
     * the expression from the source.
     */
    private function findDefault(PHPParameter $parameter): ?string
    {
        if ($parameter->file === null || $parameter->startFilePos === null || $parameter->endFilePos === null) {
            return null;
        }

        $this->files[$parameter->file] ??= (string) \file_get_contents($parameter->file);
        $source = \substr(
            $this->files[$parameter->file],
            $parameter->startFilePos,
            $parameter->endFilePos - $parameter->startFilePos + 1
        );

        return \preg_match('/\$' . \preg_quote($parameter->name, '/') . '\s*=\s*(.+)$/s', $source, $match) === 1 ? \trim($match[1]) : null;
    }

    /**
     * @return array<int, string>
     */
    private function splitTypes(?string $type): array
    {
        if ($type === null || $type === '') {
            return [];
        }

        // the normalizer sorts the types, but the manual uses the order of the stub
        $normalized = \explode('|', (new TypeNormalizer(true))->normalize($type));
        $order = \array_flip(\explode('|', \str_replace(['?', '\\'], ['', ''], $type)));
        \usort($normalized, static fn (string $a, string $b): int => ($order[\str_replace('\\', '', $a)] ?? \PHP_INT_MAX) <=> ($order[\str_replace('\\', '', $b)] ?? \PHP_INT_MAX));

        // "?string" is written as "string|null"
        $null = \array_search('null', $normalized, true);
        if ($null !== false) {
            unset($normalized[$null]);
            $normalized[] = 'null';
        }

        return \array_values(\array_filter($normalized, static fn (string $type): bool => $type !== ''));
    }

    /**
     * @return array<int, string>
     */
    private function findModifiers(PHPMethod $method): array
    {
        return \array_values(\array_filter([
            $method->is_final === true ? 'final' : '',
            $method->is_abstract === true ? 'abstract' : '',
            $method->access,
            $method->is_static === true ? 'static' : '',
        ]));
    }
}
