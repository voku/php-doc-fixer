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
        ], $this->find());

        // without another version nobody knows what is new
        static::assertSame([], $this->find([self::PHP_SRC[0]]));
    }

    public function testMethodsAreReportedIfTheirClassHasAPage(): void
    {
        $this->write('square', '<reference><titleabbrev>Demo\Square</titleabbrev><refentry><refnamediv><refname>Demo\Square::size</refname></refnamediv></refentry></reference>');
        $this->write('resizable', '<reference><titleabbrev>Demo\Resizable</titleabbrev></reference>');
        $this->write('color', '<reference><titleabbrev>demo\color</titleabbrev></reference>');
        // a link is no page
        $this->write('new', '<refentry><refnamediv><refname>demo_new_documented</refname></refnamediv><simpara><function>demo_new</function></simpara></refentry>');

        // "area()" and "resize()" are described for the parent and for the interface
        static::assertSame([
            self::STUB . '6 demo_new(): new in PHP 8.6, but there is no page',
            self::STUB . '19 Demo\Resizable: new in PHP 8.6, but there is no page: resize()',
            self::STUB . '24 Demo\Square: new in PHP 8.6, but there is no page: __construct(), rotate()',
            self::STUB . '43 Demo\Color: new in PHP 8.6, but there is no page: random()',
        ], $this->find());
    }

    public function testAPartOfTheManualIsNotEnough(): void
    {
        static::assertSame([], $this->find(self::PHP_SRC, '/reference'));
    }

    public function testPageOfAPatchIsNotMissing(): void
    {
        $patches = $this->createDirectory();
        \file_put_contents($patches . '/demo.diff', "Title\n\n--- /dev/null\n+++ b/reference/demo/demo-new.xml\n@@ -0,0 +1 @@\n+<refentry><refnamediv><refname>demo_new</refname></refnamediv></refentry>\n");

        [$fixable, $open] = (new ManualFixer(static::sources(), [], [new PatchRule($patches), new MissingPageRule()]))
            ->processPath($this->manual, $this->manual, false);

        static::assertSame(['reference/demo/demo-new.xml'], \array_column($fixable, 'file'));
        static::assertSame(['Demo\Resizable', 'Demo\Square', 'Demo\Color'], \array_column($open, 'subject'));
    }

    public function testTopic(): void
    {
        [, $open] = (new ManualFixer(static::sources(), ['missing-pages']))->processPath($this->manual, $this->manual, false);
        static::assertCount(4, $open);

        [, $open] = (new ManualFixer(static::sources(), ['examples']))->processPath($this->manual, $this->manual, false);
        static::assertSame([], $open);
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
