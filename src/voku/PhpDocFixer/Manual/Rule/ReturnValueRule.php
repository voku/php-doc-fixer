<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Rule;

use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Source\Signature;
use voku\PhpDocFixer\Manual\Synopsis;
use voku\PhpDocFixer\Manual\Xml\Edit;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * Compares the section "Return Values" with the return type.
 */
final class ReturnValueRule implements Rule
{
    public const TOPIC = 'return-values';

    public static function topics(): array
    {
        return [self::TOPIC => 'descriptions of the return value that contradict the return type'];
    }

    public function check(Page $page, PhpSources $sources): array
    {
        $section = $page->findSection('returnvalues');
        if ($section === null) {
            return [];
        }

        $types = $this->findReturnTypes($page, $sources);
        if ($types === null) {
            return [];
        }

        $text = (string) \preg_replace('/&reftitle\.returnvalues;|<!--.*?-->/s', '', $page->inner($section));
        $plain = \trim((string) \preg_replace('/\s+/', ' ', \strip_tags($text)));

        $newEntity = null;
        $message = null;
        if ($types === ['void'] && $plain === '&return.success;') {
            $message = 'the function returns nothing';
            $newEntity = '&return.void;';
        } elseif ($types === ['true'] && \in_array($plain, ['&return.success;', '&return.void;'], true)) {
            $message = 'the function always returns true';
            $newEntity = '&return.true.always;';
        } elseif ($types !== ['void'] && $plain === '&return.void;') {
            $message = 'the function returns ' . \implode('|', $types);
        } elseif (!\in_array('false', $types, true) && !\in_array('bool', $types, true) && !\in_array('mixed', $types, true) && \preg_match('/&return\.(?:falseforfailure|falseproblem)|or &false; (?:on|if)/', $plain) === 1) {
            $message = 'the function never returns false, but ' . \implode('|', $types);
        } elseif (!\in_array('null', $types, true) && !\in_array('mixed', $types, true) && \preg_match('/&return\.nullorfalse|&null; on failure/', $plain) === 1) {
            $message = 'the function never returns null, but ' . \implode('|', $types);
        }

        if ($message === null) {
            return [];
        }

        $offset = $page->findText($section, $plain);

        return [
            new Finding(
                self::TOPIC,
                $page->file,
                $page->line($section->start),
                Synopsis::findAll($page)[0]->name . '()',
                $message,
                $newEntity === null || $offset === null ? [] : [new Edit($offset, \strlen($plain), $newEntity)]
            ),
        ];
    }

    /**
     * @return array<int, string>|null Null if there is not one type for all functions of the page in all versions.
     */
    private function findReturnTypes(Page $page, PhpSources $sources): ?array
    {
        $types = null;
        foreach (Synopsis::findAll($page) as $synopsis) {
            $signatures = $sources->findSignatures($synopsis->name);
            // PHP does not check the PHPDoc, so it can only confirm the type that another version has
            if (\array_filter($signatures, static fn (Signature $signature): bool => $signature->isNative) === []) {
                return null;
            }

            foreach ($signatures as $signature) {
                $returnTypes = $signature->returnTypes;
                \sort($returnTypes);
                if ($returnTypes === [] || ($types !== null && $types !== $returnTypes)) {
                    return null;
                }
                $types = $returnTypes;
            }
        }

        return $types;
    }
}
