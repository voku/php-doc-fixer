<?php

declare(strict_types=1);

namespace voku\tests\Manual;

use voku\PhpDocFixer\Manual\Changelog;
use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\Rule\ChangelogRule;
use voku\PhpDocFixer\Manual\Rule\DeprecationRule;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Xml\Page;
use voku\PhpDocFixer\Manual\Xml\Snippets;

/**
 * @internal
 */
final class ChangelogTest extends ManualTestCase
{
    private const SNIPPETS = [
        'warn.deprecated.function-8-6-0' => '<warning><simpara>&nested;</simpara></warning>',
        'warn.deprecated.alias-8-6-0'    => '<warning><simpara>&nested;</simpara></warning>',
        'demo.changelog.object'          => '<row><entry>8.4.0</entry><entry>&nested;</entry></row>',
        'demo.changelog.new'             => '<row><entry>8.6.0</entry><entry>&nested;</entry></row>',
        'nested'                         => 'Another text.',
        'ext.other.changelog.new'        => '<row><entry>8.5.0</entry><entry>New.</entry></row>',
        'new'                            => "<row xmlns=\"http://docbook.org/ns/docbook\">\n <entry>8.5.0</entry>\n <entry>New.</entry>\n</row>",
    ];

    private const WARNING = "\n\n <refsynopsisdiv>\n  &warn.deprecated.%s-8-6-0;\n </refsynopsisdiv>";

    public function testDeprecationOfAFunction(): void
    {
        $page = self::createPage('<type>void</type><methodname>demo_old</methodname>');

        static::assertSame(['5 demo_old(): deprecated since PHP 8.6, but there is no warning and no entry in the changelog'], self::checkDeprecation($page));
        static::assertSame(
            self::createPage(
                '<type>void</type><methodname>demo_old</methodname>',
                "\n" . self::createChangelog(self::createRow('8.6.0', 'This function has been deprecated.', 'Use <function>demo_types</function> instead.')),
                \sprintf(self::WARNING, 'function')
            ),
            $this->fix(new DeprecationRule(), $page, snippets: self::SNIPPETS)
        );
    }

    public function testDeprecationOfAFunctionAndAMethod(): void
    {
        $synopsis = '<type>true</type><methodname>demo_shape_flip</methodname></methodsynopsis><methodsynopsis><type>true</type><methodname>Demo\Shape::flip</methodname>';
        $old = self::createRow('8.0.0', 'It was changed.');

        static::assertSame(
            self::createPage($synopsis, self::createChangelog(self::createRow(
                '8.6.0',
                'Both <function>demo_shape_flip</function> and',
                '<methodname>Demo\Shape::flip</methodname> are now deprecated,',
                'as it is not needed.'
            ) . $old), \sprintf(self::WARNING, 'function')),
            $this->fix(new DeprecationRule(), self::createPage($synopsis, self::createChangelog($old)), snippets: self::SNIPPETS)
        );
    }

    public function testDeprecationOfAnAlias(): void
    {
        $synopsis = '<type>void</type><methodname>demo_old_alias</methodname>';
        $fixed = $this->fix(new DeprecationRule(), self::createPage($synopsis, "<!-- &info.function.alias; -->\n"), snippets: self::SNIPPETS);

        static::assertStringContainsString(\sprintf(self::WARNING, 'alias'), $fixed);
        static::assertStringContainsString("This alias has been deprecated.\n", $fixed);
    }

    /**
     * @dataProvider provideDocumentedDeprecations
     *
     * @param array<int, string> $findings
     */
    public function testDocumentedDeprecation(string $page, array $findings): void
    {
        static::assertSame($findings, self::checkDeprecation($page));
        static::assertSame($page, $this->fix(new DeprecationRule(), $page, snippets: self::SNIPPETS));
    }

