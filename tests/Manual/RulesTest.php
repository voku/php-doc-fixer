<?php

declare(strict_types=1);

namespace voku\tests\Manual;

use voku\PhpDocFixer\Manual\Rule\ExampleRule;
use voku\PhpDocFixer\Manual\Rule\ExceptionRule;
use voku\PhpDocFixer\Manual\Rule\IniSettingRule;
use voku\PhpDocFixer\Manual\Rule\ParameterNameRule;
use voku\PhpDocFixer\Manual\Rule\PlaceholderRule;
use voku\PhpDocFixer\Manual\Rule\ReturnValueRule;

/**
 * @internal
 */
final class RulesTest extends ManualTestCase
{
    private const RENAMED = '<type>string</type><methodname>demo_renamed</methodname><methodparam><type>string</type><parameter>haystack</parameter></methodparam><methodparam choice="opt"><type>int</type><parameter>max_length</parameter><initializer>10</initializer></methodparam>';

    /**
     * @dataProvider provideParameterNames
     *
     * @param array<int, string> $findings
     */
    public function testParameterName(string $sections, string $expected, array $findings): void
    {
        static::assertSame($findings, static::check(new ParameterNameRule(), static::page(self::RENAMED, $sections)));
        static::assertSame(static::page(self::RENAMED, $expected), $this->fix(new ParameterNameRule(), static::page(self::RENAMED, $sections)));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: array<int, string>}>
     */
    public function provideParameterNames(): iterable
    {
        yield 'the only missing one in the list' => [
            '<refsect1 role="parameters"><variablelist><varlistentry><term><parameter>string</parameter></term></varlistentry><varlistentry><term><parameter>max_length</parameter></term></varlistentry></variablelist></refsect1>',
            '<refsect1 role="parameters"><variablelist><varlistentry><term><parameter>haystack</parameter></term></varlistentry><varlistentry><term><parameter>max_length</parameter></term></varlistentry></variablelist></refsect1>',
            ['7 demo_renamed() $string: the parameter is called $haystack'],
        ];

        yield 'short form, and the paragraph gets the element that the style check wants' => [
            '<refsect1 role="notes"><para>Up to <parameter>length</parameter> bytes.</para></refsect1>',
            '<refsect1 role="notes"><simpara>Up to <parameter>max_length</parameter> bytes.</simpara></refsect1>',
            ['7 demo_renamed() $length: the parameter is called $max_length'],
        ];

        $unknown = '<refsect1 role="notes"><para><parameter>foo</parameter> and <parameter>bar</parameter></para></refsect1>';
        yield 'nothing similar' => [$unknown, $unknown, ['? 7 demo_renamed(): there is no parameter $foo, $bar']];

        $changelog = '<refsect1 role="changelog"><para><parameter>length</parameter></para></refsect1>';
        yield 'the old name in the changelog' => [$changelog, $changelog, []];

        $other = '<refsect1 role="notes"><para><parameter>rights</parameter> of <function>demo_defaults</function></para></refsect1>';
        yield 'the parameter of another function' => [$other, $other, []];

        $options = '<refsect1 role="parameters"><variablelist><varlistentry><term>options</term><listitem><variablelist><varlistentry><term><parameter>key</parameter></term><listitem><para>Not <parameter>key</parameter>.</para></listitem></varlistentry></variablelist></listitem></varlistentry></variablelist></refsect1>';
        yield 'the key of an array' => [$options, $options, []];

        yield 'the same text in a comment' => [
            '<refsect1 role="notes"><simpara><parameter><!--length-->length</parameter></simpara></refsect1>',
            '<refsect1 role="notes"><simpara><parameter><!--length-->max_length</parameter></simpara></refsect1>',
            ['7 demo_renamed() $length: the parameter is called $max_length'],
        ];

        $split = '<refsect1 role="notes"><para><parameter>len<!-- -->gth</parameter></para></refsect1>';
        yield 'a comment in the name' => [$split, $split, ['? 7 demo_renamed() $length: the parameter is called $max_length']];
    }

    public function testParameterNameWithOutdatedSynopsis(): void
    {
        $page = static::page(\str_replace('max_length', 'maxLength', self::RENAMED), '<refsect1 role="notes"><para><parameter>length</parameter></para></refsect1>');

        static::assertSame(['? 7 demo_renamed(): there is no parameter $length'], static::check(new ParameterNameRule(), $page));
    }

