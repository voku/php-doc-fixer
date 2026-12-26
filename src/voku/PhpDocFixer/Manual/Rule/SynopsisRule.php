<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Rule;

use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\Source\Parameter;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Source\Signature;
use voku\PhpDocFixer\Manual\Synopsis;
use voku\PhpDocFixer\Manual\Xml\Edit;
use voku\PhpDocFixer\Manual\Xml\Element;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * Compares the synopses with the signatures of the stubs.
 */
final class SynopsisRule implements Rule
{
    public const TYPES = 'synopsis-types';

    public const PARAMETERS = 'synopsis-parameters';

    public const MODIFIERS = 'synopsis-modifiers';

    public static function topics(): array
    {
        return [
            self::TYPES      => 'return and parameter types that contradict the signature',
            self::PARAMETERS => 'names, default values, optional and by-reference parameters that contradict the signature',
            self::MODIFIERS  => 'missing or wrong modifiers like "abstract"',
        ];
    }

    public function check(Page $page, PhpSources $sources): array
    {
        $synopses = Synopsis::findAll($page);
        $countByName = \array_count_values(\array_map(static fn (Synopsis $synopsis): string => \strtolower($synopsis->name), $synopses));

        $findings = [];
        foreach ($synopses as $synopsis) {
            $signatures = $sources->findSignatures($synopsis->name);
            if ($signatures === []) {
                continue;
            }

            // more than one synopsis for the same function shows different ways to call it, so none has all parameters
            $isVariant = $countByName[\strtolower($synopsis->name)] > 1 || $this->isVariant($synopsis, $signatures);

            \array_push(
                $findings,
                ...($isVariant ? [] : $this->checkReturnType($page, $synopsis, $signatures)),
                ...$this->checkParameters($page, $synopsis, $signatures, $isVariant, $sources),
                ...($isVariant ? [] : $this->checkModifiers($page, $synopsis, $signatures))
            );
        }

        return $findings;
    }

    /**
     * E.g. "pg_query([connection,] query)", but the stub is "pg_query($connection, string $query = UNKNOWN)".
     *
     * @param non-empty-array<int, Signature> $signatures
     */
    private function isVariant(Synopsis $synopsis, array $signatures): bool
    {
        $hasOptional = false;
        foreach ($synopsis->parameters as $name => $parameter) {
            $isOptional = ($parameter->attributes['choice'] ?? '') === 'opt' || ($parameter->attributes['rep'] ?? '') === 'repeat';
            if (!$isOptional && ($hasOptional || ($signatures[0]->parameters[$name]->default ?? null) === 'UNKNOWN')) {
                return true;
            }
            $hasOptional = $hasOptional || $isOptional;
        }

        return false;
    }

    /**
     * @param non-empty-array<int, Signature> $signatures
     *
     * @return array<int, Finding>
     */
    private function checkReturnType(Page $page, Synopsis $synopsis, array $signatures): array
    {
        return $this->checkType(
            $page,
            $synopsis,
            $synopsis->element,
            \array_map(static fn (Signature $signature): array => $signature->returnTypes, $signatures),
            $signatures[0]->isNative,
            $synopsis->name . '()'
        );
    }

    /**
     * @param array<int, array<int, string>> $expected The types of each version.
     *
     * @return array<int, Finding>
     */
    private function checkType(Page $page, Synopsis $synopsis, Element $element, array $expected, bool $isNative, string $subject): array
    {
        $typeElement = $element->firstChild('type');
        $documented = Synopsis::readTypes($page, $element);
        if ($typeElement === null || $documented === null) {
            return [];
        }

        $normalizedExpected = [];
        foreach ($expected as $types) {
            // a stub without a type says nothing
            if ($types === [] || $this->normalizeTypes($types, $synopsis) === $this->normalizeTypes($documented, $synopsis)) {
                return [];
            }
            $normalizedExpected[\implode('|', $this->normalizeTypes($types, $synopsis))] = \implode('|', $types);
        }

        $newest = $expected[\array_key_last($expected)];
        $normalizedDocumented = $this->normalizeTypes($documented, $synopsis);
        $missing = \array_diff($this->normalizeTypes($newest, $synopsis), $normalizedDocumented);
        $superfluous = \array_diff($normalizedDocumented, $this->normalizeTypes($newest, $synopsis));
        // If the manual only says more, then the function can really accept more than its stub says, e.g.
        // "Pdo\Pgsql::copyFromArray()". PHP does not check the PHPDoc at all, and an inherited method can return a more
        // specific type than its parent.
        $isUnambiguous = \count($normalizedExpected) === 1
            && $missing !== []
            && ($isNative || $superfluous === [])
            && !\in_array('static', $superfluous, true)
            // an intersection type needs other elements
            && !\str_contains(\implode('', $newest), '&');

        return [
            new Finding(
                self::TYPES,
                $page->file,
                $page->line($typeElement->start),
                $subject,
                'the type is ' . \implode(' or ', $normalizedExpected) . ', not ' . \implode('|', $documented),
                $isUnambiguous ? [Edit::replace($typeElement, $this->buildType($newest, $documented))] : []
            ),
        ];
    }

