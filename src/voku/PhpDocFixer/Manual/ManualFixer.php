<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual;

use Symfony\Component\Finder\Finder;
use voku\PhpDocFixer\Manual\Rule\ChangelogRule;
use voku\PhpDocFixer\Manual\Rule\DeprecationRule;
use voku\PhpDocFixer\Manual\Rule\ExampleRule;
use voku\PhpDocFixer\Manual\Rule\ExceptionRule;
use voku\PhpDocFixer\Manual\Rule\IniSettingRule;
use voku\PhpDocFixer\Manual\Rule\ManualRule;
use voku\PhpDocFixer\Manual\Rule\MissingPageRule;
use voku\PhpDocFixer\Manual\Rule\ParameterNameRule;
use voku\PhpDocFixer\Manual\Rule\PatchRule;
use voku\PhpDocFixer\Manual\Rule\PlaceholderRule;
use voku\PhpDocFixer\Manual\Rule\ReturnValueRule;
use voku\PhpDocFixer\Manual\Rule\Rule;
use voku\PhpDocFixer\Manual\Rule\SynopsisRule;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Xml\Page;
use voku\PhpDocFixer\Manual\Xml\Snippets;

/**
 * Runs all rules for all pages.
 */
final class ManualFixer
{
    /**
     * A change can make another one possible, e.g. the new name of a parameter for its default value.
     */
    private const MAX_PASSES = 5;

    /**
     * The patches are first: they were written for the text as it is in the manual.
     *
     * @var array<int, class-string<Rule>>
     */
    public const RULES = [
        PatchRule::class,
        SynopsisRule::class,
        ParameterNameRule::class,
        ReturnValueRule::class,
        DeprecationRule::class,
        ChangelogRule::class,
        IniSettingRule::class,
        ExceptionRule::class,
        ExampleRule::class,
        PlaceholderRule::class,
        MissingPageRule::class,
    ];

    /**
     * @var array<int, Rule>
     */
    private array $rules;

    /**
     * @param array<int, string>    $topics An empty list means all topics.
     * @param array<int, Rule>|null $rules
     * @param array<string, string> $snippets See "Snippets".
     */
    public function __construct(
        private readonly PhpSources $sources,
        private readonly array $topics = [],
        ?array $rules = null,
        private array $snippets = []
    ) {
        $this->rules = $rules ?? \array_map(static fn (string $rule): Rule => new $rule(), self::RULES);
    }

    /**
     * Checks everything in the path. The shared texts of the patches are part of it, but only if a page uses them.
     *
     * @param string             $root   The directory of the manual, the patches are relative to it.
     * @param array<int, string> $errors One for each file that could not be checked, also for the stubs of php-src.
     *
     * @return array{0: array<int, Finding>, 1: array<int, Finding>} See "processFile()".
     */
    public function processPath(string $root, string $path, bool $write, array &$errors = []): array
    {
        $this->snippets += Snippets::read($root);
        [$texts, $open] = $this->findNewTexts($root, $errors);

        $fixed = $usedTexts = [];
        foreach ([...self::findPages($path), ...$this->findNewPages($root, $path)] as $page) {
            try {
                [$content, $pageFixed, $pageOpen] = $this->processAndWrite($page, self::relativePath($root, $page), $write);
            } catch (\UnexpectedValueException $exception) {
                $errors[] = $exception->getMessage();

                continue;
            }
            \array_push($fixed, ...$pageFixed);
            \array_push($open, ...$pageOpen);

            // also if the page is not changed, because an earlier run could have stopped before it wrote the text
            foreach ($texts as $file => $names) {
                if (\preg_match('/&(?:' . \implode('|', \array_map('preg_quote', $names)) . ');/', $content) === 1) {
                    $usedTexts[$file] = true;
                }
            }
        }

        foreach (\array_keys($usedTexts) as $file) {
            \array_push($fixed, ...$this->processFile($root . '/' . $file, $file, $write)[0]);
        }

        foreach ($path === $root ? $this->rules : [] as $rule) {
            if ($rule instanceof ManualRule && $this->isWanted($rule)) {
                \array_push($open, ...$rule->finish($this->sources));
            }
        }

        foreach ($this->sources->sources as $source) {
            \array_push($errors, ...$source->errors());
        }

        return [$fixed, $open];
    }

