<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Xml;

/**
 * One XML file of the manual. It is never serialized again, because this would change unrelated lines.
 */
final class Page
{
    private const TOKEN = '~<!--.*?-->|<!\[CDATA\[.*?\]\]>|<\?.*?\?>|<!DOCTYPE[^>\[]*(?:\[.*?\])?\s*>'
        . '|<(?<close>/)?(?<name>[\w:.-]+)(?<attributes>(?:\s+[\w:.-]+\s*=\s*(?:"[^"]*"|\'[^\']*\'))*)\s*(?<empty>/)?>~s';

    /**
     * Elements that can be in a "simpara".
     */
    private const INLINE = [
        'acronym', 'abbrev', 'application', 'classname', 'code', 'command', 'constant', 'emphasis', 'envar',
        'enumidentifier', 'enumname', 'exceptionname', 'filename', 'firstterm', 'footnoteref', 'function',
        'interfacename', 'keycap', 'link', 'literal', 'methodname', 'modifier', 'option', 'optional', 'package',
        'parameter', 'phrase', 'productname', 'property', 'propertyname', 'quote', 'replaceable', 'subscript',
        'superscript', 'symbol', 'systemitem', 'type', 'uri', 'userinput', 'varname', 'xref',
    ];

    public readonly Element $root;

    /**
     * @param array<string, string> $snippets See "Snippets".
     *
     * @throws \UnexpectedValueException If the page can not be parsed, e.g. because the elements are not nested correctly.
     */
    public function __construct(
        public readonly string $file,
        public readonly string $content,
        private readonly array $snippets = []
    ) {
        $this->root = new Element('', [], 0, 0, null);
        $this->root->innerEnd = $this->root->end = \strlen($content);

        $current = $this->root;
        if (\preg_match_all(self::TOKEN, $content, $tokens, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL) === false) {
            throw new \UnexpectedValueException('Could not parse ' . $file . ': ' . \preg_last_error_msg());
        }

        foreach ($tokens as $token) {
            $name = $token['name'][0] ?? null;
            if ($name === null) {
                continue;
            }

            $offset = $token[0][1];
            $end = $offset + \strlen((string) $token[0][0]);
            if (($token['close'][0] ?? null) !== null) {
                if ($current->name !== $name || $current->parent === null) {
                    throw new \UnexpectedValueException('Unexpected "</' . $name . '>" in ' . $file . ':' . $this->line($offset));
                }
                $current->innerEnd = $offset;
                $current->end = $end;
                $current = $current->parent;

                continue;
            }

            $element = new Element($name, $this->parseAttributes((string) ($token['attributes'][0] ?? '')), $offset, $end, $current);
            $current->children[] = $element;
            if (($token['empty'][0] ?? null) === null) {
                $current = $element;
            }
        }

        if ($current !== $this->root) {
            throw new \UnexpectedValueException('"<' . $current->name . '>" is not closed in ' . $file . ':' . $this->line($current->start));
        }
    }

    public function line(int $offset): int
    {
        return \substr_count($this->content, "\n", 0, $offset) + 1;
    }

    public function inner(Element $element): string
    {
        return \substr($this->content, $element->innerStart, $element->innerEnd - $element->innerStart);
    }

    public function hasSnippet(string $name): bool
    {
        return isset($this->snippets[$name]);
    }

