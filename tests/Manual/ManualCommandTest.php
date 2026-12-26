<?php

declare(strict_types=1);

namespace voku\tests\Manual;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use voku\PhpDocFixer\CliCommand\ManualCommand;

/**
 * @internal
 */
final class ManualCommandTest extends ManualTestCase
{
    private const WRONG = '<type>int</type><methodname>demo_nothing</methodname><void/>';

    private const CORRECT = '<type>void</type><methodname>demo_nothing</methodname><void/>';

    private const SECTION = "<refsect1 role=\"returnvalues\"><para>&return.success;</para></refsect1>\n";

    private const FIXED_SECTION = "<refsect1 role=\"returnvalues\"><simpara>&return.void;</simpara></refsect1>\n";

    private string $manual;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manual = $this->createDirectory();
        \mkdir($this->manual . '/reference/demo', 0700, true);
        \file_put_contents($this->manual . '/language-defs.ent', '');
        \file_put_contents($this->manual . '/reference/demo/demo.xml', static::page(self::WRONG, self::SECTION));
        \file_put_contents($this->manual . '/reference/demo/todo.xml', '<refentry>&warn.undocumented.func;</refentry>');
    }

    public function testScanDoesNotWrite(): void
    {
        $tester = $this->execute($this->manual, []);

        static::assertSame(Command::FAILURE, $tester->getStatusCode());
        static::assertStringContainsString('PHP versions: 8.5, 8.6', $tester->getDisplay());
        static::assertStringContainsString('reference/demo/demo.xml:4 [synopsis-types] demo_nothing(): the type is void, not int', $tester->getDisplay());
        static::assertStringNotContainsString('todo.xml', $tester->getDisplay());
        static::assertSame(static::page(self::WRONG, self::SECTION), $this->read());
    }

    public function testFixEverything(): void
    {
        $report = $this->createDirectory() . '/report.md';
        $tester = $this->execute($this->manual . '/reference', ['--fix' => true, '--report' => $report]);

        static::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        static::assertSame(static::page(self::CORRECT, self::FIXED_SECTION), $this->read());
        static::assertMatchesRegularExpression('/\| total\s+\| 2\s+\| 0\s+\| 1\s+\|/', $tester->getDisplay());

        $content = (string) \file_get_contents($report);
        static::assertStringContainsString("## Fixed (2)\n", $content);
        static::assertStringContainsString("## To review (1)\n\n### placeholders\n", $content);
        static::assertStringContainsString('- `reference/demo/todo.xml:1` todo.xml: ', $content);

        static::assertSame(Command::SUCCESS, $this->execute($this->manual, [])->getStatusCode());
    }

    public function testFixOneTopicOfOnePage(): void
    {
        $tester = $this->execute($this->manual . '/reference/demo/demo.xml', ['--fix' => true, '--only' => 'return-values, examples']);

        static::assertSame(Command::SUCCESS, $tester->getStatusCode());
        static::assertSame(static::page(self::WRONG, self::FIXED_SECTION), $this->read());
    }

    public function testBrokenPageIsReportedAndTheOthersAreFixed(): void
    {
        \file_put_contents($this->manual . '/reference/demo/broken.xml', '<refentry>');
        $tester = $this->execute($this->manual, ['--fix' => true]);

        static::assertSame(Command::FAILURE, $tester->getStatusCode());
        static::assertStringContainsString('"<refentry>" is not closed in reference/demo/broken.xml:1', $tester->getDisplay());
        static::assertSame(static::page(self::CORRECT, self::FIXED_SECTION), $this->read());
    }

    public function testInvalidInput(): void
    {
        static::assertSame(Command::INVALID, $this->execute($this->manual . '/unknown', [])->getStatusCode());
        static::assertSame(Command::INVALID, $this->execute($this->manual, ['--php-src' => [$this->manual . '/unknown']])->getStatusCode());

        $tester = $this->execute($this->manual, ['--only' => 'typos']);
        static::assertSame(Command::INVALID, $tester->getStatusCode());
        static::assertStringContainsString('Unknown topic: typos.', $tester->getDisplay());
    }

    /**
     * @param array<string, mixed> $options
     */
    private function execute(string $path, array $options): CommandTester
    {
        $tester = new CommandTester(new ManualCommand());
        $tester->execute(['path' => $path, '--php-src' => self::PHP_SRC, ...$options]);

        return $tester;
    }

    private function read(): string
    {
        return (string) \file_get_contents($this->manual . '/reference/demo/demo.xml');
    }
}