    /**
     * @return array<string, string>
     */
    public static function topics(): array
    {
        $topics = \array_merge(...\array_map(static fn (string $rule): array => $rule::topics(), self::RULES));
        \ksort($topics);

        return $topics;
    }

    /**
     * @return array<int, string> The absolute paths of the pages.
     */
    public static function findPages(string $path): array
    {
        if (\is_file($path)) {
            return [$path];
        }

        $files = [];
        foreach ((new Finder())->files()->in($path)->name('*.xml')->sortByName() as $file) {
            $files[] = $file->getPathname();
        }

        return $files;
    }

    /**
     * @return array{0: array<int, Finding>, 1: array<int, Finding>} The fixed ones (or the ones that can be fixed,
     *                                                               without "$write") and all others.
     *
     * @throws \UnexpectedValueException If the page can not be checked.
     */
    public function processFile(string $path, string $displayPath, bool $write): array
    {
        [, $fixed, $open] = $this->processAndWrite($path, $displayPath, $write);

        return [$fixed, $open];
    }

    /**
     * @return array{0: string, 1: array<int, Finding>, 2: array<int, Finding>} See "process()".
     *
     * @throws \UnexpectedValueException If the page can not be checked.
     */
    private function processAndWrite(string $path, string $displayPath, bool $write): array
    {
        $original = $content = $this->read($path, $displayPath);
        [$content, $fixed, $open] = $this->process($displayPath, $content);

        if ($write && $content !== $original) {
            $this->write($path, $content);
        }

        return [$content, $fixed, $open];
    }

    private function read(string $path, string $displayPath): string
    {
        $isNew = !\file_exists($path) && $this->findPatchRule()?->isNewFile($displayPath) === true;
        $content = $isNew ? '' : @\file_get_contents($path);
        if ($content === false) {
            throw new \UnexpectedValueException('Could not read ' . $displayPath);
        }

        return $content;
    }

    /**
     * @return array{0: string, 1: array<int, Finding>, 2: array<int, Finding>} The new content, what was changed, and
     *                                                                         all others.
     */
    private function process(string $displayPath, string $content): array
    {
        $fixed = [];
        $open = [];
        for ($pass = 0; $pass < self::MAX_PASSES; ++$pass) {
            $page = new Page($displayPath, $content, $this->snippets);
            $findings = $this->check($page);
            $open = \array_values(\array_filter($findings, static fn (Finding $finding): bool => !$finding->isFixable()));
            $fixable = \array_values(\array_filter($findings, static fn (Finding $finding): bool => $finding->isFixable()));
            if ($fixable === []) {
                break;
            }

            // a rule has to see the patched page, otherwise both could add the same text
            $patches = \array_values(\array_filter($fixable, static fn (Finding $finding): bool => $finding->isPatch));
            $fixable = $patches === [] ? $fixable : $patches;

            [$content, $applied] = $this->apply($page, $fixable);
            \array_push($fixed, ...$applied);
            // a broken file is worse than an outdated one
            new Page($displayPath, $content);
        }

        return [$content, $fixed, $open];
    }

    /**
     * Reads the shared texts that the patches add, so that the pages can use them.
     *
     * @param array<int, string> $errors One for each file that could not be checked.
     *
     * @return array{0: array<string, non-empty-array<int, string>>, 1: array<int, Finding>} The names of the new texts
     *                                                                                     by the file, and the findings
     *                                                                                     that need a review.
     */
    private function findNewTexts(string $root, array &$errors): array
    {
        $rule = $this->findPatchRule();
        if ($rule === null) {
            return [[], []];
        }

        $texts = $open = [];
        foreach ($rule->findFiles($this->topics) as $file) {
            $isThere = \is_file($root . '/' . $file) || $rule->isNewFile($file);
            if (!$isThere || !\str_ends_with($file, '.ent')) {
                continue;
            }

            try {
                $old = $this->read($root . '/' . $file, $file);
                [$content, , $fileOpen] = $this->process($file, $old);
            } catch (\UnexpectedValueException $exception) {
                $errors[] = $exception->getMessage();

                continue;
            }
            \array_push($open, ...$fileOpen);

            $new = \array_diff_key(Snippets::parse($content), Snippets::parse($old));
            $this->snippets += $new;
            if ($new !== []) {
                $texts[$file] = \array_keys($new);
            }
        }

        return [$texts, $open];
    }