    public function testParameterNameWithoutFunction(): void
    {
        $callback = '<refentry><refsect1><variablelist><varlistentry><listitem><methodsynopsis><type>int</type><methodname>callback</methodname><methodparam><type>int</type><parameter>a</parameter></methodparam></methodsynopsis></listitem></varlistentry></variablelist><para><parameter>b</parameter></para></refsect1></refentry>';

        static::assertSame([], static::check(new ParameterNameRule(), $callback));
    }

    /**
     * @dataProvider provideReturnValues
     */
    public function testReturnValue(string $function, string $text, string $expected, ?string $finding): void
    {
        $types = ['demo_nothing' => 'void', 'demo_changed' => 'true', 'demo_types' => 'int', 'demo_renamed' => 'string', 'demo_documented' => 'true'];
        $synopsis = '<type>' . $types[$function] . '</type><methodname>' . $function . '</methodname>';
        $section = " <refsect1 role=\"returnvalues\">\n  &reftitle.returnvalues;\n  %s\n </refsect1>\n";

        static::assertSame($finding === null ? [] : [$finding], static::check(new ReturnValueRule(), static::page($synopsis, \sprintf($section, $text))));
        static::assertSame(static::page($synopsis, \sprintf($section, $expected)), $this->fix(new ReturnValueRule(), static::page($synopsis, \sprintf($section, $text))));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string, 3: string|null}>
     */
    public function provideReturnValues(): iterable
    {
        yield 'void' => ['demo_nothing', '<para>&return.success;</para>', '<simpara>&return.void;</simpara>', '7 demo_nothing(): the function returns nothing'];
        yield 'void is correct' => ['demo_nothing', '<para>&return.void;</para>', '<para>&return.void;</para>', null];
        yield 'not void' => ['demo_types', '<para>&return.void;</para>', '<para>&return.void;</para>', '? 7 demo_types(): the function returns false|int'];
        yield 'never false' => ['demo_renamed', '<para>The text&return.falseforfailure;.</para>', '<para>The text&return.falseforfailure;.</para>', '? 7 demo_renamed(): the function never returns false, but string'];
        yield 'can be false' => ['demo_types', '<para>The number&return.falseforfailure;.</para>', '<para>The number&return.falseforfailure;.</para>', null];
        yield 'the same text in a comment' => ['demo_nothing', '<!-- &return.success; --><simpara>&return.success;</simpara>', '<!-- &return.success; --><simpara>&return.void;</simpara>', '7 demo_nothing(): the function returns nothing'];
        yield 'another type in the PHPDoc of the old version' => ['demo_documented', '<para>&return.success;</para>', '<para>&return.success;</para>', null];
        yield 'another type in the old version' => ['demo_changed', '<para>&return.success;</para>', '<para>&return.success;</para>', null];
    }

    public function testIniSetting(): void
    {
        $row = "<row><entry>%s</entry><entry>1</entry><entry><constant>%s</constant></entry></row>\n";
        $table = \sprintf($row, '<link linkend="ini.demo.all">demo.all</link>', 'INI_SYSTEM')
            . \sprintf($row, 'demo.perdir', 'INI_PERDIR')
            . \sprintf($row, 'demo.stage', 'INI_SYSTEM')
            . \sprintf($row, 'demo.twice', 'INI_PERDIR')
            . \sprintf($row, 'demo.unknown', 'INI_USER')
            . \sprintf($row, 'demo.once', 'INI_ALL')
            . \sprintf($row, 'demo.all', 'INI_<!--x-->SYSTEM');

        static::assertSame(
            [
                '1 demo.all: the flag in the source is INI_ALL, not INI_SYSTEM',
                '? 3 demo.stage: the flag in the source is INI_ALL, not INI_SYSTEM, but the handler has its own check',
                '? 7 demo.all: the flag in the source is INI_ALL, not INI_SYSTEM',
            ],
            static::check(new IniSettingRule(), $table)
        );
        static::assertSame(
            \substr_replace($table, 'INI_ALL', (int) \strpos($table, 'INI_SYSTEM'), \strlen('INI_SYSTEM')),
            $this->fix(new IniSettingRule(), $table)
        );
    }

    public function testException(): void
    {
        $errors = '<refsect1 role="errors"><para>Throws <exceptionname>DemoException</exceptionname>, <exceptionname>ValueError</exceptionname>, <exceptionname>TypeError</exceptionname> and <classname>LogicException</classname>.</para></refsect1>';

        static::assertSame(
            ['? 7 demo_throws(): there is no sign of LogicException in the source of PHP 8.6'],
            static::check(new ExceptionRule(), static::page('<type>string</type><methodname>demo_throws</methodname>', $errors))
        );
        // without the C code, there is nothing to compare
        static::assertSame([], static::check(new ExceptionRule(), static::page('<type>void</type><methodname>demo_nothing</methodname>', $errors)));
    }

