<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Rule;

use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\Source\Declaration;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * Finds functions, classes and methods that are new in one of the PHP versions, but have no page yet.
 *
 * Older ones are not reported: most of them have no page on purpose, e.g. the old aliases of the pgsql extension.
 * The pages of the patches count too, but only if their topic is selected.
 */
final class MissingPageRule implements ManualRule
{
    public const TOPIC = 'missing-pages';

    private const WITHOUT_PAGE = [
        // a function since PHP 8.5, but the language reference describes it
        'clone()',
        // only in a debug build of PHP
        'dom\\htmldocument::debuggettemplatecount()',
    ];

    /**
     * @var array<string, array<string, true>> For each page the lower-case names in the format of "Declaration::$name".
     */
    private array $names = [];

    public static function topics(): array
    {
        return [self::TOPIC => 'new functions, classes and methods without a page'];
    }

    public function check(Page $page, PhpSources $sources): array
    {
        // the page is checked again after each change, only the last result counts
        $this->names[$page->file] = [];
        foreach ($page->findAll('refname') as $name) {
            $this->add($page, $page->text($name) . '()');
        }

        // the page of a class, the synopsis does not always have the namespace
        foreach ($page->findAll('titleabbrev') as $title) {
            $this->add($page, $page->text($title));
        }

        return [];
    }

    public function finish(PhpSources $sources): array
    {
        $documented = \array_merge(...\array_values($this->names));
        $old = $sources->sources[0]->declarations();
        $missing = $methods = [];
        foreach ($sources->newest()->declarations() as $key => $declaration) {
            if (isset($old[$key]) || isset($documented[$key]) || \in_array($key, self::WITHOUT_PAGE, true)) {
                continue;
            }

            $since = $this->findFirstVersion($key, $sources);
            $class = $declaration->className();
            if ($class === null) {
                $missing[] = $this->createFinding($declaration, $declaration->name, 'new in PHP ' . $since . ', but there is no page');
            } elseif (isset($documented[\strtolower($class)])) {
                $methods[$class][$since][] = $declaration;
            }
        }

        // one line for each class, because the others would be hard to find between 25 methods of the same class
        foreach ($methods as $class => $versions) {
            foreach ($versions as $since => $declarations) {
                $names = \array_map(static fn (Declaration $method): string => \substr($method->name, \strlen($class) + 2), $declarations);
                $missing[] = $this->createFinding($declarations[0], $class, 'new in PHP ' . $since . ', but there is no page: ' . \implode(', ', $names));
            }
        }

        \usort($missing, static fn (Finding $a, Finding $b): int => [$a->file, $a->line] <=> [$b->file, $b->line]);

        return $missing;
    }

    private function add(Page $page, string $name): void
    {
        $this->names[$page->file][\strtolower(\ltrim($name, '\\'))] = true;
    }

    private function findFirstVersion(string $key, PhpSources $sources): string
    {
        foreach ($sources->sources as $source) {
            if (isset($source->declarations()[$key])) {
                return $source->label;
            }
        }

        return $sources->newest()->label;
    }

    /**
     * There is no file in the manual yet, so it is the one in php-src.
     */
    private function createFinding(Declaration $declaration, string $subject, string $message): Finding
    {
        return new Finding(self::TOPIC, 'php-src/' . $declaration->file, $declaration->line, $subject, $message);
    }
}
