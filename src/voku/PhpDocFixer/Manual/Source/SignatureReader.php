<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Source;

use voku\PhpDocFixer\PhpStubs\PhpStubsReader;
use voku\PhpDocFixer\Type\TypeNormalizer;
use voku\SimplePhpParser\Model\BasePHPClass;
use voku\SimplePhpParser\Model\PHPFunction;
use voku\SimplePhpParser\Model\PHPMethod;
use voku\SimplePhpParser\Model\PHPParameter;

/**
 * Reads the complete signatures from the stubs of php-src: PhpStubsReader only knows the types.
 */
final class SignatureReader
{
    private const EXTENSION = '.stub.php';

    public function __construct(private readonly string $path)
    {
    }

    /**
     * @return array<string, Signature|false> Keyed by the lower-case name, false if it is declared more than once.
     */
    public function read(): array
    {
        $phpCode = (new PhpStubsReader($this->path, true, self::EXTENSION))->parseCode();

        $signatures = [];
        foreach ($phpCode->getFunctions() as $function) {
            $signatures[\strtolower($function->name)] = $function->earlierDeclarations === []
                ? $this->createSignature($function->name, $function->name, $function, null)
                : false;
        }

        foreach ($phpCode->getClasses() as $class) {
            foreach ($class->getMethodsWithInherited() as $method) {
                $name = $class->name . '::' . $method->name;
                $declaredName = $method->parentName . '::' . $method->name;
                $declaringClass = $phpCode->getClass((string) $method->parentName) ?? $phpCode->getInterface((string) $method->parentName);
                $signatures[\strtolower($name)] = $this->isAmbiguous($method, $declaringClass)
                    ? false
                    : $this->createSignature($name, $declaredName, $method, $name === $declaredName ? $this->findModifiers($method) : null);
            }
        }

        foreach ($phpCode->getInterfaces() as $interface) {
            foreach ($interface->methods as $method) {
                $name = $interface->name . '::' . $method->name;
                $signatures[\strtolower($name)] = $this->isAmbiguous($method, $interface)
                    ? false
                    : $this->createSignature($name, $name, $method, null);
            }
        }

        return $signatures;
    }

    /**
     * E.g. "apache_response_headers()" has a stub for every SAPI, and "#if" can lead to different signatures: there is no
     * way to say which one the manual describes.
     */
    private function isAmbiguous(PHPMethod $method, ?BasePHPClass $declaringClass): bool
    {
        if ($method->earlierDeclarations !== []) {
            return true;
        }

        foreach ($declaringClass->earlierDeclarations ?? [] as $declaration) {
            if (isset(\array_change_key_case($declaration->methods)[\strtolower($method->name)])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string                  $declaredName The same as the name, or the method of the parent that is inherited.
     * @param array<int, string>|null $modifiers
     */
    private function createSignature(string $name, string $declaredName, PHPFunction $function, ?array $modifiers): Signature
    {
        $parameters = [];
        foreach ($function->parameters as $parameter) {
            $parameters[$parameter->name] = $this->createParameter($function, $parameter);
        }

        return new Signature(
            $name,
            $this->splitTypes($function->returnType ?? $function->returnTypeFromPhpDocSimple),
            $function->returnType !== null,
            $parameters,
            $modifiers,
            $this->findAlias($function) ?? $declaredName,
            $this->findDeprecation($function)
        );
    }

    private function createParameter(PHPFunction $function, PHPParameter $parameter): Parameter
    {
        return new Parameter(
            $parameter->name,
            $this->splitTypes($parameter->type ?? $parameter->typeFromPhpDocSimple),
            $parameter->type !== null,
            $parameter->defaultValueSource,
            $parameter->is_passed_by_ref === true,
            \in_array('@prefer-ref $' . $parameter->name, $function->tagsByName['prefer-ref'] ?? [], true),
            $parameter->is_vararg === true
        );
    }

    private function findDeprecation(PHPFunction $function): ?Deprecation
    {
        foreach ($function->attributes as $attribute) {
            $since = $attribute->arguments['since'] ?? null;
            if ($attribute->name === 'Deprecated' && \is_string($since)) {
                $message = $attribute->arguments['message'] ?? null;

                return new Deprecation($since, \is_string($message) ? $message : null);
            }
        }

        return null;
    }

    private function findAlias(PHPFunction $function): ?string
    {
        $alias = $function->tagsByName['alias'] ?? $function->tagsByName['implementation-alias'] ?? [''];

        return \preg_match('/^@(?:implementation-)?alias\s+([\w\\\\:]+)/', $alias[0], $match) === 1 ? $match[1] : null;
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
