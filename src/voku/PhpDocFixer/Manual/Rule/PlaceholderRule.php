<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Rule;

use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * Finds pages that still have the text of the template for new pages.
 */
final class PlaceholderRule implements Rule
{
    public const TOPIC = 'placeholders';

    private const PLACEHOLDERS = [
        '~<(?:sim)?para>\s*(?:Description|The function description goes here|Any text that describes the purpose of the example[^<]*)\.?\s*</(?:sim)?para>~',
        '~<refpurpose>\s*(?:Description|The \S+ purpose)\s*</refpurpose>~',
        '~^Code example$~m',
        '~ClassName::otherMethodName|\bfunction\.name\b~',
        '~&warn\.undocumented\.func;~',
        '~^// ?TODO\b.*$~m',
    ];

    public static function topics(): array
    {
        return [self::TOPIC => 'pages or examples that are not written yet'];
    }

    public function check(Page $page, PhpSources $sources): array
    {
        $findings = [];
        // one is enough, the whole page needs work
        foreach (self::PLACEHOLDERS as $pattern) {
            if (\preg_match($pattern, $page->content, $match, \PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }

            $findings[] = new Finding(
                self::TOPIC,
                $page->file,
                $page->line((int) $match[0][1]),
                \basename($page->file),
                'text of the template: "' . \trim((string) \preg_replace('/\s+/', ' ', \strip_tags($match[0][0]))) . '"'
            );

            break;
        }

        return $findings;
    }
}
