<?php

/** @generate-class-entries */

namespace {
    function demo_types(array $list, ?string $name = null): int|false {}

    /** @return resource|false */
    function demo_open(string $name, int $mode = 0) {}

    function demo_defaults(int $flags = DEMO_ALL, string $break = "<br>", int $rights = 0o644, mixed $extra = UNKNOWN): void {}

    function demo_reference(array &$result, int $length): bool {}

    /** @prefer-ref $any */
    function demo_prefer(mixed $any): bool {}

    /** @alias demo_types */
    function demo_alias(array $list, ?string $name = null): int|false {}

    function demo_query($connection, string $query = UNKNOWN): bool {}

    function demo_changed(?int $value = null): true {}

    function demo_variadic(array $array, mixed ...$rest): array {}

    function demo_nothing(): void {}

    function demo_grown(int $a, ?bool $b = null, string $c = "x", int $new = 0): bool {}

    #[\Deprecated(since: '8.6', message: 'use demo_types() instead')]
    function demo_old(): void {}

    #[\Deprecated(since: '8.6', message: "as it is not needed")]
    function demo_shape_flip(): true {}

    /** @alias demo_nothing */
    #[\Deprecated(since: '8.6')]
    function demo_old_alias(): void {}

    #[\Deprecated(since: '8.4')]
    function demo_older(): void {}

    function demo_renamed(string $haystack, int $max_length = 10): string {}

    function demo_throws(int $value): string {}

#if defined(DEMO)
    function demo_twice(int $a): int {}
#else
    function demo_twice(string $a): int {}
#endif

    function demo_once(string $a): string {}

    function demo_documented(): true {}

    function demo_both(Iterator&Countable $both): void {}
}

namespace Demo {
    abstract class Shape
    {
        abstract public function area(): float {}

        public static function create(string $name): static {}

        /**
         * @tentative-return-type
         * @alias demo_shape_flip
         */
        #[\Deprecated(since: '8.6', message: "as it is not needed")]
        public function flip(): true {}

        public function copy(): static {}

        private function rotate(): void {}

        /** @prefer-ref $factor */
        public function scale(mixed $factor): void {}

#if defined(DEMO)
        public function twice(): int {}
#else
        public function twice(): string {}
#endif
    }

    class Circle extends Shape
    {
        public function __construct(float $radius = 1.0) {}

        /** @tentative-return-type */
        public function area(): float {}
    }
}
