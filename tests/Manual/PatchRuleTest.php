<?php

declare(strict_types=1);

namespace voku\tests\Manual;

use voku\PhpDocFixer\Manual\Rule\PatchRule;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * @internal
 */
final class PatchRuleTest extends ManualTestCase
{
    private const PATCH = <<<'E'
What the patch is about

--- a/reference/demo/demo.xml
+++ b/reference/demo/demo.xml
@@ -1,7 +1,8 @@
 <a>
 one
 two
-three
+THREE
+3.5
 four
 five
 six
@@ -9,4 +10,3 @@
 nine

-ten
 </a>

E;

    private const PAGE = "<a>\none\ntwo\nthree\nfour\nfive\nsix\nseven\neight\nnine\n\nten\n</a>\n";

    private const PATCHED = "<a>\none\ntwo\nTHREE\n3.5\nfour\nfive\nsix\nseven\neight\nnine\n\n</a>\n";

    public function testApply(): void
    {
        static::assertSame(['4 demo.xml: patch with 2 change(s)'], static::check($this->createRule(), self::PAGE));
        static::assertSame(self::PATCHED, $this->fix($this->createRule(), self::PAGE));
    }

    public function testAlreadyApplied(): void
    {
        static::assertSame([], static::check($this->createRule(), self::PATCHED));
    }

    public function testOnlyOnePartIsMissing(): void
    {
        $page = \str_replace("three\n", "THREE\n3.5\n", self::PAGE);

        static::assertSame(['13 demo.xml: patch with 1 change(s)'], static::check($this->createRule(), $page));
        static::assertSame(self::PATCHED, $this->fix($this->createRule(), $page));
    }

    public function testOtherContextIsOk(): void
    {
        $page = \str_replace(['one', 'six'], ['1', '6'], self::PAGE);

        static::assertSame(\str_replace(['one', 'six'], ['1', '6'], self::PATCHED), $this->fix($this->createRule(), $page));
    }

    public function testOutdated(): void
    {
        $page = \str_replace('three', 'something else', self::PAGE);

        static::assertSame(['? 1 demo.xml: the page was changed, so the patch does not apply any more'], static::check($this->createRule(), $page));
        static::assertSame($page, $this->fix($this->createRule(), $page));
    }

    public function testAmbiguous(): void
    {
        $page = \str_replace('</a>', '<a>' . \substr(self::PAGE, 3) . '</a>', self::PAGE);

        static::assertSame(['? 1 demo.xml: the page was changed, so the patch does not apply any more'], static::check($this->createRule(), $page));
    }

    public function testAmbiguousBecauseOfEqualLines(): void
    {
        $directory = $this->createDirectory();
        \file_put_contents($directory . '/demo.diff', "Title\n\n--- a/reference/demo/demo.xml\n+++ b/reference/demo/demo.xml\n@@ -1,2 +1,2 @@\n-one\n one\n+two\n");
        $rule = new PatchRule($directory);

        static::assertSame(['2 demo.xml: patch with 1 change(s)'], static::check($rule, "one\none\n"));
        static::assertSame(['? 1 demo.xml: the page was changed, so the patch does not apply any more'], static::check($rule, "one\none\none\n"));
    }

    public function testOtherPage(): void
    {
        static::assertSame([], static::check($this->createRule(), self::PAGE, 'reference/other/demo/demo.xml'));
    }

    public function testShippedPatchesAreReadable(): void
    {
        $files = \glob(PatchRule::DIRECTORY . '/*.diff') ?: [];
        static::assertNotSame([], $files);
        static::assertSame(\array_map(static fn (string $file): string => \basename($file, '.diff'), $files), \array_keys(PatchRule::topics()));

        $rule = new PatchRule();
        foreach ($files as $file) {
            $patch = (string) \file_get_contents($file);
            static::assertMatchesRegularExpression('/^\w.+\n\n--- a\//', $patch, $file);

            \preg_match_all('~^\+\+\+ b/(\S+)$~m', $patch, $pages);
            foreach ($pages[1] as $page) {
                static::assertNotSame([], $rule->check(new Page($page, ''), static::sources()), $page);
            }
        }
    }

    private function createRule(): PatchRule
    {
        $directory = $this->createDirectory();
        // an empty context line starts with a space
        \file_put_contents($directory . '/demo.diff', \str_replace(" nine\n\n", " nine\n \n", self::PATCH));

        return new PatchRule($directory);
    }
}