    /**
     * @return iterable<string, array{0: string, 1: array<int, string>}>
     */
    public function provideDocumentedDeprecations(): iterable
    {
        $synopsis = '<type>void</type><methodname>demo_old</methodname>';
        $changelog = self::createChangelog(self::createRow('8.6.0', 'Now <emphasis>deprecated</emphasis>.'));

        yield 'with the snippet' => [self::createPage($synopsis, $changelog, \sprintf(self::WARNING, 'function')), []];
        yield 'with its own text' => [self::createPage($synopsis, $changelog, '<refsynopsisdiv><warning><simpara>This is <emphasis>DEPRECATED</emphasis> as of PHP 8.6.0.</simpara></warning></refsynopsisdiv>'), []];
        yield 'not deprecated' => [self::createPage('<type>void</type><methodname>demo_nothing</methodname>'), []];
        yield 'only one of the functions' => [self::createPage($synopsis . '</methodsynopsis><methodsynopsis><type>void</type><methodname>demo_nothing</methodname>'), []];
        yield 'another version on the page' => [
            self::createPage($synopsis, '', '<refsynopsisdiv>&warn.deprecated.function-8-5-0;</refsynopsisdiv>'),
            ['5 demo_old(): deprecated since PHP 8.6 in the stub, but since PHP 8.5 on the page'],
        ];
        yield 'another version in the words of the page' => [
            self::createPage($synopsis, '', '<refsynopsisdiv><caution><simpara>This function is <emphasis>deprecated</emphasis> as of PHP 8.5.0.</simpara></caution></refsynopsisdiv>'),
            ['5 demo_old(): deprecated since PHP 8.6 in the stub, but since PHP 8.5 on the page'],
        ];
        yield 'another version for some arguments' => [
            self::createPage($synopsis, $changelog, \sprintf(self::WARNING, 'function') . '<refsynopsisdiv><note><simpara>For this function, passing &null; is deprecated as of PHP 8.1. Calling this function with two arguments is deprecated as of PHP 8.4.</simpara></note></refsynopsisdiv>'),
            [],
        ];
        yield 'another version in the changelog' => [
            self::createPage($synopsis, self::createChangelog(self::createRow('8.5.0', 'This function has been deprecated.'))),
            ['5 demo_old(): deprecated since PHP 8.6 in the stub, but since PHP 8.5 on the page'],
        ];
        yield 'a version without a snippet' => [
            self::createPage('<type>void</type><methodname>demo_older</methodname>'),
            ['5 demo_older(): deprecated since PHP 8.4, but there is no warning and no entry in the changelog'],
        ];
        yield 'an unknown snippet in the changelog' => [self::createPage($synopsis, self::createChangelog("     &unknown;\n")), []];
    }

    public function testCommentsAndOtherDeprecationsAreNoWarning(): void
    {
        $synopsis = '<type>void</type><methodname>demo_old</methodname>';
        $comment = "<!-- &warn.deprecated.function-8-6-0; &warn.deprecated.function-8-5-0; -->\n";
        $page = self::createPage($synopsis, $comment . self::createChangelog(self::createRow('8.5.0', 'Passing &null; is deprecated.')));

        static::assertSame(['5 demo_old(): deprecated since PHP 8.6, but there is no warning and no entry in the changelog'], self::checkDeprecation($page));
    }

    public function testReturnTypeIsAlwaysTrue(): void
    {
        $values = " <refsect1 role=\"returnvalues\">\n  <para>\n   %s\n  </para>\n </refsect1>\n";
        $page = self::createPage('<type>bool</type><methodname>demo_changed</methodname>', \sprintf($values, '&return.success;') . self::createChangelog("     &demo.changelog.object;\n"));

        static::assertSame(['5 demo_changed(): changed in PHP 8.6, but there is no entry in the changelog: the return type is true, it was bool'], self::checkChangelog($page));

        $values = \str_replace('para>', 'simpara>', \sprintf($values, '&return.true.always;'));
        $synopsis = '<type>true</type><methodname>demo_changed</methodname>';
        $row = self::createRow('8.6.0', 'The return type is &true; now; previously, it was <type>bool</type>.');
        static::assertSame(
            self::createPage($synopsis, $values . self::createChangelog($row . "     &demo.changelog.object;\n")),
            $this->fix(new ChangelogRule(), $page, snippets: self::SNIPPETS)
        );
        static::assertSame(
            self::createPage($synopsis, $values . self::createChangelog("     &ext.demo.true;\n     &demo.changelog.object;\n")),
            $this->fix(new ChangelogRule(), $page, snippets: self::SNIPPETS + ['ext.other.true' => $row, 'ext.demo.true' => $row])
        );
    }

    public function testReturnTypeOfAMethodWithoutATypeBefore(): void
    {
        $method = '<type>true</type><methodname>Demo\Shape::flip</methodname>';

        // only the PHPDoc is different
        static::assertSame([], self::checkChangelog(self::createPage($method)));
        static::assertSame(
            ['5 demo_shape_flip(): changed in PHP 8.6, but there is no entry in the changelog: the return type is true, it was bool'],
            self::checkChangelog(self::createPage($method . '</methodsynopsis><methodsynopsis><type>true</type><methodname>demo_shape_flip</methodname>'))
        );
    }

    /**
     * @dataProvider provideChangedSignatures
     *
     * @param array<int, string> $findings
     */
    public function testChangedSignature(string $page, array $findings): void
    {
        static::assertSame($findings, self::checkChangelog($page));
        static::assertSame($page, $this->fix(new ChangelogRule(), $page, snippets: self::SNIPPETS));
    }

