<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Rule;

use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Synopsis;
use voku\PhpDocFixer\Manual\Xml\Edit;
use voku\PhpDocFixer\Manual\Xml\Element;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * Finds references to parameters that no function of the page has, mostly the names from before PHP 8.0.
 */
final class ParameterNameRule implements Rule
{
    public const TOPIC = 'parameter-names';

    public static function topics(): array
    {
        return [self::TOPIC => 'references to parameters that do not exist'];
    }

    public function check(Page $page, PhpSources $sources): array
    {
        $synopses = Synopsis::findAll($page);
        $known = $this->findKnownNames($page, $synopses, $sources);
        // a page can describe only a callback
        if ($synopses === [] || $known === []) {
            return [];
        }

        $names = $this->findNames($synopses[0], $sources);

        $references = $candidates = [];
        foreach ($page->findAll('parameter') as $parameter) {
            $name = \ltrim($page->text($parameter), '$.');
            if (
                $parameter->children !== []
                || isset($known[$name])
                || \preg_match('/^\w+$/', $name) !== 1
                || $parameter->closest('methodparam') !== null
                || self::isAboutSomethingElse($parameter)
            ) {
                continue;
            }

            $otherNames = $this->findNamesOfMentionedFunctions($page, $parameter, $sources);
            if ($otherNames === null || \in_array($name, $otherNames, true)) {
                continue;
            }

            $references[$name][] = $parameter;
            $candidates[$name] = [...($candidates[$name] ?? []), ...$otherNames];
        }

        $findings = $unknown = [];
        foreach ($references as $name => $parameters) {
            $name = (string) $name;
            $newName = $this->findNewName($page, $name, $names, $candidates[$name]);
            if ($newName === null) {
                $unknown[$name] = $page->line($parameters[0]->start);

                continue;
            }

            $offsets = \array_filter(
                \array_map(static fn (Element $parameter): ?int => $page->findText($parameter, $name), $parameters),
                static fn (?int $offset): bool => $offset !== null
            );
            $findings[] = new Finding(
                self::TOPIC,
                $page->file,
                $page->line($parameters[0]->start),
                $synopses[0]->name . '() $' . $name,
                'the parameter is called $' . $newName,
                \array_values(\array_map(static fn (int $offset): Edit => new Edit($offset, \strlen($name), $newName), $offsets))
            );
        }

        if ($unknown !== []) {
            $findings[] = new Finding(
                self::TOPIC,
                $page->file,
                \min($unknown),
                $synopses[0]->name . '()',
                'there is no parameter $' . \implode(', $', \array_keys($unknown))
            );
        }

        return $findings;
    }

    /**
     * @param array<int, Synopsis> $synopses
     *
     * @return array<string, true> Empty if the page does not describe a function that has parameters.
     */
    private function findKnownNames(Page $page, array $synopses, PhpSources $sources): array
    {
        $known = [];
        foreach ($synopses as $synopsis) {
            $signatures = $sources->findSignatures($synopsis->name);
            if ($signatures === []) {
                return [];
            }

            foreach ($signatures as $signature) {
                $known += \array_fill_keys(\array_keys($signature->parameters), true);
            }
        }

        // e.g. the keys of an option array, or the properties of the returned object
        foreach ($page->findAll('varlistentry') as $entry) {
            $isNested = $entry->parent?->closest('varlistentry') !== null;
            if (!$isNested && ($entry->closest('refsect1')?->attributes['role'] ?? '') === 'parameters') {
                continue;
            }
            foreach ($entry->firstChild('term')?->descendantsNamed('parameter') ?? [] as $parameter) {
                $known[\ltrim($page->text($parameter), '$.')] = true;
            }
        }

        // this includes the parameters of callbacks
        foreach ($page->findAll('methodparam') as $parameter) {
            $name = $parameter->firstChild('parameter');
            if ($name !== null) {
                $known[\ltrim($page->text($name), '$.')] = true;
            }
        }

        return $known;
    }

