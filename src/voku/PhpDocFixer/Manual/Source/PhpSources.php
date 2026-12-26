<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Source;

/**
 * All PHP versions that the manual has to be correct for.
 *
 * If the manual is still right for one of these versions, then the difference is a change in PHP and needs an entry in
 * the changelog of the page, so it must not be "fixed" silently.
 */
final class PhpSources
{
    /**
     * PHP supports the four newest release branches.
     */
    private const RELEASE_BRANCHES = 4;

    private const FILES = [
        'main/php_version.h',
        ':(glob)**/*.stub.php',
    ];

    /**
     * @param non-empty-array<int, PhpSource> $sources The oldest version first.
     */
    public function __construct(public readonly array $sources)
    {
    }

    /**
     * @param array<int, string> $paths Directories of php-src, optionally with a git ref: "../php-src@origin/PHP-8.5".
     *                                  For a single git clone without a ref, the newest release branches are added.
     */
    public static function fromPaths(array $paths): self
    {
        $sources = $refs = [];
        foreach ($paths as $path) {
            $ref = null;
            if (!\is_dir($path) && \preg_match('/^(.+)@([^@]+)$/', $path, $match) === 1) {
                [, $path, $ref] = $match;
            }

            if (!\is_dir($path)) {
                throw new \InvalidArgumentException('The path "' . $path . '" of php-src does not exist.');
            }

            $branches = $ref !== null ? [$ref] : (\count($paths) === 1 ? self::findReleaseBranches($path) : []);
            foreach ($branches as $branch) {
                $sources[] = $source = self::export($path, $branch);
                $refs[$source->path] = [$path, $branch];
            }
            if ($ref === null) {
                $sources[] = PhpSource::fromDirectory($path);
            }
        }

        if ($sources === []) {
            throw new \InvalidArgumentException('The path of php-src is missing.');
        }

        \usort($sources, static fn (PhpSource $a, PhpSource $b): int => \version_compare($a->label, $b->label));

        $newest = $sources[\array_key_last($sources)];
        if (isset($refs[$newest->path])) {
            [$path, $ref] = $refs[$newest->path];
            self::exportFiles($path, $ref, $newest->path, self::findCodeFiles($path, $ref, '.'));
        }

        return new self($sources);
    }

    /**
     * @return array<int, Signature> One for each version that has it. Empty if it is ambiguous in one of them, because
     *                               then nobody knows if the manual is still right for this version.
     */
    public function findSignatures(string $name): array
    {
        $signatures = \array_map(static fn (PhpSource $source): Signature|false|null => $source->findSignature($name), $this->sources);

        return \in_array(false, $signatures, true) ? [] : \array_values(\array_filter($signatures));
    }

    /**
     * @return array<int, IniSetting> The same for a setting of the php.ini.
     */
    public function findIniSettings(string $name): array
    {
        $settings = \array_map(static fn (PhpSource $source): IniSetting|false|null => $source->findIniSetting($name), $this->sources);

        return \in_array(false, $settings, true) ? [] : \array_values(\array_filter($settings));
    }

    /**
     * @return array<int, PhpSource> Without the one that is still in development: a change there can be reverted, and
     *                               nobody knows its version for the changelog. Only one for each version, e.g. if the
     *                               clone has checked out a release branch: a difference between them is not a new version.
     */
    public function released(): array
    {
        $released = [];
        foreach ($this->sources as $source) {
            if ($source->isReleased) {
                $released[$source->label] = $source;
            }
        }

        return \array_values($released);
    }

    /**
     * @return Signature|null The signature in the newest released version, null if it is not there or ambiguous.
     */
    public function findReleasedSignature(string $name): ?Signature
    {
        $released = $this->released();
        $signature = $released === [] ? null : $released[\array_key_last($released)]->findSignature($name);

        return $signature instanceof Signature ? $signature : null;
    }

    /**
     * The only one that has all C files.
     */
    public function newest(): PhpSource
    {
        return $this->sources[\array_key_last($this->sources)];
    }

    /**
     * @return array<int, string>
     */
    public function labels(): array
    {
        return \array_map(static fn (PhpSource $source): string => $source->label, $this->sources);
    }

    /**
     * @return array<int, string> E.g. "refs/remotes/origin/PHP-8.5".
     */
    private static function findReleaseBranches(string $path): array
    {
        if (!\file_exists($path . '/.git')) {
            return [];
        }

        $branches = [];
        foreach (\explode("\n", self::git($path, ['for-each-ref', '--format=%(refname)', 'refs/heads', 'refs/remotes'])) as $ref) {
            if (\preg_match('~/PHP-(\d+\.\d+)$~', $ref, $match) === 1) {
                // prefer the remote-tracking branch, a local one is often outdated
                $branches[$match[1]] = $ref;
            }
        }
        \uksort($branches, 'version_compare');

        return \array_values(\array_slice($branches, -self::RELEASE_BRANCHES));
    }

    /**
     * Writes the needed files of a git ref into a temporary directory, so the working tree is never touched.
     */
    private static function export(string $path, string $ref): PhpSource
    {
        $directory = \sys_get_temp_dir() . '/php-doc-fixer-' . \bin2hex(\random_bytes(8));
        if (!\mkdir($directory, 0700)) {
            throw new \RuntimeException('Could not create the directory "' . $directory . '".');
        }
        \register_shutdown_function(static fn () => self::remove($directory));

        // all C files would be too much for every version, see "newest()"
        self::exportFiles($path, $ref, $directory, [...self::FILES, ...self::findCodeFiles($path, $ref, '_INI_(ENTRY|BOOLEAN|MH)')]);

        return PhpSource::fromDirectory($directory, \basename($ref));
    }

    /**
     * @return array<int, string>
     */
    private static function findCodeFiles(string $path, string $ref, string $pattern): array
    {
        // "git grep" fails if there is no match
        $files = self::git($path, ['grep', '-lE', $pattern, $ref, '--', '*.c', '*.cpp', '*.h'], [0, 1]);

        return \array_values(\array_map(
            static fn (string $file): string => \substr($file, \strlen($ref) + 1),
            \array_filter(\explode("\n", $files))
        ));
    }

    /**
     * @param array<int, string> $files
     */
    private static function exportFiles(string $path, string $ref, string $directory, array $files): void
    {
        if ($files === []) {
            return;
        }

        $archive = $directory . '/php-src.tar';
        self::git($path, ['archive', '--format=tar', '--output=' . $archive, $ref, '--', ...$files]);
        (new \PharData($archive))->extractTo($directory, null, true);
        // unlike "unlink()", this also clears the cache, so that the next archive with this name is read
        \PharData::unlinkArchive($archive);
    }

    private static function remove(string $directory): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() && !$file->isLink() ? \rmdir($file->getPathname()) : \unlink($file->getPathname());
        }
        \rmdir($directory);
    }

    /**
     * @param array<int, string> $arguments
     * @param array<int, int>    $allowedExitCodes
     */
    private static function git(string $path, array $arguments, array $allowedExitCodes = [0]): string
    {
        $process = \proc_open(['git', '-C', $path, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if ($process === false) {
            throw new \RuntimeException('Could not start git.');
        }

        $output = (string) \stream_get_contents($pipes[1]);
        $error = (string) \stream_get_contents($pipes[2]);
        if (!\in_array(\proc_close($process), $allowedExitCodes, true)) {
            throw new \RuntimeException('git ' . $arguments[0] . ' failed: ' . \trim($error));
        }

        return \trim($output);
    }
}
