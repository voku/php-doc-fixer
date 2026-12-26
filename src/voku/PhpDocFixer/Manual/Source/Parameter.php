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

    /**
     * Two expressions for the same value are equal afterwards, e.g. "0o644" and "0644".
     */
    public static function normalizeDefault(string $default): string
    {
        // but not in a string
        $default = (string) \preg_replace('/(?:"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')(*SKIP)(*FAIL)|\s+/s', '', $default);
        // "0o644" and "0644", "\PHP_EOL" and "PHP_EOL"
        $default = (string) \preg_replace(['/^0o(?=[0-7]+$)/i', '/^\\\\(?=\w)/'], ['0', ''], $default);
        // a backslash has another meaning in the other quotes
        $default = (string) \preg_replace_callback(
            '/"(?:[^"\\\\]|\\\\.)*"(*SKIP)(*FAIL)|\'((?:[^\'\\\\]|\\\\.)*)\'/s',
            static fn (array $match): string => '"' . \addcslashes(\strtr($match[1], ['\\\\' => '\\', '\\\'' => '\'']), '"\\') . '"',
            $default
        );
        $lower = \strtolower($default);
        if ($lower === 'array()') {
            return '[]';
        }

        return \in_array($lower, ['null', 'true', 'false'], true) ? $lower : $default;
    }
}
