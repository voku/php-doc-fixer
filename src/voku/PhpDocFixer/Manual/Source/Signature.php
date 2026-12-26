<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Source;

final class Signature
{
    /**
     * @param string                   $name        E.g. "strlen" or "ArrayObject::count".
     * @param array<int, string>       $returnTypes In the order of the stub, empty if the stub does not declare a type.
     * @param bool                     $isNative    False if the return type is only known from the PHPDoc.
     * @param array<string, Parameter> $parameters
     * @param array<int, string>|null  $modifiers   Null if they can not be compared, e.g. for functions, for inherited
     *                                              methods or for the methods of an interface.
     * @param string                   $implementation The name of the function that has the C code, e.g. for an alias.
     * @param Deprecation|null         $deprecation    Only the attribute, so PHP 8.3 has none.
     */
    public function __construct(
        public readonly string $name,
        public readonly array $returnTypes,
        public readonly bool $isNative,
        public readonly array $parameters,
        public readonly ?array $modifiers,
        public readonly string $implementation,
        public readonly ?Deprecation $deprecation = null
    ) {
    }

    /**
     * Then the names in the stub are only placeholders, e.g. "array_udiff($array, ...$rest)".
     */
    public function isVariadic(): bool
    {
        foreach ($this->parameters as $parameter) {
            if ($parameter->variadic) {
                return true;
            }
        }

        return false;
    }
}
