<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Source;

final class Parameter
{
    /**
     * @param array<int, string> $types             In the order of the stub.
     * @param bool               $isNative          False if the type is only known from the PHPDoc.
     * @param string|null        $default           The PHP expression of the default value, "UNKNOWN" if there is none
     *                                              for an optional parameter and null for a required one.
     * @param bool               $prefersReference  "@prefer-ref" parameters can also be passed by value.
     */
    public function __construct(
        public readonly string $name,
        public readonly array $types,
        public readonly bool $isNative,
        public readonly ?string $default,
        public readonly bool $byReference,
        public readonly bool $prefersReference,
        public readonly bool $variadic
    ) {
    }

    public function isOptional(): bool
    {
        return $this->default !== null;
    }
}