    /**
     * @param array<int, string> $types
     *
     * @return array<int, string>
     */
    private function normalizeTypes(array $types, Synopsis $synopsis): array
    {
        $normalized = [];
        foreach ($types as $type) {
            $type = \strtolower($type);
            if ($type === 'iterable') {
                $normalized['traversable'] = true;
                $type = 'array';
            } elseif ($type === \strtolower((string) $synopsis->className())) {
                // the manual names the class instead of "static" or "self"
                $type = 'static';
            }
            $normalized[$type === 'self' ? 'static' : $type] = true;
        }

        if (isset($normalized['mixed'])) {
            return ['mixed'];
        }
        \ksort($normalized);

        return \array_keys($normalized);
    }

    /**
     * @param non-empty-array<int, string> $types
     * @param array<int, string>           $documented Its order is kept, so the change is as small as possible.
     */
    private function buildType(array $types, array $documented): string
    {
        $kept = \array_values(\array_intersect($documented, $types));
        $types = [...$kept, ...\array_diff($types, $kept)];
        $elements = \array_map(static fn (string $type): string => '<type>' . $type . '</type>', $types);

        return \count($elements) === 1 ? $elements[0] : '<type class="union">' . \implode('', $elements) . '</type>';
    }

    /**
     * @param non-empty-array<int, Signature> $signatures
     *
     * @return array<int, Finding>
     */
    private function checkParameters(Page $page, Synopsis $synopsis, array $signatures, bool $isVariant, PhpSources $sources): array
    {
        $findings = [];
        $hasSameNames = !$isVariant && !\in_array(true, \array_map(static fn (Signature $signature): bool => $signature->isVariadic(), $signatures), true);
        $renames = $hasSameNames ? $this->findRenames($synopsis, $signatures) : [];

        foreach ($synopsis->parameters as $name => $element) {
            $newName = $renames[$name] ?? null;
            $expected = \array_map(static fn (Signature $signature): ?Parameter => $signature->parameters[$newName ?? $name] ?? null, $signatures);
            $subject = $synopsis->name . '() $' . $name;
            $line = $page->line($element->start);

            if (\in_array(null, $expected, true)) {
                if ($expected === \array_fill(0, \count($signatures), null) && $hasSameNames) {
                    $findings[] = new Finding(self::PARAMETERS, $page->file, $line, $subject, 'there is no such parameter');
                }

                continue;
            }

            if ($newName !== null) {
                $findings[] = new Finding(
                    self::PARAMETERS,
                    $page->file,
                    $line,
                    $subject,
                    'the name is $' . $newName,
                    $this->rename($page, $synopsis, (string) $name, $newName, $sources)
                );
            }

            \array_push(
                $findings,
                ...($isVariant ? [] : $this->checkType(
                    $page,
                    $synopsis,
                    $element,
                    \array_map(static fn (Parameter $parameter): array => $parameter->types, $expected),
                    $expected[0]->isNative,
                    $subject
                )),
                ...$this->checkReference($page, $element, $expected, $subject),
                ...$this->checkDefault($page, $element, $expected, $isVariant, $subject)
            );
        }

        if ($hasSameNames) {
            $documented = [...\array_keys($synopsis->parameters), ...$renames];
            foreach (\array_keys($signatures[0]->parameters) as $name) {
                foreach ($signatures as $signature) {
                    if (!isset($signature->parameters[$name]) || \in_array($name, $documented, true)) {
                        continue 2;
                    }
                }
                $findings[] = new Finding(
                    self::PARAMETERS,
                    $page->file,
                    $page->line($synopsis->element->start),
                    $synopsis->name . '() $' . $name,
                    'the parameter is not documented'
                );
            }
        }

        return $findings;
    }

