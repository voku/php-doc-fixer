<?php

declare(strict_types=1);

namespace voku\tests\Manual;

use voku\PhpDocFixer\Manual\Rule\SynopsisRule;

/**
 * @internal
 */
final class SynopsisRuleTest extends ManualTestCase
{
    /**
     * @dataProvider provideWrongSynopses
     *
     * @param array<int, string> $findings
     */
    public function testWrongSynopsis(string $wrong, string $correct, array $findings): void
    {
        $rule = new SynopsisRule();

        static::assertSame($findings, static::check($rule, static::page($wrong)));
        static::assertSame(static::page($correct), $this->fix($rule, static::page($wrong)));
        static::assertSame([], static::check($rule, static::page($correct)));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: array<int, string>}>
     */
    public function provideWrongSynopses(): iterable
    {
        $name = '<methodparam choice="opt"><type class="union"><type>string</type><type>null</type></type><parameter>name</parameter><initializer>&null;</initializer></methodparam>';

        yield 'return type and type of a parameter' => [
            '<type>int</type><methodname>demo_types</methodname><methodparam><type>string</type><parameter>list</parameter></methodparam>' . $name,
            '<type class="union"><type>int</type><type>false</type></type><methodname>demo_types</methodname><methodparam><type>array</type><parameter>list</parameter></methodparam>' . $name,
            ['4 demo_types(): the type is int|false, not int', '4 demo_types() $list: the type is array, not string'],
        ];

        yield 'the order of the documented types is kept' => [
            '<type class="union"><type>false</type><type>string</type></type><methodname>demo_types</methodname><methodparam><type>array</type><parameter>list</parameter></methodparam>' . $name,
            '<type class="union"><type>false</type><type>int</type></type><methodname>demo_types</methodname><methodparam><type>array</type><parameter>list</parameter></methodparam>' . $name,
            ['4 demo_types(): the type is int|false, not false|string'],
        ];

        yield 'return type from the PHPDoc and missing default value' => [
            '<type>resource</type><methodname>demo_open</methodname><methodparam><type>string</type><parameter>name</parameter></methodparam><methodparam choice="opt"><type>int</type><parameter>mode</parameter></methodparam>',
            '<type class="union"><type>resource</type><type>false</type></type><methodname>demo_open</methodname><methodparam><type>string</type><parameter>name</parameter></methodparam><methodparam choice="opt"><type>int</type><parameter>mode</parameter><initializer>0</initializer></methodparam>',
            ['4 demo_open(): the type is resource|false, not resource', '4 demo_open() $mode: the default value is 0'],
        ];

        yield 'default values' => [
            '<type>void</type><methodname>demo_defaults</methodname><methodparam><type>int</type><parameter>flags</parameter></methodparam><methodparam choice="opt"><type>string</type><parameter>break</parameter><initializer>""</initializer></methodparam><methodparam choice="opt"><type>int</type><parameter>rights</parameter><initializer>0644</initializer></methodparam><methodparam choice="opt"><type>mixed</type><parameter>extra</parameter><initializer>&null;</initializer></methodparam>',
            '<type>void</type><methodname>demo_defaults</methodname><methodparam choice="opt"><type>int</type><parameter>flags</parameter><initializer><constant>DEMO_ALL</constant></initializer></methodparam><methodparam choice="opt"><type>string</type><parameter>break</parameter><initializer>"&lt;br&gt;"</initializer></methodparam><methodparam choice="opt"><type>int</type><parameter>rights</parameter><initializer>0644</initializer></methodparam><methodparam choice="opt"><type>mixed</type><parameter>extra</parameter></methodparam>',
            ['4 demo_defaults() $flags: the default value is DEMO_ALL', '4 demo_defaults() $break: the default value is "<br>"', '4 demo_defaults() $extra: the parameter is optional without a default value'],
        ];

        yield 'by reference' => [
            '<type>bool</type><methodname>demo_reference</methodname><methodparam><type>array</type><parameter>result</parameter></methodparam><methodparam><type>int</type><parameter role="reference">length</parameter></methodparam>',
            '<type>bool</type><methodname>demo_reference</methodname><methodparam><type>array</type><parameter role="reference">result</parameter></methodparam><methodparam><type>int</type><parameter>length</parameter></methodparam>',
            ['4 demo_reference() $result: the parameter is passed by reference', '4 demo_reference() $length: the parameter is not passed by reference'],
        ];

        yield 'name of a parameter' => [
            '<type>string</type><methodname>demo_renamed</methodname><methodparam><type>string</type><parameter>string</parameter></methodparam><methodparam choice="opt"><type>int</type><parameter>max_length</parameter><initializer>10</initializer></methodparam>',
            '<type>string</type><methodname>demo_renamed</methodname><methodparam><type>string</type><parameter>haystack</parameter></methodparam><methodparam choice="opt"><type>int</type><parameter>max_length</parameter><initializer>10</initializer></methodparam>',
            ['4 demo_renamed() $string: the name is $haystack'],
        ];

        yield 'missing modifier' => [
            '<modifier>public</modifier> <type>float</type><methodname>Demo\Shape::area</methodname>',
            '<modifier>abstract</modifier> <modifier>public</modifier> <type>float</type><methodname>Demo\Shape::area</methodname>',
            ['4 Demo\Shape::area(): the modifiers are "abstract public", not "public"'],
        ];
    }

