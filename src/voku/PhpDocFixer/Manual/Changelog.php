<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual;

use voku\PhpDocFixer\Manual\Xml\Edit;
use voku\PhpDocFixer\Manual\Xml\Element;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * The changelog of a page of the reference. Its rows are elements, or snippets like "&return.type.true.84;".
 */
final class Changelog
{
    /**
     * The sections that are in front of the changelog.
     */
    private const EARLIER_SECTIONS = ['errors', 'returnvalues', 'parameters', 'description'];

    /**
     * @param array<int, array{offset: int, end: int, version: string, startsVersion: bool, xml: string}> $rows
     */
    private function __construct(
        private readonly Page $page,
        private readonly ?Element $section,
        private readonly array $rows
    ) {
    }

    public static function of(Page $page): self
    {
        $section = $page->findSection('changelog');
        $body = $section?->descendantsNamed('tbody')[0] ?? null;

        $rows = [];
        if ($body !== null) {
            \preg_match_all('~<!--.*?-->(*SKIP)(*FAIL)|<row\b.*?</row>|&[\w.-]+;~s', $page->inner($body), $matches, \PREG_OFFSET_CAPTURE);
            $version = '';
            foreach ($matches[0] as [$source, $offset]) {
                $xml = $page->expandSnippets($source);
                // the version can span more than one row, then the next rows only have a description
                $startsVersion = \substr_count($xml, '<entry') !== 1;
                if ($startsVersion) {
                    $version = \preg_match('~<entry[^>]*>[^<]*?(\d+\.\d+\.\d+)~', $xml, $match) === 1 ? $match[1] : '';
                }

                $rows[] = [
                    'offset'        => $body->innerStart + $offset,
                    'end'           => $body->innerStart + $offset + \strlen($source),
                    'version'       => $version,
                    'startsVersion' => $startsVersion,
                    'xml'           => $xml,
                ];
            }
        }

        return new self($page, $section, $rows);
    }

    /**
     * @param string $version E.g. "8.6.0".
     *
     * @return array<int, string> The XML of the rows, without snippets.
     */
    public function findRows(string $version): array
    {
        return \array_column(\array_filter($this->rows, static fn (array $row): bool => $row['version'] === $version), 'xml');
    }

    /**
     * @return array<string, non-empty-array<int, string>> The XML of the rows by the version, without snippets.
     */
    public function rows(): array
    {
        $rows = [];
        foreach ($this->rows as $row) {
            $rows[$row['version']][] = $row['xml'];
        }

        return $rows;
    }

    /**
     * False if a row is a snippet that nobody knows, then its version is unknown too.
     */
    public function isReadable(): bool
    {
        foreach ($this->rows as $row) {
            if (\str_starts_with($row['xml'], '&')) {
                return false;
            }
        }

        return true;
    }

    /**
     * Adds the row at its place, the newest version is the first one. The section is created if the page has none.
     *
     * @param array<int, string> $description The lines of the description.
     *
     * @return Edit|null Null if there is no obvious place for it.
     */
    public function insert(string $version, array $description): ?Edit
    {
        $lines = [
            '<row>',
            ' <entry>' . $version . '</entry>',
            ' <entry>',
            ...\array_map(static fn (string $line): string => '  ' . $line, $description),
            ' </entry>',
            '</row>',
        ];
        $snippet = $this->page->findSnippet(\implode('', $lines));
        if ($snippet !== null) {
            $lines = ['&' . $snippet . ';'];
        }

        if ($this->rows === []) {
            return $this->section === null ? $this->createSection($lines) : null;
        }

        $versions = \array_filter(\array_column($this->rows, 'version'));
        $sorted = $versions;
        \usort($sorted, static fn (string $a, string $b): int => \version_compare($b, $a));
        if (\array_values($versions) !== $sorted) {
            return null;
        }

        foreach ($this->rows as $row) {
            if (!\version_compare($row['version'] === '' ? '0' : $row['version'], $version, '<=')) {
                continue;
            }

            $indentation = $this->indentation($row['offset']);

            return $row['startsVersion'] && $indentation !== null
                ? Edit::insert($row['offset'], \implode("\n" . $indentation, $lines) . "\n" . $indentation)
                : null;
        }

        $last = $this->rows[\array_key_last($this->rows)];
        $indentation = $this->indentation($last['offset']);

        return $indentation === null ? null : Edit::insert($last['end'], "\n" . $indentation . \implode("\n" . $indentation, $lines));
    }

    /**
     * @param array<int, string> $row
     */
    private function createSection(array $row): ?Edit
    {
        foreach (self::EARLIER_SECTIONS as $role) {
            $earlier = $this->page->findSection($role);
            if ($earlier === null) {
                continue;
            }

            $indentation = $this->indentation($earlier->start);
            $lines = [
                '<refsect1 role="changelog">',
                ' &reftitle.changelog;',
                ' <informaltable>',
                '  <tgroup cols="2">',
                '   <thead>',
                '    <row>',
                '     <entry>&Version;</entry>',
                '     <entry>&Description;</entry>',
                '    </row>',
                '   </thead>',
                '   <tbody>',
                ...\array_map(static fn (string $line): string => '    ' . $line, $row),
                '   </tbody>',
                '  </tgroup>',
                ' </informaltable>',
                '</refsect1>',
            ];

            return $indentation === null ? null : Edit::insert($earlier->end, "\n\n" . $indentation . \implode("\n" . $indentation, $lines));
        }

        return null;
    }

    /**
     * @return string|null Null if there is something else in front of it on the same line.
     */
    private function indentation(int $offset): ?string
    {
        $before = \substr($this->page->content, 0, $offset);

        return \preg_match('/(?:^|\n)([ \t]*)$/D', $before, $match) === 1 ? $match[1] : null;
    }
}