    /**
     * Only one parameter has another name, everything else is the same.
     *
     * @param non-empty-array<int, Signature> $signatures
     *
     * @return array<string, string>
     */
    private function findRenames(Synopsis $synopsis, array $signatures): array
    {
        $documented = \array_map('strval', \array_keys($synopsis->parameters));

        $renames = null;
        foreach ($signatures as $signature) {
            $names = \array_map('strval', \array_keys($signature->parameters));
            if (\count($names) !== \count($documented)) {
                return [];
            }

            $different = \array_diff_assoc($documented, $names);
            $isOnlyCase = \array_map('strtolower', $documented) === \array_map('strtolower', $names);
            if (\array_intersect($different, $names) !== [] || (\count($different) > 1 && !$isOnlyCase)) {
                return [];
            }

            $found = [];
            foreach ($different as $position => $name) {
                $found[$name] = $names[$position];
            }
            if ($renames !== null && $renames !== $found) {
                return [];
            }
            $renames = $found;
        }

        return $renames ?? [];
    }

    /**
     * Changes the synopsis and all references to it.
     *
     * @return array<int, Edit>
     */
    private function rename(Page $page, Synopsis $synopsis, string $name, string $newName, PhpSources $sources): array
    {
        // then nobody knows which function the text is about
        $isShared = false;
        foreach (Synopsis::findAll($page) as $other) {
            if ($other->element !== $synopsis->element && isset($other->parameters[$name])) {
                $signatures = $sources->findSignatures($other->name);
                $isShared = $isShared || $signatures === [] || isset($signatures[0]->parameters[$name]);
            }
        }

        $edits = [];
        foreach ($page->findAll('parameter') as $parameter) {
            if ($parameter->children !== [] || $page->text($parameter) !== $name) {
                continue;
            }

            $methodParameter = $parameter->closest('methodparam');
            $isReference = $methodParameter === null
                ? !$isShared && !ParameterNameRule::isAboutSomethingElse($parameter)
                : $methodParameter === $synopsis->parameters[$name];
            if ($isReference) {
                $edits[] = Edit::replaceInner($parameter, $newName);
            }
        }

        return $edits;
    }

    /**
     * @param non-empty-array<int, Parameter> $expected
     *
     * @return array<int, Finding>
     */
    private function checkReference(Page $page, Element $element, array $expected, string $subject): array
    {
        $parameter = $element->firstChild('parameter');
        \assert($parameter !== null);
        $isReference = ($parameter->attributes['role'] ?? '') === 'reference';

        foreach ($expected as $version) {
            if ($version->byReference === $isReference || $version->prefersReference) {
                return [];
            }
        }

        $start = $parameter->innerStart - $parameter->start;

        return [
            new Finding(
                self::PARAMETERS,
                $page->file,
                $page->line($element->start),
                $subject,
                $isReference ? 'the parameter is not passed by reference' : 'the parameter is passed by reference',
                [new Edit($parameter->start, $start, $isReference ? '<parameter>' : '<parameter role="reference">')]
            ),
        ];
    }

    /**
     * @param non-empty-array<int, Parameter> $expected
     *
     * @return array<int, Finding>
     */
    private function checkDefault(Page $page, Element $element, array $expected, bool $isVariant, string $subject): array
    {
        $isRepeated = ($element->attributes['rep'] ?? '') === 'repeat';
        $isOptional = $isRepeated || ($element->attributes['choice'] ?? '') === 'opt';
        $initializer = $element->firstChild('initializer');
        $documented = $initializer === null ? null : $this->normalizeDefault($this->decode($page->inner($initializer)));

        $defaults = [];
        $isAlwaysDifferent = true;
        foreach ($expected as $parameter) {
            if ($parameter->variadic || $isRepeated) {
                return [];
            }

            $default = $parameter->default === null || $parameter->default === 'UNKNOWN' ? null : $this->normalizeDefault($parameter->default);
            if ($parameter->isOptional() === $isOptional && $default === $documented) {
                $isAlwaysDifferent = false;
            }
            $defaults[\serialize([$parameter->isOptional(), $default])] = $parameter;
        }

        if (!$isAlwaysDifferent) {
            return [];
        }

        $newest = $expected[\array_key_last($expected)];
        // a variant can have its own default values, but not one that the documented type does not allow
        if ($isVariant && ($newest->default !== 'UNKNOWN' || $documented !== 'null' || \in_array('null', Synopsis::readTypes($page, $element) ?? ['null'], true))) {
            return [];
        }

        if (!$newest->isOptional()) {
            $message = 'the parameter is not optional';
        } elseif ($newest->default === 'UNKNOWN') {
            $message = $documented === null ? 'the parameter is optional' : 'the parameter is optional without a default value';
        } else {
            $message = 'the default value is ' . $newest->default;
        }

        return [
            new Finding(
                self::PARAMETERS,
                $page->file,
                $page->line($element->start),
                $subject,
                $message,
                \count($defaults) === 1 ? $this->replaceDefault($element, $newest) : []
            ),
        ];
    }

