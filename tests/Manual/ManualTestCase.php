<?php

declare(strict_types=1);

namespace voku\tests\Manual;

use PHPUnit\Framework\TestCase;
use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\ManualFixer;
use voku\PhpDocFixer\Manual\Rule\Rule;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Xml\Page;

abstract class ManualTestCase extends TestCase
{
    protected const PHP_SRC = [__DIR__ . '/../fixtures/manual/php-8.6', __DIR__ . '/../fixtures/manual/php-8.5'];

    private static ?PhpSources $sources = null;

    /**
     * @var array<int, string>
     */
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($files as $file) {
                $file->isDir() ? \rmdir($file->getPathname()) : \unlink($file->getPathname());
            }
            \rmdir($directory);
        }

        parent::tearDown();
    }

    protected static function sources(): PhpSources
    {
        return self::$sources ??= PhpSources::fromPaths(self::PHP_SRC);
    }

    protected function createDirectory(): string
    {
        $directory = \sys_get_temp_dir() . '/php-doc-fixer-test-' . \bin2hex(\random_bytes(8));
        static::assertTrue(\mkdir($directory, 0700));

        return $this->directories[] = $directory;
    }

    /**
     * @param array<string, string> $snippets
     *
     * @return array<int, string> E.g. "3 demo() $name: the message", and "?" at the start if a person has to look at it.
     */
    protected static function check(Rule $rule, string $xml, string $file = 'reference/demo/demo.xml', array $snippets = []): array
    {
        return \array_map(
            static fn (Finding $finding): string => ($finding->isFixable() ? '' : '? ') . $finding->line . ' ' . $finding->subject . ': ' . $finding->message,
            $rule->check(new Page($file, $xml, $snippets), static::sources())
        );
    }

    /**
     * @param array<string, string> $snippets
     */
    protected function fix(Rule $rule, string $xml, string $file = 'reference/demo/demo.xml', array $snippets = []): string
    {
        $path = $this->createDirectory() . '/page.xml';
        \file_put_contents($path, $xml);
        (new ManualFixer(static::sources(), [], [$rule], $snippets))->processFile($path, $file, true);

        return (string) \file_get_contents($path);
    }

    /**
     * A page with one function.
     */
    protected static function page(string $synopsis, string $sections = ''): string
    {
        return "<refentry>\n <refsect1 role=\"description\">\n  <methodsynopsis>\n" . $synopsis . "\n  </methodsynopsis>\n </refsect1>\n" . $sections . "</refentry>\n";
    }
}
