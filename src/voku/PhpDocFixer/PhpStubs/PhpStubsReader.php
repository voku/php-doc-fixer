<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\PhpStubs;

use voku\PhpDocFixer\Type\TypeNormalizer;

final class PhpStubsReader
{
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
        \set_error_handler(
            static function (int $severity, string $message): bool {
                if (($severity & (\E_DEPRECATED | \E_USER_DEPRECATED)) === 0) {
                    return false;
                }

                return (bool) \preg_match('/^Constant .* is deprecated$/', $message);
            }
        );

        try {
            $phpCode = \voku\SimplePhpParser\Parsers\PhpCodeParser::getPhpFiles(
                $this->path,
                [],
                [],
                [$this->stubsFileExtension]
            );

            $declared = (new DeclaredSignaturesReader($this->path, $this->stubsFileExtension))->parse();

            $return = [];
            foreach ($phpCode->getFunctionsInfo() as $functionName => $info) {
                $return[$functionName] = $this->readTypes($info, $declared['signatures'][$functionName] ?? null);
            }

            foreach ($phpCode->getClasses() as $class) {
                $className = (string) $class->name;
                foreach ($class->getMethodsInfo() as $methodName => $info) {
                    $name = $className . '::' . $methodName;
                    $return[$name] = $this->readTypes($info, $declared['signatures'][$name] ?? null);
                }
            }

            return $this->inheritMethods($return, $declared['signatures'], $declared['parents']);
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
     * The signature from the stub wins, the parsed info (phpdoc + reflection) is only used for types the stub does not declare.
     *
     * @param array      $info
     * @param array|null $declaredSignature
     *
     * @phpstan-param array{returnTypes: array<string, string|null>, paramsTypes: array<string, array<string, string|null>>} $info
     * @phpstan-param array{return: string|null, params: array<string, string|null>}|null $declaredSignature
     *
     * @return array
     *
     * @phpstan-return array{return: string, params?: array<string, string>}
     */
    private function readTypes(array $info, ?array $declaredSignature): array
    {
        $types = [
            'return' => $this->normalizeType(
                $declaredSignature['return'] ?? $info['returnTypes']['type'] ?? null,
                $info['returnTypes']['typeFromPhpDocSimple'] ?? null
            ),
        ];

        foreach (\array_keys($declaredSignature['params'] ?? $info['paramsTypes']) as $paramName) {
            $types['params'][$paramName] = $this->normalizeType(
                $declaredSignature['params'][$paramName] ?? $info['paramsTypes'][$paramName]['type'] ?? null,
                $info['paramsTypes'][$paramName]['typeFromPhpDocSimple'] ?? null
            );
        }

        return $types;
    }

    /**
     * Methods that are not re-declared in a class have the signature of the closest parent class that declares them.
     *
     * @param array<string, array{return: string, params?: array<string, string>}>             $types
     * @param array<string, array{return: string|null, params: array<string, string|null>}> $signatures
     * @param array<string, string>                                                             $parents
     *
     * @return array<string, array{return: string, params?: array<string, string>}>
     */
    private function inheritMethods(array $types, array $signatures, array $parents): array
    {
        $methodsByClass = [];
        foreach (\array_keys($signatures) as $name) {
            if (\strpos($name, '::') !== false) {
                [$className, $methodName] = \explode('::', $name, 2);
                $methodsByClass[$className][] = $methodName;
            }
        }

        foreach ($parents as $className => $parentClassName) {
            $known = \array_fill_keys($methodsByClass[$className] ?? [], true);
            $visited = [$className => true];

            while ($parentClassName !== null && !isset($visited[$parentClassName])) {
                $visited[$parentClassName] = true;

                foreach ($methodsByClass[$parentClassName] ?? [] as $methodName) {
                    $parentMethod = $parentClassName . '::' . $methodName;
                    if (!isset($known[$methodName]) && isset($types[$parentMethod])) {
                        $types[$className . '::' . $methodName] = $types[$parentMethod];
                        $known[$methodName] = true;
                    }
                }

                $parentClassName = $parents[$parentClassName] ?? null;
            }
        }

        return $types;
    }

    private function normalizeType(?string $nativeType, ?string $phpDocType): string
    {
        $type = $nativeType ?? $phpDocType ?? '';

        return (new TypeNormalizer($this->removeArrayValueInfo))->normalize($type);
    }
}
