<?php

declare(strict_types=1);

namespace voku\tests\Manual;

use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\ManualFixer;
use voku\PhpDocFixer\Manual\Rule\MissingPageRule;
use voku\PhpDocFixer\Manual\Rule\PatchRule;
use voku\PhpDocFixer\Manual\Source\PhpSources;

/**
 * @internal
 */
final class MissingPageRuleTest extends ManualTestCase
{
    private const STUB = 'php-src/ext/demo/new.stub.php:';

    private string $manual;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manual = $this->createDirectory();
        \mkdir($this->manual . '/reference/demo', 0700, true);
        \file_put_contents($this->manual . '/language-defs.ent', '');
        $this->write('new', '<refentry><refnamediv><refname>demo_new_documented</refname></refnamediv></refentry>');
    }

    public function testOnlyNewOnesAreReported(): void
    {
        static::assertSame([
            self::STUB . '6 demo_new(): new in PHP 8.6, but there is no page',
            self::STUB . '17 Demo\Resizable: new in PHP 8.6, but there is no page',
            self::STUB . '22 Demo\Square: new in PHP 8.6, but there is no page',
            self::STUB . '39 Demo\Color: new in PHP 8.6, but there is no page',
            self::STUB . '52 Demo\Palette: new in PHP 8.6, but there is no page',
        ], $this->find());

        // without another version nobody knows what is new
        static::assertSame([], $this->find([self::PHP_SRC[0]]));
    }

    public function testMethodsAreReportedIfTheirClassHasAPage(): void
    {
        $this->write('square', '<reference><titleabbrev>Demo\Square</titleabbrev><refentry><refnamediv><refname>Demo\Square::size</refname></refnamediv></refentry></reference>');
        $this->write('resizable', '<reference><titleabbrev>Demo\Resizable</titleabbrev></reference>');
        $this->write('color', '<reference><titleabbrev>demo\color</titleabbrev></reference>');
        $this->write('palette', '<reference><titleabbrev>Demo\Palette</titleabbrev></reference>');
        // a link is no page
        $this->write('new', '<refentry><refnamediv><refname>demo_new_documented</refname></refnamediv><simpara><function>demo_new</function></simpara></refentry>');

        // "area()" and "resize()" are described for the parent and for the interface
        static::assertSame([
            self::STUB . '6 demo_new(): new in PHP 8.6, but there is no page',
            self::STUB . '19 Demo\Resizable: new in PHP 8.6, but there is no page: resize()',
            self::STUB . '24 Demo\Square: new in PHP 8.6, but there is no page: __construct(), rotate()',
            self::STUB . '43 Demo\Color: new in PHP 8.6, but there is no page: random()',
            self::STUB . '49 Demo\Palette: new in PHP 8.6, but there is no page: mix()',
        ], $this->find());
    }

    public function testAPartOfTheManualIsNotEnough(): void
    {
        static::assertSame([], $this->find(self::PHP_SRC, '/reference'));
    }

    public function testPatches(): void
    {
        $patches = $this->createDirectory();
        \file_put_contents($patches . '/deprecations.diff', "Title\n\n--- /dev/null\n+++ b/reference/demo/demo-new.xml\n@@ -0,0 +1 @@\n+<refentry><refnamediv><refname>demo_new</refname></refnamediv></refentry>\n");
        \file_put_contents($patches . '/examples.diff', "Title\n\n--- a/reference/demo/new.xml\n+++ b/reference/demo/new.xml\n@@ -1 +1 @@\n-<refentry><refnamediv><refname>demo_new_documented</refname></refnamediv></refentry>\n+<refentry><refnamediv><refname>demo_other</refname></refnamediv></refentry>\n");
        $this->write('new', "<refentry><refnamediv><refname>demo_new_documented</refname></refnamediv></refentry>\n");
        $find = fn (array $topics): array => \array_map(
            static fn (array $findings): array => \array_column($findings, 'subject'),
            (new ManualFixer(static::sources(), $topics, [new PatchRule($patches), new MissingPageRule()]))->processPath($this->manual, $this->manual, false)
        );
        $classes = ['Demo\Resizable', 'Demo\Square', 'Demo\Color', 'Demo\Palette'];

        // the new page is there, and the old name is not on its page any more
        static::assertSame([['new.xml', 'demo-new.xml'], ['demo_new_documented()', ...$classes]], $find([]));
        static::assertSame([['demo-new.xml'], $classes], $find(['deprecations', 'missing-pages']));
        // then the patches are not used
        static::assertSame([[], ['demo_new()', ...$classes]], $find(['missing-pages']));
        static::assertSame([['demo-new.xml'], []], $find(['deprecations']));
    }

    public function testBrokenStubIsReported(): void
    {
        $phpSrc = $this->createDirectory();
        \mkdir($phpSrc . '/main');
        \copy(self::PHP_SRC[0] . '/main/php_version.h', $phpSrc . '/main/php_version.h');
        \file_put_contents($phpSrc . '/demo.stub.php', "<?php\n\nfunction demo_new_syntax(: void {}\n");

        $errors = [];
        (new ManualFixer(PhpSources::fromPaths([$phpSrc, self::PHP_SRC[1]]), [], [new MissingPageRule()]))
            ->processPath($this->manual, $this->manual, false, $errors);

        static::assertCount(1, $errors);
        static::assertStringStartsWith('PHP 8.6: demo.stub.php:3 | Syntax error', $errors[0]);
    }

    /**
     * @param array<int, string> $phpSources
     *
     * @return array<int, string>
     */
    private function find(array $phpSources = self::PHP_SRC, string $path = ''): array
    {
        [$fixable, $open] = (new ManualFixer(PhpSources::fromPaths($phpSources), [], [new MissingPageRule()]))
            ->processPath($this->manual, $this->manual . $path, false);
        static::assertSame([], $fixable);

        return \array_map(static fn (Finding $finding): string => $finding->file . ':' . $finding->line . ' ' . $finding->subject . ': ' . $finding->message, $open);
    }

    private function write(string $name, string $content): void
    {
        \file_put_contents($this->manual . '/reference/demo/' . $name . '.xml', $content);
    }
}