    /**
     * @dataProvider provideExamples
     *
     * @param array<int, string> $findings
     */
    public function testExample(string $code, array $findings): void
    {
        $xml = "<example>\n<programlisting role=\"php\">\n<![CDATA[\n<?php\n" . $code . "\n?>\n]]>\n</programlisting>\n</example>";

        static::assertSame($findings, static::check(new ExampleRule(), $xml));
        static::assertSame([], static::check(new ExampleRule(), $xml, 'appendices/migration80/incompatible.xml'));
    }

    /**
     * @return iterable<string, array{0: string, 1: array<int, string>}>
     */
    public function provideExamples(): iterable
    {
        yield 'correct' => ['demo_types([], null); demo_types(name: "a", list: $a); demo_types(...$args); demo_variadic([], 1, 2, null); $f = demo_types(...);', []];
        yield 'number of arguments' => ["demo_types();\ndemo_types([], '', 3);", ['? 5 demo_types(): the argument for $list is missing', '? 6 demo_types(): expects at most 2 argument(s), 3 given']];
        yield 'unknown name' => ['demo_types([], nme: "a");', ['? 5 demo_types(): there is no parameter $nme']];
        yield 'null' => ['demo_types(NULL);', ['? 5 demo_types(): $list does not accept null, only array']];
        yield 'by reference' => ['demo_reference($a = [], 1); demo_reference($a[0], 1); demo_prefer(1);', ['? 5 demo_reference(): $result is passed by reference, so it needs a variable']];
        yield 'object' => ['$circle = new Demo\Circle(); $circle->area(1);', ['? 5 Demo\Circle::area(): expects at most 0 argument(s), 1 given']];
        yield 'another object' => ['$circle = new Demo\Circle(); $circle = other(); $circle->area(1);', []];
        yield 'own function' => ['function demo_types() {} demo_types();', []];
        yield 'the example shows the error' => ['try { demo_types(); } catch (ArgumentCountError $e) {}', []];
        yield 'CDATA in the code' => ['echo "<![CDATA[a]]]]><![CDATA[>";', []];
        yield 'namespace' => ["namespace Foo;\necho 1;", []];
    }

    public function testExampleWithSyntaxError(): void
    {
        $xml = "<example><title>%s</title><programlisting role=\"php\">\n<![CDATA[\n<?php\necho 1;\necho \$a \$b;\n?>\n]]>\n</programlisting></example>";

        $findings = static::check(new ExampleRule(), \sprintf($xml, 'Output'));
        static::assertCount(1, $findings);
        static::assertStringStartsWith('? 5 PHP code: Syntax error, unexpected', $findings[0]);

        static::assertSame([], static::check(new ExampleRule(), \sprintf($xml, 'This is not allowed')));
    }

    public function testExampleOutput(): void
    {
        $xml = "<example>&example.outputs;<screen>\nNotice: Undefined offset: 2 in example.php on line 7\nNotice: Undefined index: a in example.php on line 8\nNotice: Undefined variable: b in example.php on line 9\n</screen></example>";

        static::assertSame(['2 output: PHP 8 has another text for "Undefined offset: 2"'], static::check(new ExampleRule(), $xml));
        static::assertSame(
            "<example>&example.outputs;<screen>\nWarning: Undefined array key 2 in example.php on line 7\nWarning: Undefined array key \"a\" in example.php on line 8\nWarning: Undefined variable \$b in example.php on line 9\n</screen></example>",
            $this->fix(new ExampleRule(), $xml)
        );

        $old = \str_replace('outputs;', 'outputs.7;', $xml);
        static::assertSame([], static::check(new ExampleRule(), $old));
        static::assertSame(
            ['6 output: PHP 8 has another text for "Undefined offset: 2"'],
            static::check(new ExampleRule(), $old . \str_replace('&example.outputs;', '', $xml))
        );
        static::assertSame(
            ['? 1 output: PHP 8 has another text for "expects parameter 1 to be"'],
            static::check(new ExampleRule(), '<screen>Warning: demo() expects parameter 1 to be array, null given</screen>')
        );
    }

    public function testPlaceholder(): void
    {
        static::assertSame(
            ['? 2 demo.xml: text of the template: "&warn.undocumented.func;"'],
            static::check(new PlaceholderRule(), "<refentry>\n&warn.undocumented.func;\n</refentry>")
        );
        static::assertSame([], static::check(new PlaceholderRule(), '<refentry><para>The description of a function.</para></refentry>'));
    }
}
