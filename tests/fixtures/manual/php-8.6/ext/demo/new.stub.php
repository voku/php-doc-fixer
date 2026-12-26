<?php

/** @generate-class-entries */

namespace {
    function demo_new(): void {}

    function demo_new_documented(): void {}

    /** @undocumentable */
    function demo_new_internal(): void {}

    function clone(object $object): object {}
}

namespace Demo {
    interface Resizable
    {
        public function resize(int $size): void;
    }

    class Square extends Shape implements Resizable
    {
        public function __construct(int $size) {}

        public function area(): float {}

        public function resize(int $size): void {}

        public function rotate(): void {}

        public function size(): int {}

        private function secret(): void {}

        public function __serialize(): array {}
    }

    enum Color
    {
        case Red;

        public static function random(): self {}
    }

    /** @undocumentable */
    class Hidden
    {
        public function run(): void {}
    }
}
