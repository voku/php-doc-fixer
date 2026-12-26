<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\XmlDocs;

use voku\PhpDocFixer\Manual\Synopsis;
use voku\PhpDocFixer\Manual\Xml\Edit;
use voku\PhpDocFixer\Manual\Xml\Element;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * Changes only the bytes of the types, everything else in the file stays as it is.
 */
final class XmlWriter
{
    private string $xml_file_path;

    public function __construct(string $xml_file_path)
    {
        $this->xml_file_path = $xml_file_path;
    }

    /**
     * @param array $newTypes
     * @param string $functionNameOrMethodName The function or method synopsis name to update.
     *
     * @return bool
     *
     * @phpstan-param array{return: string, params?: array<string, string>} $newTypes
     */
    public function fix(array $newTypes, string $functionNameOrMethodName): bool
    {
        return $this->fixMany([$functionNameOrMethodName => $newTypes]) > 0;
    }

    /**
     * @param array<string, array{return: string, params?: array<string, string>}> $newTypesByFunctionName Updates keyed by function or method synopsis name.
     */
    public function fixMany(array $newTypesByFunctionName): int
    {
        $content = \file_get_contents($this->xml_file_path);
        if ($content === false) {
            throw new \InvalidArgumentException('Could not read the file: ' . $this->xml_file_path);
        }

        $page = new Page($this->xml_file_path, $content);
        $edits = [];
        $updatedEntries = [];
        foreach ($page->findAll('methodsynopsis', 'constructorsynopsis') as $synopsis) {
            $nameElement = $synopsis->firstChild('methodname');
            $name = $nameElement === null ? '' : $page->text($nameElement);
            if (!isset($newTypesByFunctionName[$name])) {
                continue;
            }

            $newEdits = $this->findEdits($page, $synopsis, $newTypesByFunctionName[$name]);
            if ($newEdits !== []) {
                \array_push($edits, ...$newEdits);
                $updatedEntries[$name] = true;
            }
        }

        if ($edits !== []) {
            \file_put_contents($this->xml_file_path, $page->apply($edits)[0]);
        }

        return \count($updatedEntries);
    }

    /**
     * @param array{return: string, params?: array<string, string>} $newTypes
     *
     * @return array<int, Edit>
     */
    private function findEdits(Page $page, Element $synopsis, array $newTypes): array
    {
        $edits = [$this->findEdit($page, $synopsis, $newTypes['return'] ?? '')];
        foreach ($synopsis->childrenNamed('methodparam') as $parameter) {
            $nameElement = $parameter->firstChild('parameter');
            $name = $nameElement === null ? '' : $page->text($nameElement);
            $edits[] = $this->findEdit($page, $parameter, $newTypes['params'][$name] ?? '');
        }

        return \array_values(\array_filter($edits));
    }

    /**
     * @param Element $parent The synopsis or the parameter.
     */
    private function findEdit(Page $page, Element $parent, string $newType): ?Edit
    {
        $type = $parent->firstChild('type');
        $documented = Synopsis::readTypes($page, $parent);
        if ($type === null || $documented === null || $newType === '' || $this->normalizeTypeList($documented) === $newType) {
            return null;
        }

        return Edit::replace($type, $this->buildTypeXml(\explode('|', $newType)));
    }

    /**
     * @param array<int, string> $types
     */
    private function buildTypeXml(array $types): string
    {
        $typeXml = '<type>' . \implode('</type><type>', $types) . '</type>';

        return \count($types) === 1 ? $typeXml : '<type class="union">' . $typeXml . '</type>';
    }

    /**
     * @param array<int, string> $types
     */
    private function normalizeTypeList(array $types): string
    {
        $types = \array_values(\array_unique($types));
        \sort($types);

        return \implode('|', $types);
    }
}
