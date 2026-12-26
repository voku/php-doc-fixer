<?php

declare(strict_types=1);

namespace voku\tests\Manual;

use voku\PhpDocFixer\Manual\Source\PhpSource;
use voku\PhpDocFixer\Manual\Source\PhpSources;

/**
 * @internal
 */
final class PhpSourcesTest extends ManualTestCase
{
    public function testVersionsAreSorted(): void
    {
        static::assertSame(['8.5', '8.6'], static::sources()->labels());
        static::assertSame('8.6', static::sources()->newest()->label);
    }

    public function testSignature(): void
    {
        [, $signature] = static::sources()->findSignatures('\DEMO_defaults');

        static::assertSame(['flags', 'break', 'rights', 'extra'], \array_keys($signature->parameters));
        static::assertSame(['DEMO_ALL', '"<br>"', '0o644', 'UNKNOWN'], \array_values(\array_map(static fn ($parameter): ?string => $parameter->default, $signature->parameters)));
        static::assertSame(['void'], $signature->returnTypes);
        static::assertNull($signature->modifiers);

        [, $method] = static::sources()->findSignatures('Demo\Shape::create');
        static::assertSame(['public', 'static'], $method->modifiers);

        [, $inherited] = static::sources()->findSignatures('Demo\Circle::create');
        static::assertNull($inherited->modifiers);
        static::assertSame('Demo\Circle::create', $inherited->name);
    }

    public function testAliasUsesTheCodeOfTheOtherFunction(): void
    {
        static::assertStringContainsString('RETURN_FALSE', (string) static::sources()->newest()->findCode('demo_alias'));
        static::assertStringContainsString('RETURN_DOUBLE', (string) static::sources()->newest()->findCode('Demo\Circle::area'));
        static::assertNull(static::sources()->newest()->findCode('demo_unknown'));
        // inherited
        static::assertStringContainsString('RETURN_NULL', (string) static::sources()->newest()->findCode('Demo\Circle::create'));
    }

    public function testAmbiguousInOneVersion(): void
    {
        [$old, $new] = static::sources()->sources;

        static::assertFalse($old->findSignature('demo_once'));
        static::assertSame(['string'], $new->findSignature('demo_once')->returnTypes ?? null);
        static::assertSame([], static::sources()->findSignatures('demo_once'));
        static::assertFalse($new->findSignature('Demo\Circle::twice'));

        static::assertFalse($old->findIniSetting('demo.once'));
        static::assertSame('INI_SYSTEM', $new->findIniSetting('demo.once')->changeable ?? null);
        static::assertSame([], static::sources()->findIniSettings('demo.once'));

        static::assertNull($new->findSignature('demo_unknown'));
        static::assertNull($new->findIniSetting('demo.unknown'));
    }

    public function testNewestReleaseBranchesOfGitCloneAreAdded(): void
    {
        $directory = $this->createDirectory();
        $this->git($directory, 'init', '--quiet', '--initial-branch=master');
        foreach (['8.1', '8.2', '8.3', '8.4', '8.5', '8.6'] as $version) {
            $this->writePhpVersion($directory, $version);
            $this->git($directory, 'add', '.');
            $this->git($directory, '-c', 'user.name=test', '-c', 'user.email=test@localhost', '-c', 'commit.gpgsign=false', 'commit', '--quiet', '-m', $version);
            if ($version !== '8.6') {
                $this->git($directory, 'branch', 'PHP-' . $version);
            }
        }

        $sources = PhpSources::fromPaths([$directory]);
        static::assertSame(['8.2', '8.3', '8.4', '8.5', '8.6'], $sources->labels());
        static::assertSame(['v8_2'], $sources->sources[0]->findSignature('demo')->returnTypes ?? null);
        static::assertSame('INI_ALL', $sources->sources[0]->findIniSetting('demo.8.2')->changeable ?? null);

        $exported = PhpSources::fromPaths([$directory . '@PHP-8.4']);
        static::assertSame(['8.4'], $exported->labels());
        static::assertStringContainsString('RETURN_NULL', (string) $exported->newest()->findCode('demo'));
        static::assertSame(['8.1', '8.6'], PhpSources::fromPaths([$directory, $directory . '@PHP-8.1'])->labels());
    }

    public function testVersionInDevelopmentIsNotReleased(): void
    {
        $directory = $this->createDirectory();
        $this->writePhpVersion($directory, '8.7');
        \file_put_contents($directory . '/main/php_version.h', '#define PHP_VERSION "8.7.0-dev"' . "\n");
        $sources = PhpSources::fromPaths([...self::PHP_SRC, $directory]);

        static::assertSame(['8.5', '8.6', '8.7'], $sources->labels());
        static::assertSame(['8.5', '8.6'], \array_map(static fn (PhpSource $source): string => $source->label, $sources->released()));
        static::assertNull($sources->findReleasedSignature('demo'));
        static::assertSame('8.6', $sources->findReleasedSignature('demo_old')->deprecation->since ?? null);
        static::assertNull(PhpSources::fromPaths([$directory])->findReleasedSignature('demo'));

        foreach (['8.7.0alpha1' => 2, '8.7.0beta3' => 2, '8.7.0RC1' => 2, '8.7.0' => 3, '8.7.1-dev' => 3, '8.7.10RC1' => 3] as $version => $count) {
            \file_put_contents($directory . '/main/php_version.h', '#define PHP_VERSION "' . $version . "\"\n");
            static::assertCount($count, PhpSources::fromPaths([...self::PHP_SRC, $directory])->released(), $version);
        }
    }

    public function testSameOrUnknownVersion(): void
    {
        $directory = $this->createDirectory();
        $this->writePhpVersion($directory, '8.6');
        $sources = PhpSources::fromPaths([...self::PHP_SRC, $directory]);
        static::assertSame(['8.5', '8.6', '8.6'], $sources->labels());
        static::assertSame(['8.5', '8.6'], \array_map(static fn (PhpSource $source): string => $source->label, $sources->released()));

        \unlink($directory . '/main/php_version.h');
        static::assertCount(0, PhpSources::fromPaths([$directory])->released());
    }

    public function testUnknownPath(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('does not exist');

        PhpSources::fromPaths([__DIR__ . '/unknown']);
    }

    private function writePhpVersion(string $directory, string $version): void
    {
        @\mkdir($directory . '/main');
        \file_put_contents($directory . '/main/php_version.h', '#define PHP_VERSION "' . $version . ".0\"\n");
        \file_put_contents($directory . '/main/main.c', "PHP_INI_BEGIN()\n\tPHP_INI_ENTRY(\"demo." . $version . "\", NULL, PHP_INI_ALL, NULL)\nPHP_INI_END()\n");
        \file_put_contents($directory . '/main/demo.c', "PHP_FUNCTION(demo)\n{\n\tRETURN_NULL();\n}\n");
        \file_put_contents($directory . '/main/demo.stub.php', "<?php\nfunction demo(): v" . \str_replace('.', '_', $version) . " {}\n");
    }

    private function git(string $directory, string ...$arguments): void
    {
        $process = \proc_open(['git', '-C', $directory, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        static::assertIsResource($process);
        $error = \stream_get_contents($pipes[2]);
        static::assertSame(0, \proc_close($process), (string) $error);
    }
}
