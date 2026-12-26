<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Rule;

use voku\PhpDocFixer\Manual\Changelog;
use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\Source\Deprecation;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Synopsis;
use voku\PhpDocFixer\Manual\Xml\Edit;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * Finds deprecated functions without the warning at the top of the page, or without an entry in the changelog.
 */
final class DeprecationRule implements Rule
{
    public const TOPIC = 'deprecations';

    public static function topics(): array
    {
        return [self::TOPIC => 'deprecated functions without a warning or without an entry in the changelog'];
    }

    public function check(Page $page, PhpSources $sources): array
    {
        $deprecations = $this->findDeprecations($page, $sources);
        if ($deprecations === []) {
            return [];
        }

        $since = \reset($deprecations)->since;
        $line = $page->line(Synopsis::findAll($page)[0]->element->start);
        $subject = \implode(' and ', \array_map(static fn (string $name): string => $name . '()', \array_keys($deprecations)));

        $changelog = Changelog::of($page);
        if (!$changelog->isReadable()) {
            return [];
        }

        // the stub can be wrong, e.g. for "strptime()"
        $documented = $this->findOtherVersion($page, $since);
        if ($documented !== null) {
            return [new Finding(self::TOPIC, $page->file, $line, $subject, 'deprecated since PHP ' . $since . ' in the stub, but since PHP ' . $documented . ' on the page')];
        }

        $edits = $missing = [];
        if (!$this->hasWarning($page, $since)) {
            $missing[] = 'warning';
            $edits[] = $this->createWarning($page, $since);
        }

        if (\preg_grep('/deprecated|removed/i', $changelog->findRows($since . '.0')) === []) {
            $missing[] = 'entry in the changelog';
            $edits[] = $changelog->insert($since . '.0', $this->describe($page, $deprecations));
        }

        return $missing === [] ? [] : [
            new Finding(
                self::TOPIC,
                $page->file,
                $line,
                $subject,
                'deprecated since PHP ' . $since . ', but there is no ' . \implode(' and no ', $missing),
                \in_array(null, $edits, true) ? [] : $edits
            ),
        ];
    }

    /**
     * @return array<string, Deprecation> Keyed by the name of the function. Empty if a function of the page is not
     *                                    deprecated, or not since the same version.
     */
    private function findDeprecations(Page $page, PhpSources $sources): array
    {
        $deprecations = [];
        foreach (Synopsis::findAll($page) as $synopsis) {
            $signature = $sources->findReleasedSignature($synopsis->name);
            $deprecation = $signature?->deprecation;
            if ($signature === null || $deprecation === null || ($deprecations !== [] && \reset($deprecations)->since !== $deprecation->since)) {
                return [];
            }
            $deprecations[$signature->name] = $deprecation;
        }

        return $deprecations;
    }

    /**
     * There are other texts too, e.g. "&warn.deprecated.function-7-3-0.removed-8-0-0;" or a "warning" element.
     */
    private function hasWarning(Page $page, string $since): bool
    {
        $entity = '&warn\.deprecated\.[\w.-]*-' . \str_replace('.', '-', $since) . '-0\b';
        $text = '<(?:warning|caution|note)\b(?:(?!</(?:warning|caution|note)>).)*deprecated(?:(?!</(?:warning|caution|note)>).)*\b' . \preg_quote($since, '~') . '\b';

        return \preg_match('~' . $entity . '|' . $text . '~is', $this->withoutComments($page)) === 1;
    }