    /**
     * @dataProvider provideSynopsesToReview
     */
    public function testUnclearDifferenceIsOnlyReported(string $synopsis, string $finding): void
    {
        static::assertSame([$finding], static::check(new SynopsisRule(), static::page($synopsis)));
        static::assertSame(static::page($synopsis), $this->fix(new SynopsisRule(), static::page($synopsis)));
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public function provideSynopsesToReview(): iterable
    {
        yield 'the manual allows more than the stub' => [
            '<type>bool</type><methodname>demo_reference</methodname><methodparam><type class="union"><type>array</type><type>Traversable</type></type><parameter role="reference">result</parameter></methodparam><methodparam><type>int</type><parameter>length</parameter></methodparam>',
            '? 4 demo_reference() $result: the type is array, not array|Traversable',
        ];

        yield 'the manual contradicts the PHPDoc' => [
            '<type>int</type><methodname>demo_open</methodname><methodparam><type>string</type><parameter>name</parameter></methodparam><methodparam choice="opt"><type>int</type><parameter>mode</parameter><initializer>0</initializer></methodparam>',
            '? 4 demo_open(): the type is resource|false, not int',
        ];

        yield 'a static method that can be called in both ways' => [
            '<modifier>public</modifier> <type>static</type><methodname>Demo\Shape::create</methodname><methodparam><type>string</type><parameter>name</parameter></methodparam>',
            '? 4 Demo\Shape::create(): the modifiers are "public static", not "public"',
        ];

        yield 'missing parameter' => [
            '<type>bool</type><methodname>demo_reference</methodname><methodparam><type>array</type><parameter role="reference">result</parameter></methodparam>',
            '? 3 demo_reference() $length: the parameter is not documented',
        ];

        yield 'different in every version, and wrong for both' => [
            '<type>int</type><methodname>demo_changed</methodname><methodparam choice="opt"><type class="union"><type>int</type><type>null</type></type><parameter>value</parameter><initializer>&null;</initializer></methodparam>',
            '? 4 demo_changed(): the type is bool or true, not int',
        ];
    }

    /**
     * @dataProvider provideCorrectSynopses
     */
    public function testCorrectSynopsis(string $synopsis): void
    {
        static::assertSame([], static::check(new SynopsisRule(), static::page($synopsis)));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public function provideCorrectSynopses(): iterable
    {
        $value = '<methodparam choice="opt"><type class="union"><type>int</type><type>null</type></type><parameter>value</parameter><initializer>&null;</initializer></methodparam>';

        // this needs an entry in the changelog of the page
        yield 'correct for the oldest version' => ['<type>bool</type><methodname>demo_changed</methodname>' . $value];
        yield 'correct for the newest version' => ['<type>true</type><methodname>demo_changed</methodname>' . $value];
        yield 'the class instead of static' => ['<modifier>public</modifier> <modifier>static</modifier> <type>Demo\Shape</type><methodname>Demo\Shape::create</methodname><methodparam><type>string</type><parameter>name</parameter></methodparam>'];
        yield 'a parameter that prefers a reference' => ['<type>bool</type><methodname>demo_prefer</methodname><methodparam><type>mixed</type><parameter role="reference">any</parameter></methodparam>'];
        yield 'an optional parameter before a required one' => ['<type>bool</type><methodname>demo_query</methodname><methodparam choice="opt"><type>resource</type><parameter>connection</parameter></methodparam><methodparam><type>string</type><parameter>query</parameter></methodparam>'];
        yield 'other names for a variadic function' => ['<type>array</type><methodname>demo_variadic</methodname><methodparam><type>array</type><parameter>array</parameter></methodparam><methodparam><type>callable</type><parameter>callback</parameter></methodparam>'];
        yield 'two different stubs' => ['<type>void</type><methodname>demo_twice</methodname><void/>'];
        yield 'unknown function' => ['<type>void</type><methodname>demo_unknown</methodname><void/>'];
    }
}
