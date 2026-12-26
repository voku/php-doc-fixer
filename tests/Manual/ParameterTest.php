<?php

declare(strict_types=1);

namespace voku\tests\Manual;

use PHPUnit\Framework\TestCase;
use voku\PhpDocFixer\Manual\Source\Parameter;

/**
 * @internal
 */
final class ParameterTest extends TestCase
{
    /**
     * @dataProvider provideDefaults
     */
    public function testNormalizeDefault(string $default, string $expected): void
    {
        static::assertSame($expected, Parameter::normalizeDefault($default));
    }

    /**
     * @return iterable<int, array{0: string, 1: string}>
     */
    public function provideDefaults(): iterable
    {
        yield ['0o644', '0644'];
        yield ['array( )', '[]'];
        yield ['NULL', 'null'];
        yield ['\PHP_EOL', 'PHP_EOL'];
        yield ['\Foo\Mode::Value', 'Foo\Mode::Value'];
        yield ['A | B', 'A|B'];
        yield ["' a'", '" a"'];
        // the same character in both quotes
        yield ["'\\\\'", '"\\\\"'];
        yield ['"\\\\"', '"\\\\"'];
        // a backslash and "n" is not a new line
        yield ['"a\nb"', '"a\nb"'];
        yield ["'a\\nb'", '"a\\\\nb"'];
        yield ["'it\\'s \"x\"'", '"it\'s \"x\""'];
        yield ['"it\'s"', '"it\'s"'];
    }
}
