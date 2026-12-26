<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\PhpStubs;

use voku\PhpDocFixer\Type\TypeNormalizer;
use voku\SimplePhpParser\Model\PHPAttribute;
use voku\SimplePhpParser\Model\PHPClass;
use voku\SimplePhpParser\Model\PHPFunction;
use voku\SimplePhpParser\Parsers\Helper\ParserContainer;
use voku\SimplePhpParser\Parsers\Helper\ParserOptions;
use voku\SimplePhpParser\Parsers\PhpCodeParser;

final class PhpStubsReader
{
    private const LANGUAGE_LEVEL_TYPE_AWARE = 'JetBrains\PhpStorm\Internal\LanguageLevelTypeAware';

    private string $path;

    private bool $removeArrayValueInfo;

    private string $stubsFileExtension;

    public function __construct(
        string $path,
        bool $removeArrayValueInfo = false,
        string $stubsFileExtension = '.php'
    )
    {
        $this->path = $path;
        $this->removeArrayValueInfo = $removeArrayValueInfo;
        $this->stubsFileExtension = $stubsFileExtension;
    }

    /**
     * @return array
     *
     * @phpstan-return array<string, array{return: string, params?: array<string, string>}> An empty type means that the stub does not declare one.
     */
    public function parse(): array
    {
        $phpCode = $this->parseCode();

        $return = [];
        foreach ($phpCode->getFunctions() as $function) {
            $return[$function->name] = $this->readTypes($function);
        }

        foreach ($phpCode->getClasses() as $class) {
            foreach ($this->findMethods($class, $phpCode) as $method) {
                $return[$class->name . '::' . $method->name] = $this->readTypes($method);
            }
        }

        return $return;
    }

    public function parseCode(): ParserContainer
    {
        // Predefined constants in default values are still read from the running PHP, but e.g. "NIL" is deprecated there.
        \set_error_handler(
            static function (int $severity, string $message): bool {
                if (($severity & (\E_DEPRECATED | \E_USER_DEPRECATED)) === 0) {
                    return false;
                }

                return (bool) \preg_match('/^Constant .* is deprecated/', $message);
            }
        );

        try {
            // The stubs are the source of truth: with reflection the result would depend on the running PHP version, the
            // loaded extensions and even on polyfills.
            return PhpCodeParser::getPhpFiles(
                $this->path,
                [],
                [],
                [$this->stubsFileExtension],
                ParserOptions::astOnly()
            );
        } finally {
            \restore_error_handler();
        }
    }

    /**
     * @param string $phpdoc_type
     *
     * @return string
     */
    public function removeArrayValueInfo(string $phpdoc_type): string
    {
        return TypeNormalizer::removeArrayValueInfo($phpdoc_type);
    }

    /**
     * The manual also documents inherited methods, so add the ones the class does not declare itself.
     *
     * @return array<string, \voku\SimplePhpParser\Model\PHPMethod>
     */
    public function findMethods(PHPClass $class, ParserContainer $phpCode): array
    {
        $methods = $class->methods;
        $parents = [];

        $visited = [$class->name => true];
        $parentClass = $phpCode->getClass((string) $class->parentClass);
        while ($parentClass !== null && !isset($visited[$parentClass->name])) {
            $visited[$parentClass->name] = true;
            $parents[] = $parentClass;
            $parentClass = $phpCode->getClass((string) $parentClass->parentClass);
        }

        // this already includes the interfaces of the parent classes
        foreach ($class->interfaces as $interfaceName) {
            $parents[] = $phpCode->getInterface($interfaceName);
        }

        foreach (\array_filter($parents) as $parent) {
            // method names are case-insensitive
            $methods += \array_diff_ukey($parent->methods, $methods, 'strcasecmp');
        }

        return $methods;
    }

    /**
     * @return array
     *
     * @phpstan-return array{return: string, params?: array<string, string>}
     */
    private function readTypes(PHPFunction $function): array
    {
        $types = [
            'return' => $this->normalizeType(
                $function->returnType,
                $function->attributes,
                $function->returnTypeFromPhpDocSimple
            ),
        ];

        foreach ($function->parameters as $parameter) {
            $types['params'][$parameter->name] = $this->normalizeType(
                $parameter->type,
                $parameter->attributes,
                $parameter->typeFromPhpDocSimple
            );
        }

        return $types;
    }

    /**
     * @param PHPAttribute[] $attributes
     */
    private function normalizeType(?string $nativeType, array $attributes, ?string $phpDocType): string
    {
        $type = $nativeType ?? $this->findNewestLanguageLevelType($attributes) ?? $phpDocType ?? '';

        return (new TypeNormalizer($this->removeArrayValueInfo))->normalize($type);
    }

    /**
     * PhpStorm Stubs use e.g. "#[LanguageLevelTypeAware(['8.1' => 'FTP\Connection'], default: 'resource')]" instead of
     * a native type, if the type is not the same in all PHP versions.
     *
     * @param PHPAttribute[] $attributes
     */
    private function findNewestLanguageLevelType(array $attributes): ?string
    {
        foreach ($attributes as $attribute) {
            if ($attribute->name !== self::LANGUAGE_LEVEL_TYPE_AWARE) {
                continue;
            }

            $types = $attribute->arguments[0] ?? null;
            if (!\is_array($types) || $types === []) {
                continue;
            }

            \uksort($types, static fn ($a, $b): int => \version_compare((string) $a, (string) $b));
            $type = \end($types);

            return \is_string($type) && $type !== '' ? $type : null;
        }

        return null;
    }
}
