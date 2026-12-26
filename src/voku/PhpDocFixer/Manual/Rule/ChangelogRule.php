<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Rule;

use voku\PhpDocFixer\Manual\Changelog;
use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\Source\Parameter;
use voku\PhpDocFixer\Manual\Source\PhpSource;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Source\Signature;
use voku\PhpDocFixer\Manual\Synopsis;
use voku\PhpDocFixer\Manual\Xml\Edit;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * Compares each released version with the one before: a different signature needs an entry in the changelog.
 */
final class ChangelogRule implements Rule
{
    public const TOPIC = 'changelog';

    private const ALWAYS_TRUE = 'the return type is true, it was bool';

    /**
     * There are different texts, e.g. "Now has a return type of <type>true</type> instead of <type>bool</type>."
     */
    private const ENTRY_FOR_TRUE = '~(?=.*(?:&true;|<type>true</type>))(?=.*(?:\bbool\b|\breturn type\b|\btentative return\b))~s';

    public static function topics(): array
    {
        return [self::TOPIC => 'changed signatures without an entry in the changelog'];
    }

    public function check(Page $page, PhpSources $sources): array
    {
        $synopses = Synopsis::findAll($page);
        $changelog = Changelog::of($page);
        if ($synopses === [] || !$changelog->isReadable()) {
            return [];
        }

        $findings = [];
        $released = $sources->released();
        foreach ($released as $index => $source) {
            $changes = $index === 0 ? [] : $this->findChanges($synopses, $released[$index - 1], $source);
            if ($changes === []) {
                continue;
            }

            $version = $source->label . '.0';
            $rows = $changelog->findRows($version);
            $isAlwaysTrue = \array_unique(\array_values($changes)) === [self::ALWAYS_TRUE];
            // an entry for something else does not say that this has changed
            if ($isAlwaysTrue ? \preg_grep(self::ENTRY_FOR_TRUE, $rows) !== [] : $rows !== []) {
                continue;
            }

            $findings[] = new Finding(
                self::TOPIC,
                $page->file,
                $page->line($synopses[0]->element->start),
                \implode(' and ', \array_map(static fn (string $name): string => $name . '()', \array_keys($changes))),
                'changed in PHP ' . $source->label . ', but there is no entry in the changelog: ' . \implode('; ', \array_unique($changes)),
                $isAlwaysTrue && $this->isAlwaysTrue($synopses, $source) && $this->isAlwaysTrue($synopses, $released[\count($released) - 1]) ? $this->createEntry($page, $synopses, $changelog, $source->label) : []
            );
        }

        return $findings;
    }

    /**
     * @param non-empty-array<int, Synopsis> $synopses
     *
     * @return array<string, string> The description of the change by the name of the function.
     */
    private function findChanges(array $synopses, PhpSource $old, PhpSource $new): array
    {
        $changes = [];
        foreach ($synopses as $synopsis) {
            $before = $old->findSignature($synopsis->name);
            $after = $new->findSignature($synopsis->name);
            if (!$before instanceof Signature || !$after instanceof Signature) {
                continue;
            }

            $change = $this->describeChange($before, $after);
            if ($change !== null) {
                $changes[$after->name] = $change;
            }
        }

        return $changes;
    }

    private function describeChange(Signature $old, Signature $new): ?string
    {
        $parts = [];
        // PHP does not check the PHPDoc, so a difference is only a better description
        if ($old->isNative && $new->isNative && !$this->hasSameTypes($old->returnTypes, $new->returnTypes, $new->name)) {
            $parts[] = 'the return type is ' . \implode('|', $new->returnTypes) . ', it was ' . \implode('|', $old->returnTypes);
        }

        // a renamed parameter is a different one here, because the new name breaks named arguments
        foreach ($new->parameters as $name => $parameter) {
            $before = $old->parameters[$name] ?? null;
            $change = $before === null ? 'is new' : $this->describeParameterChange($before, $parameter);
            if ($change !== null) {
                $parts[] = '$' . $name . ' ' . $change;
            }
        }
        foreach (\array_diff_key($old->parameters, $new->parameters) as $name => $parameter) {
            $parts[] = 'there was a parameter $' . $name;
        }

        return $parts === [] ? null : \implode(', ', $parts);
    }

    private function describeParameterChange(Parameter $old, Parameter $new): ?string
    {
        if ($old->isNative && $new->isNative && !$this->hasSameTypes($old->types, $new->types)) {
            return 'is ' . \implode('|', $new->types) . ', it was ' . \implode('|', $old->types);
        }
        if ($old->byReference !== $new->byReference) {
            return $new->byReference ? 'is passed by reference, it was not' : 'is not passed by reference, it was';
        }
        if ($old->variadic !== $new->variadic) {
            return $new->variadic ? 'is variadic, it was not' : 'is not variadic, it was';
        }
        if ($old->isOptional() !== $new->isOptional()) {
            return $new->isOptional() ? 'is optional, it was required' : 'is required, it was optional';
        }
        if (Parameter::normalizeDefault((string) $old->default) !== Parameter::normalizeDefault((string) $new->default)) {
            return 'has the default value ' . $new->default . ', it was ' . $old->default;
        }

        return null;
    }

    /**
     * The manual also names the class instead of "static", so this is not a change for its readers.
     *
     * @param array<int, string> $old
     * @param array<int, string> $new
     */
    private function hasSameTypes(array $old, array $new, string $function = ''): bool
    {
        $class = \strtolower((string) \strstr($function, '::', true));
        $normalize = static function (string $type) use ($class): string {
            $type = \strtolower($type);

            return $type === $class || $type === 'self' ? 'static' : $type;
        };
        $old = \array_map($normalize, $old);
        $new = \array_map($normalize, $new);
        \sort($old);
        \sort($new);

        return $old === $new;
    }

    /**
     * Also true for a method without a return type before, if it is the alias of a function that has changed.
     *
     * @param non-empty-array<int, Synopsis> $synopses
     */
    private function isAlwaysTrue(array $synopses, PhpSource $source): bool
    {
        foreach ($synopses as $synopsis) {
            $signature = $source->findSignature($synopsis->name);
            if (!$signature instanceof Signature || !$signature->isNative || $signature->returnTypes !== ['true']) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param non-empty-array<int, Synopsis> $synopses
     *
     * @return array<int, Edit> Empty if the page does not have the usual form.
     */
    private function createEntry(Page $page, array $synopses, Changelog $changelog, string $version): array
    {
        $edits = [];
        foreach ($synopses as $synopsis) {
            $type = $synopsis->element->firstChild('type');
            $documented = Synopsis::readTypes($page, $synopsis->element);
            if ($type === null || !\in_array($documented, [['true'], ['bool']], true)) {
                return [];
            }
            if ($documented === ['bool']) {
                $edits[] = Edit::replaceInner($type, 'true');
            }
        }

        $returnValues = $page->findSection('returnvalues');
        $offset = $returnValues === null ? null : $page->findText($returnValues, '&return.success;');
        if ($offset !== null) {
            $edits[] = new Edit($offset, \strlen('&return.success;'), '&return.true.always;');
        }

        $entry = $changelog->insert($version . '.0', ['The return type is &true; now; previously, it was <type>bool</type>.']);

        return $entry === null ? [] : [...$edits, $entry];
    }
}
