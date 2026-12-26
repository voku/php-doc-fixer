<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual;

use voku\PhpDocFixer\Manual\Xml\Element;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * The synopsis of a function or method on a page.
 */
final class Synopsis
{
    private const ELEMENTS = ['methodsynopsis', 'constructorsynopsis', 'destructorsynopsis'];

    /**
     * @param array<string, Element> $parameters The "methodparam" elements by the name of the parameter.
     */
    private function __construct(
        public readonly Element $element,
        public readonly Element $nameElement,
        public readonly string $name,
        public readonly array $parameters
    ) {
    }

    /**
     * @return array<int, self>
     */
    public static function findAll(Page $page): array
    {
        $synopses = [];
        foreach ($page->findAll(...self::ELEMENTS) as $element) {
            $name = $element->firstChild('methodname');
            // the signature of a callback is described in the section of the parameter
            if ($name === null || $element->closest('variablelist') !== null || $element->closest('refsect1') === null) {
                continue;
            }

            $parameters = [];
            foreach ($element->childrenNamed('methodparam') as $parameter) {
                $parameterName = $parameter->firstChild('parameter');
                if ($parameterName !== null) {
                    $parameters[\ltrim($page->text($parameterName), '$.')] = $parameter;
                }
            }

            $synopses[] = new self($element, $name, \ltrim($page->text($name), '\\'), $parameters);
        }

        return $synopses;
    }

    public function className(): ?string
    {
        $position = \strrpos($this->name, '::');

        return $position === false ? null : \substr($this->name, 0, $position);
    }

    /**
     * @return array<int, string>|null Null if there is no type, or one that can not be compared.
     */
    public static function readTypes(Page $page, Element $element): ?array
    {
        $type = $element->firstChild('type');
        if ($type === null) {
            return null;
        }

        if ($type->children === []) {
            return [\ltrim($page->text($type), '\\')];
        }

        if (($type->attributes['class'] ?? '') !== 'union') {
            return null;
        }

        return \array_map(static fn (Element $child): string => \ltrim($page->text($child), '\\'), $type->childrenNamed('type'));
    }
}
