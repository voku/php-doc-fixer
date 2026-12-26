<?php

declare(strict_types=1);

namespace voku\tests\Manual;

use PHPUnit\Framework\TestCase;
use voku\PhpDocFixer\Manual\Xml\Edit;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * @internal
 */
final class PageTest extends TestCase
{
    public function testPositions(): void
    {
        $page = new Page('a.xml', "<?xml version=\"1.0\"?>\n<!DOCTYPE a [<!ENTITY b \"c\">]>\n<!-- <a> -->\n<a x=\"1\" y='2 > 1'>\n<b/><![CDATA[</a>]]> <c>d  e</c></a>");

        [$a] = $page->findAll('a');
        static::assertSame(['x' => '1', 'y' => '2 > 1'], $a->attributes);
        static::assertSame(['b', 'c'], [$a->children[0]->name, $a->children[1]->name]);
        static::assertSame(4, $page->line($a->start));
        static::assertSame('d  e', $page->inner($a->children[1]));
        static::assertSame('d e', $page->text($a->children[1]));
        static::assertSame($a, $a->children[1]->closest('a'));
    }

    /**
     * @dataProvider provideBrokenXml
     */
    public function testBrokenXml(string $xml, string $message): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage($message);

        new Page('a.xml', $xml);
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public function provideBrokenXml(): iterable
    {
        yield 'wrong order' => ["<a>\n<b></a></b>", 'Unexpected "</a>" in a.xml:2'];
        yield 'not closed' => ["\n<a><b></b>", '"<a>" is not closed in a.xml:2'];
        yield 'not opened' => ['</a>', 'Unexpected "</a>" in a.xml:1'];
    }

    public function testTooMuchForTheRegularExpression(): void
    {
        $limit = (string) \ini_set('pcre.backtrack_limit', '1');

        try {
            $this->expectException(\UnexpectedValueException::class);
            $this->expectExceptionMessage('Could not parse a.xml: Backtrack limit exhausted');

            new Page('a.xml', '<!--' . \str_repeat('x', 1000) . '--><a/>');
        } finally {
            \ini_set('pcre.backtrack_limit', $limit);
        }
    }

    public function testFindText(): void
    {
        $page = new Page('a.xml', '<a><!-- b > b --><c b="b">b<!-- --></c><![CDATA[b]]></a>');

        static::assertSame(26, $page->findText($page->root, 'b'));
        static::assertNull($page->findText($page->root, 'c'));
    }

    public function testApplySkipsOverlappingEdits(): void
    {
        $page = new Page('a.xml', '0123456789');
        $overlap = new Edit(3, 3, 'x');

        static::assertSame(['01ab789', [$overlap]], $page->apply([new Edit(2, 3, 'a'), new Edit(5, 2, 'b'), $overlap]));
        static::assertSame(['0a123456789b', []], $page->apply([Edit::insert(10, 'b'), Edit::insert(1, 'a')]));
    }

    public function testConvertParagraphs(): void
    {
        $xml = '<para>a <literal>b</literal> &null;</para><para>a<simplelist/></para><para>a &example.outputs;</para><para>unchanged</para>';
        $page = new Page('a.xml', $xml);
        $edits = [];
        foreach (\array_slice($page->findAll('para'), 0, 3) as $para) {
            $edits[] = new Edit($para->innerStart, 1, 'z');
        }

        $conversions = $page->convertParagraphs($edits);
        static::assertSame(
            '<simpara>z <literal>b</literal> &null;</simpara><para>z<simplelist/></para><para>z &example.outputs;</para><para>unchanged</para>',
            $page->apply([...$edits, ...\array_merge(...$conversions)])[0]
        );
    }
}