    /**
     * A page is only created if there is a directory for it, because not every manual has every extension.
     *
     * @return array<int, string> The absolute paths of the pages that a patch creates.
     */
    private function findNewPages(string $root, string $path): array
    {
        $rule = $this->findPatchRule();
        if ($rule === null) {
            return [];
        }

        $pages = [];
        foreach ($rule->findFiles($this->topics) as $file) {
            $page = $root . '/' . $file;
            if (
                \str_ends_with($file, '.xml')
                && $rule->isNewFile($file)
                && !\file_exists($page)
                && \is_dir(\dirname($page))
                && \str_starts_with($page, \rtrim($path, '/\\') . '/')
            ) {
                $pages[] = $page;
            }
        }

        return $pages;
    }

    private function findPatchRule(): ?PatchRule
    {
        foreach ($this->rules as $rule) {
            if ($rule instanceof PatchRule) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * The patches need the path in the repository, e.g. "reference/array/functions/count.xml".
     */
    private static function relativePath(string $root, string $page): string
    {
        return \str_replace('\\', '/', \ltrim(\substr($page, \strlen($root)), '/\\'));
    }

    /**
     * The old page is only replaced by a complete new one, e.g. if the disk is full.
     */
    private function write(string $path, string $content): void
    {
        $temporary = $path . '.' . \bin2hex(\random_bytes(4)) . '.tmp';
        if (
            @\file_put_contents($temporary, $content) !== \strlen($content)
            || (\file_exists($path) && !@\chmod($temporary, (int) \fileperms($path) & 0777))
            || !@\rename($temporary, $path)
        ) {
            @\unlink($temporary);

            throw new \RuntimeException('Could not write "' . $path . '".');
        }
    }

    /**
     * @return array<int, Finding>
     */
    private function check(Page $page): array
    {
        $findings = [];
        foreach ($this->rules as $rule) {
            // the shared texts are no pages
            if (!$rule instanceof PatchRule && \str_ends_with($page->file, '.ent')) {
                continue;
            }

            if (!$this->isWanted($rule)) {
                continue;
            }

            foreach ($rule->check($page, $this->sources) as $finding) {
                if ($this->topics === [] || \in_array($finding->topic, $this->topics, true)) {
                    $findings[] = $finding;
                }
            }
        }

        return $findings;
    }

    private function isWanted(Rule $rule): bool
    {
        return $this->topics === [] || \array_intersect(\array_keys($rule::topics()), $this->topics) !== [];
    }

    /**
     * A finding is only applied as a whole. If it overlaps with another one, then the next pass finds it again.
     *
     * @param non-empty-array<int, Finding> $findings
     *
     * @return array{0: string, 1: non-empty-array<int, Finding>}
     */
    private function apply(Page $page, array $findings): array
    {
        $applied = [];
        $edits = [];
        foreach ($findings as $finding) {
            $candidate = [...$edits, ...$finding->edits];
            if ($page->apply($candidate)[1] !== []) {
                continue;
            }

            $edits = $candidate;
            $applied[] = $finding;
        }

        if ($applied === []) {
            throw new \LogicException('The changes of "' . $findings[0]->subject . '" in ' . $page->file . ' overlap.');
        }

        $byRules = \array_merge(...\array_map(
            static fn (Finding $finding): array => $finding->isPatch ? [] : $finding->edits,
            $applied
        ));

        foreach ($page->convertParagraphs($byRules) as $conversion) {
            // e.g. a patch can already have replaced the paragraph
            $candidate = [...$edits, ...$conversion];
            $edits = $page->apply($candidate)[1] === [] ? $candidate : $edits;
        }

        return [$page->apply($edits)[0], $applied];
    }
}
