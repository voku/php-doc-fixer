<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Xml;

/**
 * The texts that many pages share, a page uses them as "&return.success;".
 *
 * "language-snippets.ent" defines them for all extensions, and "reference/<extension>/entities.ent" for one extension.
 */
final class Snippets
{
    public const FILE = 'language-snippets.ent';

    public const FILE_OF_EXTENSION = 'entities.ent';

    /**
     * @param string $root The directory of the manual.
     *
     * @return array<string, string> The text by the name of the snippet, empty without the files.
     */
    public static function read(string $root): array
    {
        $snippets = [];
        foreach ([$root . '/' . self::FILE, ...(\glob($root . '/reference/*/' . self::FILE_OF_EXTENSION) ?: [])] as $file) {
            $snippets += \is_file($file) ? self::parse((string) \file_get_contents($file)) : [];
        }

        return $snippets;
    }

    /**
     * @param string $content Entities as "<!ENTITY name 'text'>" or as "<entity name="name">text</entity>".
     *
     * @return array<string, string>
     */
    public static function parse(string $content): array
    {
        \preg_match_all(
            '~<!--.*?-->(*SKIP)(*FAIL)|<!ENTITY\s+([\w.-]+)\s+(?:\'([^\']*)\'|"([^"]*)")\s*>|<entity\s+name="([\w.-]+)"[^>]*>(.*?)</entity>~s',
            $content,
            $matches,
            \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL
        );

        $snippets = [];
        foreach ($matches as $match) {
            $name = $match[1] ?? $match[4];
            $snippets[(string) $name] = $match[2] ?? $match[3] ?? \trim((string) $match[5]);
        }

        return $snippets;
    }
}