    /**
     * @return iterable<string, array{0: string, 1: array<int, string>}>
     */
    public function provideChangedSignatures(): iterable
    {
        $synopsis = '<type>bool</type><methodname>demo_grown</methodname>';
        $message = '? 5 demo_grown(): changed in PHP 8.6, but there is no entry in the changelog: $b is bool|null, it was bool, $c has the default value "x", it was "", $new is new, there was a parameter $gone';

        yield 'without a changelog' => [self::createPage($synopsis), [$message]];
        yield 'only an older entry' => [self::createPage($synopsis, self::createChangelog("     &demo.changelog.object;\n")), [$message]];
        yield 'with an entry' => [self::createPage($synopsis, self::createChangelog("     &demo.changelog.new;\n")), []];
        yield 'an unknown snippet' => [self::createPage($synopsis, self::createChangelog("     &unknown;\n")), []];
        yield 'the class instead of static' => [self::createPage('<type>static</type><methodname>Demo\Shape::copy</methodname>'), []];
        foreach (['Now has a return type of <type>true</type> instead of <type>bool</type>.', 'It now has a tentative return of <type>true</type>.', 'Always returns &true; now, it was <type>bool</type>.'] as $text) {
            yield $text => [self::createPage('<type>bool</type><methodname>demo_changed</methodname>', self::createChangelog(self::createRow('8.6.0', $text))), []];
        }
        yield 'an entry for something else' => [
            self::createPage('<type class="union"><type>true</type><type>null</type></type><methodname>demo_changed</methodname>', self::createChangelog("     &demo.changelog.new;\n")),
            ['? 5 demo_changed(): changed in PHP 8.6, but there is no entry in the changelog: the return type is true, it was bool'],
        ];
    }

    public function testChangesOfThreeVersions(): void
    {
        $functions = [
            '8.4' => 'demo_back(): bool {} function demo_reference(int $a): void {} function demo_rest(int $a = 1): void {} function demo_default(string $a = "x", ?int $b = null): void {}',
            '8.5' => 'demo_back(): true {} function demo_reference(int &$a): void {} function demo_rest(int ...$a): void {} function demo_default(string $a = "X", ?int $b = NULL): void {}',
            '8.6' => 'demo_back(): bool {} function demo_reference(int &$a): void {} function demo_rest(int ...$a): void {} function demo_default(string $a = "X", ?int $b = null): void {}',
        ];
        $paths = [];
        foreach ($functions as $version => $stub) {
            $paths[] = $path = $this->createDirectory();
            \mkdir($path . '/main');
            \file_put_contents($path . '/main/php_version.h', '#define PHP_VERSION "' . $version . ".1\"\n");
            \file_put_contents($path . '/main/demo.stub.php', '<?php function ' . $stub);
        }
        $sources = PhpSources::fromPaths($paths);
        $check = static fn (string $name): array => \array_map(
            static fn (Finding $finding): string => ($finding->isFixable() ? '' : '? ') . \explode('the changelog: ', $finding->message)[1],
            (new ChangelogRule())->check(new Page('reference/demo/demo.xml', self::createPage('<type>bool</type><methodname>' . $name . '</methodname>'), self::SNIPPETS), $sources)
        );

        // "bool" is right again, so the page must not say "true"
        static::assertSame(['? the return type is true, it was bool', '? the return type is bool, it was true'], $check('demo_back'));
        static::assertSame(['? $a is passed by reference, it was not'], $check('demo_reference'));
        static::assertSame(['? $a is variadic, it was not'], $check('demo_rest'));
        static::assertSame(['? $a has the default value "X", it was "x"'], $check('demo_default'));
    }

    /**
     * @dataProvider providePlaces
     */
    public function testPlaceOfTheNewEntry(string $rows, ?string $expected): void
    {
        $page = new Page('demo.xml', '<refsect1 role="changelog"><tbody>' . $rows . '</tbody></refsect1>', self::SNIPPETS);
        $edit = Changelog::of($page)->insert('8.5.0', ['New.']);

        static::assertSame($expected, $edit === null ? null : \substr($page->apply([$edit])[0], \strlen('<refsect1 role="changelog"><tbody>'), -\strlen('</tbody></refsect1>')));
    }

