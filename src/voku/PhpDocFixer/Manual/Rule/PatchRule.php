<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Rule;

use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Xml\Edit;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * Applies the changes that a person had to write, e.g. the description of an exception.
 *
 * Such a change only fits to the text it was written for: if a part of it does not apply any more, then the page is
 * reported and nothing is changed.
 */
final class PatchRule implements Rule
{
    public const DIRECTORY = __DIR__ . '/../../../../../resources/patches';

    /**
     * The number of context lines at both ends that can be different, because a rule or a person changed them.
     */
    private const MAX_FUZZ = 2;

    /**
     * @var array<string, array<string, array<int, array<int, string>>>> The lines of each hunk by the page and by the topic.
     */
    private array $hunks = [];

    /**
     * @var array<string, true> The files that a patch creates.
     */
    private array $newFiles = [];

    public function __construct(string $directory = self::DIRECTORY)
    {
        foreach (self::findPatches($directory) as $topic => $file) {
            foreach ($this->parse((string) \file_get_contents($file)) as $page => $hunks) {
                $this->hunks[$page][$topic] = $hunks;
            }
        }
    }

    public static function topics(): array
    {
        return \array_map(
            static fn (string $file): string => \rtrim((string) \strtok((string) \file_get_contents($file), "\n")),
            self::findPatches(self::DIRECTORY)
        );
    }

    /**
     * @param array<int, string> $topics An empty list means all topics.
     *
     * @return array<int, string> The files that are changed or created, relative to the directory of the manual.
     */
    public function findFiles(array $topics): array
    {
        return \array_keys(\array_filter(
            $this->hunks,
            static fn (array $hunks): bool => $topics === [] || \array_intersect(\array_keys($hunks), $topics) !== []
        ));
    }

    public function isNewFile(string $file): bool
    {
        return isset($this->newFiles[$file]);
    }

    public function check(Page $page, PhpSources $sources): array
    {
        $findings = [];
        foreach ($this->hunks[$page->file] ?? [] as $topic => $hunks) {
            $edits = $this->findEdits($page, $hunks);
            if ($edits === []) {
                continue;
            }

            $findings[] = new Finding(
                $topic,
                $page->file,
                $edits === null ? 1 : $page->line($edits[0]->offset),
                \basename($page->file),
                $edits === null ? 'the page was changed, so the patch does not apply any more' : 'patch with ' . \count($edits) . ' change(s)',
                $edits ?? [],
                true
            );
        }

        return $findings;
    }

    /**
     * @param array<int, array<int, string>> $hunks
     *
     * @return array<int, Edit>|null An empty list if everything is already in the manual, null if a part does not apply.
     */
    private function findEdits(Page $page, array $hunks): ?array
    {
        $edits = [];
        foreach ($hunks as $lines) {
            $edit = $this->findEdit($page, $lines);
            if ($edit === false) {
                return null;
            }

            if ($edit !== null) {
                $edits[] = $edit;
            }
        }

        return $edits;
    }

    /**
     * @param array<int, string> $lines
     *
     * @return Edit|false|null Null if it is already in the manual, false if it does not apply.
     */
    private function findEdit(Page $page, array $lines): Edit|false|null
    {
        // so that a hunk can only be found at the start of a line
        $content = "\n" . $page->content;
        for ($fuzz = 0; $fuzz <= self::MAX_FUZZ; ++$fuzz) {
            $old = "\n" . $this->join($lines, '-');
            $new = "\n" . $this->join($lines, '+');
            $isDone = \str_contains($content, $new);
            $position = \strpos($content, $old);
            // "substr_count()" would not see that two equal lines overlap
            $isUnique = $position !== false && !\str_contains(\substr($content, $position + 1), $old);
            if ($isUnique && !($isDone && \str_contains($new, $old))) {
                // only the difference, so that a rule can change the lines next to it
                $prefix = $this->countEqualLines($old, $new);
                $suffix = \min(\strlen($old) - $prefix, \strlen($new) - $prefix, $this->countEqualLines(\strrev($old), \strrev($new)));

                return new Edit(
                    $position + $prefix - 1,
                    \strlen($old) - $prefix - $suffix,
                    \substr($new, $prefix, \strlen($new) - $prefix - $suffix)
                );
            }

            if ($isDone) {
                return null;
            }

            if ($lines[0][0] !== ' ' || $lines[\count($lines) - 1][0] !== ' ') {
                break;
            }
            $lines = \array_slice($lines, 1, -1);
        }

        return false;
    }

    /**
     * @param array<int, string> $lines
     */
    private function join(array $lines, string $sign): string
    {
        $lines = \array_filter($lines, static fn (string $line): bool => $line[0] === ' ' || $line[0] === $sign);

        return \implode('', \array_map(static fn (string $line): string => \substr($line, 1) . "\n", $lines));
    }

    /**
     * @return int The number of bytes at the start of complete lines.
     */
    private function countEqualLines(string $a, string $b): int
    {
        $length = \strspn($a ^ $b, "\0");

        return $length === 0 ? 0 : (int) \strrpos(\substr($a, 0, $length), "\n") + 1;
    }

    /**
     * @return array<string, string> The files by the topic.
     */
    private static function findPatches(string $directory): array
    {
        $patches = [];
        foreach (\glob($directory . '/*.diff') ?: [] as $file) {
            $patches[\basename($file, '.diff')] = $file;
        }

        return $patches;
    }

    /**
     * @return array<string, array<int, array<int, string>>>
     */
    private function parse(string $diff): array
    {
        $hunks = [];
        $page = null;
        $isNew = false;
        foreach (\explode("\n", $diff) as $line) {
            if ($line === '--- /dev/null') {
                $page = null;
                $isNew = true;
            } elseif (\str_starts_with($line, '+++ b/')) {
                $page = \substr($line, 6);
                if ($isNew) {
                    $this->newFiles[$page] = true;
                }
                $isNew = false;
            } elseif ($page !== null && \str_starts_with($line, '@@ ')) {
                $hunks[$page][] = [];
            } elseif (\str_starts_with($line, 'diff ') || \str_starts_with($line, '--- a/')) {
                $page = null;
            } elseif ($page !== null && \in_array($line[0] ?? '', [' ', '-', '+'], true)) {
                $hunks[$page][\array_key_last($hunks[$page])][] = $line;
            }
        }

        return $hunks;
    }
}