    /**
     * @return array<int, string> The parameters of the synopsis, empty if it is outdated itself.
     */
    private function findNames(Synopsis $synopsis, PhpSources $sources): array
    {
        $names = \array_map('strval', \array_keys($synopsis->parameters));
        foreach ($sources->findSignatures($synopsis->name) as $signature) {
            if (!$signature->isVariadic() && \array_diff($names, \array_keys($signature->parameters)) !== []) {
                return [];
            }
        }

        return $names;
    }

    /**
     * E.g. for the parameters of a callback, or for the names of an old version in the changelog.
     */
    public static function isAboutSomethingElse(Element $parameter): bool
    {
        // the changelog can use the name that the parameter had in the old version
        $section = $parameter->closest('refsect1');
        if ($section === null || \in_array($section->attributes['role'] ?? '', ['changelog', 'examples'], true)) {
            return true;
        }

        // the description of an option or of a callback has its own parameters
        $entry = $parameter->closest('varlistentry');
        while ($entry !== null) {
            $term = $entry->firstChild('term');
            if ($term !== null && $term->childrenNamed('parameter') === [] && $parameter->closest('term') !== $term) {
                return true;
            }
            $entry = $entry->parent?->closest('varlistentry');
        }

        return false;
    }

    /**
     * E.g. "see imap_open() for the format of $mailbox".
     *
     * @return array<int, string>|null Null if one of the functions is unknown.
     */
    private function findNamesOfMentionedFunctions(Page $page, Element $parameter, PhpSources $sources): ?array
    {
        $names = [];
        $block = $parameter->closest('para', 'simpara', 'entry', 'member', 'term');
        foreach ($block?->descendantsNamed('function', 'methodname') ?? [] as $function) {
            $signatures = $sources->findSignatures($page->text($function));
            if ($signatures === []) {
                return null;
            }

            foreach ($signatures as $signature) {
                \array_push($names, ...\array_map('strval', \array_keys($signature->parameters)));
            }
        }

        return \array_values(\array_unique($names));
    }

    /**
     * @param array<int, string> $names      The parameters of the function.
     * @param array<int, string> $otherNames The parameters of the functions that are mentioned next to the reference.
     */
    private function findNewName(Page $page, string $name, array $names, array $otherNames): ?string
    {
        $documented = $this->findDocumentedNames($page);
        $missing = \array_diff($names, $documented);
        $position = \array_search($name, $documented, true);
        if ($position !== false) {
            // all other parameters are in the list, so it can only be the missing one
            return \count($documented) === \count($names) && \count($missing) === 1 && isset($missing[$position]) ? $missing[$position] : null;
        }

        $names = \array_unique([...$names, ...$otherNames]);
        $candidates = \array_values(\array_filter($names, fn (string $candidate): bool => $this->isShortFormOf($name, $candidate)));

        return \count($candidates) === 1 ? $candidates[0] : null;
    }

    /**
     * @return array<int, string> The list in the section "Parameters".
     */
    private function findDocumentedNames(Page $page): array
    {
        $section = $page->findSection('parameters');
        $list = $section === null ? null : ($section->descendantsNamed('variablelist')[0] ?? null);
        if ($list === null) {
            return [];
        }

        $names = [];
        foreach ($list->childrenNamed('varlistentry') as $entry) {
            foreach ($entry->firstChild('term')?->childrenNamed('parameter') ?? [] as $parameter) {
                $names[] = \ltrim($page->text($parameter), '$.');
            }
        }

        return $names;
    }

    /**
     * E.g. "length" and "max_length", "name" and "qualifiedName" or "mbox" and "mailbox".
     */
    private function isShortFormOf(string $short, string $long): bool
    {
        $words = $this->splitWords($long);
        if (\count($words) > 1 && \array_diff($this->splitWords($short), $words) === []) {
            return true;
        }

        $letters = \implode('.*', \array_map(static fn (string $letter): string => \preg_quote($letter, '/'), \str_split($short)));

        return \strlen($short) > 3 && \count($words) === 1 && \preg_match('/^' . $letters . '$/i', $long) === 1;
    }

    /**
     * @return array<int, string>
     */
    private function splitWords(string $name): array
    {
        return \explode('_', \strtolower((string) \preg_replace('/(?<=[a-z])(?=[A-Z])/', '_', $name)));
    }
}
