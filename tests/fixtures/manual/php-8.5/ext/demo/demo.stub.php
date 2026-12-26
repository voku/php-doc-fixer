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

    function demo_changed(?int $value = null): bool {}

    function demo_variadic(array $array, mixed ...$rest): array {}

    function demo_nothing(): void {}

    function demo_grown(int $a, bool $b = false, string $c = "", int $gone = 0): bool {}

    function demo_old(): void {}

    function demo_shape_flip(): bool {}

    /** @alias demo_nothing */
    function demo_old_alias(): void {}

    /** @deprecated */
    function demo_older(): void {}

    function demo_renamed(string $haystack, int $max_length = 10): string {}

    function demo_throws(int $value): string {}

#if defined(DEMO)
    function demo_twice(int $a): int {}
#else
    function demo_twice(string $a): int {}
#endif

#if defined(DEMO)
    function demo_once(int $a): int {}
#else
    function demo_once(string $a): string {}
#endif

    /** @return bool */
    function demo_documented() {}

    function demo_both(Iterator&Countable $both): void {}
}

namespace Demo {
    abstract class Shape
    {
        abstract public function area(): float {}

        public static function create(string $name): static {}

        /**
         * @return bool
         * @alias demo_shape_flip
         */
        public function flip() {}

        public function copy(): Shape {}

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