    /**
     * @return iterable<string, array{0: string, 1: string|null}>
     */
    public function providePlaces(): iterable
    {
        $row = static fn (string $version): string => '<row><entry>' . $version . '</entry><entry>x</entry></row>';

        yield 'between' => ["\n  " . $row('8.6.0') . "\n  " . $row('8.4.0') . "\n", "\n  " . $row('8.6.0') . "\n  &new;\n  " . $row('8.4.0') . "\n"];
        yield 'at the end' => ["\n  " . $row('8.6.0') . "\n", "\n  " . $row('8.6.0') . "\n  &new;\n"];
        yield 'before the same version' => ["\n " . $row('8.5.0') . "\n", "\n &new;\n " . $row('8.5.0') . "\n"];
        yield 'before a version of PECL' => ["\n " . $row('PECL demo 0.1') . "\n", "\n &new;\n " . $row('PECL demo 0.1') . "\n"];
        yield 'a commented row' => ["\n <!--" . $row('8.5.0') . "-->\n " . $row('8.0.0') . "\n", "\n <!--" . $row('8.5.0') . "-->\n &new;\n " . $row('8.0.0') . "\n"];
        yield 'not after the first row of the same version' => [
            "\n <row><entry morerows=\"1\">8.6.0</entry><entry>x</entry></row>\n <row><entry>y</entry></row>\n " . $row('8.0.0') . "\n",
            "\n <row><entry morerows=\"1\">8.6.0</entry><entry>x</entry></row>\n <row><entry>y</entry></row>\n &new;\n " . $row('8.0.0') . "\n",
        ];
        yield 'the oldest is the first one' => ["\n " . $row('8.0.0') . "\n " . $row('8.6.0') . "\n", null];
        yield 'everything on one line' => [$row('8.0.0'), null];
        yield 'no rows' => ['', null];
    }

    public function testSnippets(): void
    {
        $directory = $this->createDirectory();
        static::assertSame([], Snippets::read($directory));

        \file_put_contents($directory . '/' . Snippets::FILE, "<!-- <!ENTITY old 'x'> -->\n<!ENTITY one '<row\n role=\"a\">&two;</row>'>\n<!ENTITY two \"it's\">\n<!ENTITY none ''>\n");
        \mkdir($directory . '/reference/demo', 0700, true);
        \file_put_contents($directory . '/reference/demo/' . Snippets::FILE_OF_EXTENSION, "<entities>\n<!-- <entity name=\"ext.demo.old\">x</entity> -->\n<entity name=\"ext.demo.new\">\n <simpara>\n  Text.\n </simpara>\n</entity>\n</entities>\n");
        $snippets = Snippets::read($directory);
        static::assertSame(['one' => "<row\n role=\"a\">&two;</row>", 'two' => "it's", 'none' => '', 'ext.demo.new' => "<simpara>\n  Text.\n </simpara>"], $snippets);

        $page = new Page('demo.xml', '', $snippets);
        static::assertSame("<row\n role=\"a\">it's</row> &other;", $page->expandSnippets('&one; &other;'));
        static::assertTrue($page->hasSnippet('two'));
        static::assertFalse($page->hasSnippet('old'));

        $page = new Page('demo.xml', '', ['row' => "<row xmlns=\"x\">\n <entry>\n  Use <literal>\"a b\"</literal>\n  now.\n </entry>\n</row>"]);
        static::assertSame('row', $page->findSnippet('<row> <entry>Use <literal>"a b"</literal> now.</entry></row>'));
        static::assertNull($page->findSnippet('<row><entry>Use <literal>"ab"</literal> now.</entry></row>'));
        static::assertNull($page->findSnippet('<row><entry>Use <literal>"a b"</literal>now.</entry></row>'));
    }

    /**
     * @return array<int, string>
     */
    private static function checkDeprecation(string $page): array
    {
        return \str_replace('? ', '', static::check(new DeprecationRule(), $page, snippets: self::SNIPPETS));
    }

    /**
     * @return array<int, string>
     */
    private static function checkChangelog(string $page): array
    {
        return static::check(new ChangelogRule(), $page, snippets: self::SNIPPETS);
    }

    private static function createPage(string $synopsis, string $sections = '', string $warning = ''): string
    {
        return "<refentry>\n <refnamediv/>" . $warning . "\n\n" . " <refsect1 role=\"description\">\n  <methodsynopsis>" . $synopsis . "</methodsynopsis>\n </refsect1>\n" . $sections . "</refentry>\n";
    }

    private static function createChangelog(string $rows): string
    {
        return " <refsect1 role=\"changelog\">\n  &reftitle.changelog;\n  <informaltable>\n   <tgroup cols=\"2\">\n    <thead>\n     <row>\n      <entry>&Version;</entry>\n      <entry>&Description;</entry>\n     </row>\n    </thead>\n    <tbody>\n"
            . $rows . "    </tbody>\n   </tgroup>\n  </informaltable>\n </refsect1>\n";
    }

    private static function createRow(string $version, string ...$lines): string
    {
        return "     <row>\n      <entry>" . $version . "</entry>\n      <entry>\n       " . \implode("\n       ", $lines) . "\n      </entry>\n     </row>\n";
    }
}
