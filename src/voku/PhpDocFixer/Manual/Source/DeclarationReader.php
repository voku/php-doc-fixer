<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Source;

use voku\SimplePhpParser\Model\BasePHPClass;
use voku\SimplePhpParser\Model\PHPClass;
use voku\SimplePhpParser\Model\PHPEnum;
use voku\SimplePhpParser\Model\PHPFunction;
use voku\SimplePhpParser\Model\PHPInterface;
use voku\SimplePhpParser\Model\PHPMethod;
use voku\SimplePhpParser\Parsers\Helper\ParserContainer;

/**
 * Finds everything in the stubs of php-src that needs a page in the manual.
 */
final class DeclarationReader
{
    /**
     * These extensions are only for the tests of php-src, or a template for new ones.
     */
    private const INTERNAL = '~^(?:ext/(?:zend_test|dl_test|skeleton)|(?:.+/)?tests)/~';

    private readonly string $path;

    public function __construct(string $path)
    {
        // the parser resolves the path too, e.g. if the temporary directory is a link
        $this->path = \str_replace('\\', '/', (string) \realpath($path)) . '/';
    }

    /**
     * @return array<string, Declaration> Keyed by the lower-case name.
     */
    public function read(ParserContainer $phpCode): array
    {
        $declarations = $classes = [];
        foreach ($phpCode->getFunctions() as $function) {
            $this->add($declarations, $function->name . '()', $function);
        }

        foreach ([...$phpCode->getClasses(), ...$phpCode->getInterfaces(), ...$phpCode->getEnums()] as $class) {
            $classes[\strtolower($class->name)] = $class;
        }

        foreach ($classes as $class) {
            if (!$this->add($declarations, $class->name, $class)) {
                continue;
            }
            $inherited = self::findInheritedMethods($class, $classes);
            foreach (self::findMethods($class) as $method) {
                $name = \strtolower($method->name);
                // the manual has no pages for most of the magic methods, e.g. "__serialize()"
                $isMagic = \str_starts_with($name, '__') && $name !== '__construct';
                if (!$isMagic && $method->access !== 'private' && !isset($inherited[$name])) {
                    $this->add($declarations, $class->name . '::' . $method->name . '()', $method);
                }
            }
        }

        return $declarations;
    }

    /**
     * The page of the interface or of the parent describes them, e.g. "Dom\ParentNode::append()" for "Dom\Document".
     *
     * @param array<string, BasePHPClass> $classes Keyed by the lower-case name.
     *
     * @return array<string, true> Keyed by the lower-case name.
     */
    private static function findInheritedMethods(BasePHPClass $class, array $classes): array
    {
        $parents = match (true) {
            $class instanceof PHPClass => [...$class->interfaces, (string) $class->parentClass],
            $class instanceof PHPInterface => $class->parentInterfaces,
            $class instanceof PHPEnum => $class->interfaces,
            default => [],
        };

        $methods = [];
        foreach ($parents as $name) {
            $parent = $classes[\strtolower($name)] ?? null;
            if ($parent !== null) {
                $methods += self::findInheritedMethods($parent, $classes);
                foreach (self::findMethods($parent) as $method) {
                    if ($method->access !== 'private') {
                        $methods[\strtolower($method->name)] = true;
                    }
                }
            }
        }
        // every class has its own constructor
        unset($methods['__construct']);

        return $methods;
    }

    /**
     * @return array<int, PHPMethod> Also the ones that only another declaration of the class has, because of "#if".
     */
    private static function findMethods(BasePHPClass $class): array
    {
        $methods = \array_values($class->methods);
        foreach ($class->earlierDeclarations as $declaration) {
            \array_push($methods, ...\array_values($declaration->methods));
        }

        return $methods;
    }

    /**
     * @param array<string, Declaration> $declarations
     */
    private function add(array &$declarations, string $name, PHPFunction|BasePHPClass $element): bool
    {
        $file = \str_replace('\\', '/', (string) $element->file);
        $file = \str_starts_with($file, $this->path) ? \substr($file, \strlen($this->path)) : $file;
        // php-src uses this tag for the same check in "build/gen_stub.php --verify-manual"
        if (isset($element->tagsByName['undocumentable']) || \preg_match(self::INTERNAL, $file) === 1) {
            return false;
        }

        $name = \ltrim($name, '\\');
        $declarations[\strtolower($name)] = new Declaration($name, $file, (int) $element->line);

        return true;
    }
}
