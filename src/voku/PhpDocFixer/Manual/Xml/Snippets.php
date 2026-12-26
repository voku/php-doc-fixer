<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Xml;

/**
 * The texts that many pages share: "language-snippets.ent" defines them, and a page uses them as "&return.success;".
 */
final class Snippets
{
    public const FILE = 'language-snippets.ent';

    /**
     * @param string $root The directory of the manual.
     *
     * @return array<string, string> The text by the name of the snippet, empty without the file.
     */
    public static function read(string $root): array
    {
        $content = \is_file($root . '/' . self::FILE) ? (string) \file_get_contents($root . '/' . self::FILE) : '';
        \preg_match_all('/<!--.*?-->(*SKIP)(*FAIL)|<!ENTITY\s+([\w.-]+)\s+(?:\'([^\']*)\'|"([^"]*)")\s*>/s', $content, $matches, \PREG_SET_ORDER);

        $snippets = [];
        foreach ($matches as $match) {
            $snippets[$match[1]] = ($match[3] ?? '') !== '' ? $match[3] : $match[2];
        }

        return $snippets;
    }
}