    /**
     * @return string|null The name of the snippet that has exactly this text, because a text that is on many pages is only
     *                     written once.
     */
    public function findSnippet(string $xml): ?string
    {
        // only the space next to a block does not matter
        $normalize = static fn (string $text): string => \trim((string) \preg_replace(
            ['/ xmlns="[^"]*"/', '/\s+/', '~ ?(</?(?:row|entry|para|simpara)\b[^>]*>) ?~'],
            ['', ' ', '$1'],
            $text
        ));
        $extension = \explode('/', $this->file)[1] ?? '';
        $xml = $normalize($xml);
        foreach ($this->snippets as $name => $text) {
            $isForThisPage = !\str_starts_with($name, 'ext.') || \str_starts_with($name, 'ext.' . $extension . '.');
            if ($isForThisPage && $normalize($text) === $xml) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Replaces the entities of the snippets with their text, all others stay.
     */
    public function expandSnippets(string $xml): string
    {
        // a snippet can contain another one
        for ($i = 0; $i < 3; ++$i) {
            $xml = (string) \preg_replace_callback('/&([\w.-]+);/', fn (array $match): string => $this->snippets[$match[1]] ?? $match[0], $xml);
        }

        return $xml;
    }

    public function text(Element $element): string
    {
        return \trim((string) \preg_replace('/\s+/', ' ', \strip_tags($this->inner($element))));
    }

    /**
     * The offset of a part of "text()".
     *
     * @return int|null Null if it is not in one piece, e.g. because of a comment.
     */
    public function findText(Element $element, string $text): ?int
    {
        $pattern = '~<(?:!--.*?--|[^>]*)>(*SKIP)(*FAIL)|' . \preg_quote($text, '~') . '~s';

        return \preg_match($pattern, $this->inner($element), $match, \PREG_OFFSET_CAPTURE) === 1 ? $element->innerStart + $match[0][1] : null;
    }

    /**
     * @return array<int, Element>
     */
    public function findAll(string ...$names): array
    {
        return $this->root->descendantsNamed(...$names);
    }

    /**
     * The section of a page of the reference, e.g. "returnvalues".
     */
    public function findSection(string $role): ?Element
    {
        foreach ($this->findAll('refsect1') as $section) {
            if (($section->attributes['role'] ?? '') === $role) {
                return $section;
            }
        }

        return null;
    }

    /**
     * @param array<int, Edit> $edits
     *
     * @return array{0: string, 1: array<int, Edit>} The new content and the edits that were left out, because they
     *                                               overlap with an earlier one.
     */
    public function apply(array $edits): array
    {
        $applied = $skipped = [];
        foreach ($edits as $edit) {
            foreach ($applied as $other) {
                if ($edit->offset < $other->offset + \max(1, $other->length) && $other->offset < $edit->offset + \max(1, $edit->length)) {
                    $skipped[] = $edit;

                    continue 2;
                }
            }
            $applied[] = $edit;
        }

        $content = $this->content;
        \usort($applied, static fn (Edit $a, Edit $b): int => $b->offset <=> $a->offset);
        foreach ($applied as $edit) {
            $content = \substr_replace($content, $edit->replacement, $edit->offset, $edit->length);
        }

        return [$content, $skipped];
    }

    /**
     * The style check of the manual asks for a "simpara" if a changed "para" only has inline content.
     *
     * @param array<int, Edit> $edits
     *
     * @return array<int, array{0: Edit, 1: Edit}> The start and the end of each paragraph.
     */
    public function convertParagraphs(array $edits): array
    {
        $conversions = [];
        foreach ($this->findAll('para') as $para) {
            foreach ($edits as $edit) {
                if ($edit->offset < $para->innerStart || $edit->offset + $edit->length > $para->innerEnd) {
                    continue;
                }

                if ($this->isInline($para)) {
                    $conversions[] = [
                        new Edit($para->start, \strlen('<para'), '<simpara'),
                        new Edit($para->innerEnd, \strlen('</para'), '</simpara'),
                    ];
                }

                break;
            }
        }

        return $conversions;
    }

    private function isInline(Element $element): bool
    {
        if (\array_diff($this->namesIn($element), self::INLINE) !== []) {
            return false;
        }

        // an entity like "&example.outputs;" contains a paragraph
        \preg_match_all('/&([\w.-]+);/', $this->inner($element), $entities);
        foreach ($entities[1] as $entity) {
            if (\preg_match('/^(?:amp|lt|gt|quot|apos|null|true|false|array|object|resource|php\.ini|return\.[\w.-]+)$/', $entity) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, string>
     */
    private function namesIn(Element $element): array
    {
        $names = [];
        foreach ($element->children as $child) {
            \array_push($names, $child->name, ...$this->namesIn($child));
        }

        return $names;
    }

    /**
     * @return array<string, string>
     */
    private function parseAttributes(string $attributes): array
    {
        \preg_match_all('/([\w:.-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', $attributes, $matches, \PREG_SET_ORDER);

        $parsed = [];
        foreach ($matches as $match) {
            $parsed[$match[1]] = ($match[3] ?? '') !== '' ? $match[3] : $match[2];
        }

        return $parsed;
    }
}