    private function findOtherVersion(Page $page, string $since): ?string
    {
        $content = $this->withoutComments($page);
        \preg_match_all('/&warn\.deprecated\.(?:function|alias)-(\d+-\d+)-0\b/', $content, $matches);
        $versions = \str_replace('-', '.', $matches[1]);

        // the same in the words of the page, but not e.g. "Calling this function with two arguments is deprecated"
        \preg_match_all('~<(warning|caution|note)\b.*?</\1>~s', $content, $matches);
        foreach ($matches[0] as $text) {
            if (\preg_match('/\bthis (?:function|method|alias) (?:has been|is|was)(?: now)? deprecated (?:as of|since|in) PHP (\d+\.\d+)/i', $this->toText($text), $match) === 1) {
                $versions[] = $match[1];
            }
        }
        foreach (Changelog::of($page)->rows() as $version => $texts) {
            if (\preg_grep('/\bthis (?:function|method|alias) (?:has been|is|was)(?: now)? deprecated\b/i', \array_map($this->toText(...), $texts)) !== []) {
                $versions[] = (string) \preg_replace('/\.\d+$/D', '', $version);
            }
        }

        return $versions === [] || \in_array($since, $versions, true) ? null : $versions[0];
    }

    private function withoutComments(Page $page): string
    {
        return (string) \preg_replace('/<!--.*?-->/s', '', $page->content);
    }

    private function toText(string $xml): string
    {
        return (string) \preg_replace('/\s+/', ' ', \strip_tags($xml));
    }

    private function createWarning(Page $page, string $since): ?Edit
    {
        $snippet = 'warn.deprecated.' . ($this->isAlias($page) ? 'alias' : 'function') . '-' . \str_replace('.', '-', $since) . '-0';
        $names = $page->findAll('refnamediv')[0] ?? null;
        if ($names === null || !$page->hasSnippet($snippet)) {
            return null;
        }

        $synopsis = $page->findAll('refsynopsisdiv')[0] ?? null;

        return $synopsis === null
            ? Edit::insert($names->end, "\n\n <refsynopsisdiv>\n  &" . $snippet . ";\n </refsynopsisdiv>")
            : Edit::insert($synopsis->innerStart, "\n  &" . $snippet . ';');
    }

    private function isAlias(Page $page): bool
    {
        return \str_contains($page->content, '&info.function.alias;') || \str_contains($page->content, '&info.method.alias;');
    }

    /**
     * @param non-empty-array<string, Deprecation> $deprecations
     *
     * @return array<int, string>
     */
    private function describe(Page $page, array $deprecations): array
    {
        $names = \array_map(fn (string $name): string => $this->createLink($name), \array_keys($deprecations));
        if (\count($names) === 1) {
            $kind = $this->isAlias($page) ? 'alias' : (\str_contains((string) \array_key_first($deprecations), '::') ? 'method' : 'function');
            $lines = ['This ' . $kind . ' has been deprecated'];
        } else {
            $last = \array_pop($names) . ' are now deprecated';
            $names[0] = (\count($names) === 1 ? 'Both ' : '') . $names[0];
            $lines = [...\explode("\n", \implode(",\n", $names) . ' and'), $last];
        }

        $alternatives = $reasons = [];
        foreach ($deprecations as $deprecation) {
            $message = (string) $deprecation->message;
            if (\preg_match('/^(?:use|did you mean) ((?:[\w\\\\]+::)?\w+)\(\)(?: instead|\?)$/i', $message, $match) === 1) {
                $alternatives[] = $this->createLink($match[1]);
            } elseif (\preg_match('/^(?:as|because) /', $message) === 1) {
                $reasons[] = \htmlspecialchars($message, \ENT_NOQUOTES | \ENT_XML1);
            }
        }

        if (\count(\array_unique($reasons)) === 1) {
            $lines[\count($lines) - 1] .= ',';
            $lines[] = $reasons[0];
        }
        $lines[\count($lines) - 1] .= '.';
        if ($alternatives !== []) {
            $lines[] = 'Use ' . \implode(' or ', \array_unique($alternatives)) . ' instead.';
        }

        return $lines;
    }

    private function createLink(string $name): string
    {
        $element = \str_contains($name, '::') ? 'methodname' : 'function';

        return '<' . $element . '>' . $name . '</' . $element . '>';
    }
}