    /**
     * @return array<int, Edit>
     */
    private function replaceDefault(Element $element, Parameter $parameter): array
    {
        $edits = [];
        $isOptional = ($element->attributes['choice'] ?? '') === 'opt';
        if ($parameter->isOptional() !== $isOptional) {
            $edits[] = new Edit($element->start, $element->innerStart - $element->start, $isOptional ? '<methodparam>' : '<methodparam choice="opt">');
        }

        $initializer = $element->firstChild('initializer');
        $hasDefault = $parameter->isOptional() && $parameter->default !== 'UNKNOWN';
        if ($initializer !== null) {
            $edits[] = Edit::replace($initializer, $hasDefault ? $this->buildInitializer((string) $parameter->default) : '');
        } elseif ($hasDefault) {
            $edits[] = Edit::insert($element->innerEnd, $this->buildInitializer((string) $parameter->default));
        }

        return $edits;
    }

    private function buildInitializer(string $default): string
    {
        $value = \htmlspecialchars($default, \ENT_XML1 | \ENT_NOQUOTES);
        if (\in_array(\strtolower($default), ['null', 'true', 'false'], true)) {
            $value = '&' . \strtolower($default) . ';';
        } elseif (\preg_match('/^[a-z_][a-z_0-9:\\\\]*$/i', $default) === 1) {
            $value = '<constant>' . $value . '</constant>';
        }

        return '<initializer>' . $value . '</initializer>';
    }

    private function decode(string $xml): string
    {
        $text = (string) \preg_replace('/&(null|true|false);/', '$1', \strip_tags($xml));

        return \html_entity_decode($text, \ENT_QUOTES | \ENT_XML1);
    }

    private function normalizeDefault(string $default): string
    {
        // but not in a string
        $default = (string) \preg_replace('/(?:"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')(*SKIP)(*FAIL)|\s+/s', '', $default);
        // "0o644" and "0644", "\\Random\\IntervalBoundary::ClosedOpen" and "IntervalBoundary::ClosedOpen"
        $default = (string) \preg_replace(['/^0o(?=[0-7]+$)/i', '/^\\\\?(?:\w+\\\\)*(?=\w)/'], ['0', ''], $default);
        $default = \str_replace('\'', '"', $default);
        $lower = \strtolower($default);
        if ($lower === 'array()') {
            return '[]';
        }

        return \in_array($lower, ['null', 'true', 'false'], true) ? $lower : $default;
    }

    /**
     * @param non-empty-array<int, Signature> $signatures
     *
     * @return array<int, Finding>
     */
    private function checkModifiers(Page $page, Synopsis $synopsis, array $signatures): array
    {
        $elements = \array_values(\array_filter(
            $synopsis->element->childrenNamed('modifier'),
            static fn (Element $modifier): bool => ($modifier->attributes['role'] ?? '') !== 'attribute'
        ));
        if ($elements === []) {
            return [];
        }

        $documented = \array_map(static fn (Element $modifier): string => $page->text($modifier), $elements);
        $expected = [];
        foreach ($signatures as $signature) {
            if ($signature->modifiers === null || \array_diff($signature->modifiers, $documented) === [] && \array_diff($documented, $signature->modifiers) === []) {
                return [];
            }
            $expected[\implode(' ', $signature->modifiers)] = $signature->modifiers;
        }

        $first = $elements[0];
        $last = $elements[\count($elements) - 1];
        $newest = $expected[\array_key_last($expected)];

        return [
            new Finding(
                self::MODIFIERS,
                $page->file,
                $page->line($first->start),
                $synopsis->name . '()',
                'the modifiers are "' . \implode('" or "', \array_keys($expected)) . '", not "' . \implode(' ', $documented) . '"',
                // some methods can be called in both ways, and the manual describes the one that is not deprecated
                \count($expected) === 1 && \in_array('static', $newest, true) === \in_array('static', $documented, true) ? [
                    new Edit(
                        $first->start,
                        $last->end - $first->start,
                        \implode(' ', \array_map(static fn (string $modifier): string => '<modifier>' . $modifier . '</modifier>', $newest))
                    ),
                ] : []
            ),
        ];
    }
}
