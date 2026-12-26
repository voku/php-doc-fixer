<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Source;

/**
 * Something in the stubs that has its own page in the manual.
 */
final class Declaration
{
    /**
     * @param string $name E.g. "strlen()", "ArrayObject::count()" or "ArrayObject".
     * @param string $file Relative to the directory of php-src.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $file,
        public readonly int $line
    ) {
    }

    public function className(): ?string
    {
        $position = \strrpos($this->name, '::');

        return $position === false ? null : \substr($this->name, 0, $position);
    }
}
