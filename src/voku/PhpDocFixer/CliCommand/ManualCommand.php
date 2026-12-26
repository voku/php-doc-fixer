<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\CliCommand;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\ManualFixer;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Xml\Snippets;

/**
 * Checks the PHP manual with everything that we have, and fixes what is certain.
 */
final class ManualCommand extends Command
{
    public const COMMAND_NAME = 'manual';

    protected function configure(): void
    {
        $topics = '';
        foreach (ManualFixer::topics() as $topic => $description) {
            $topics .= \sprintf("  <info>%-20s</info> %s\n", $topic, $description);
        }

        $this
            ->setName(self::COMMAND_NAME)
            ->setDescription('Check the PHP manual against php-src, and fix it.')
            ->setHelp("Topics:\n" . $topics)
            ->addArgument('path', InputArgument::OPTIONAL, 'The manual, a directory or a page of it', '../doc-en')
            ->addOption('php-src', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'A directory of php-src, or "<directory>@<git ref>". For a single git clone, the four newest release branches are added.', ['../php-src'])
            ->addOption('fix', null, InputOption::VALUE_NONE, 'Write the fixes into the files')
            ->addOption('only', null, InputOption::VALUE_REQUIRED, 'Only these topics, separated by a comma')
            ->addOption('report', null, InputOption::VALUE_REQUIRED, 'Write everything, also what needs a manual review, into this Markdown file');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // the C files of php-src need more than the default of 128 MB
        \ini_set('memory_limit', '-1');

        $path = \realpath((string) $input->getArgument('path'));
        if ($path === false) {
            $output->writeln('<error>The path "' . $input->getArgument('path') . '" does not exist.</error>');

            return self::INVALID;
        }

        $topics = \array_values(\array_filter(\array_map('trim', \explode(',', (string) $input->getOption('only')))));
        $unknown = \array_diff($topics, \array_keys(ManualFixer::topics()));
        if ($unknown !== []) {
            $output->writeln('<error>Unknown topic: ' . \implode(', ', $unknown) . '. Use one of: ' . \implode(', ', \array_keys(ManualFixer::topics())) . '</error>');

            return self::INVALID;
        }

        try {
            /** @var array<int, string> $phpSources */
            $phpSources = $input->getOption('php-src');
            $sources = PhpSources::fromPaths($phpSources);
        } catch (\InvalidArgumentException $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return self::INVALID;
        }
        $output->writeln('PHP versions: ' . \implode(', ', $sources->labels()));

        $isFix = $input->getOption('fix') === true;
        $root = $this->findRoot($path);
        $fixer = new ManualFixer($sources, $topics, null, Snippets::read($root));
        $fixable = $open = $errors = [];
        foreach (ManualFixer::findPages($path) as $page) {
            $displayPath = \ltrim(\substr($page, \strlen($root)), '/\\');

            try {
                [$pageFixable, $pageOpen] = $fixer->processFile($page, \str_replace('\\', '/', $displayPath), $isFix);
            } catch (\UnexpectedValueException $exception) {
                $errors[] = $exception->getMessage();

                continue;
            }
            \array_push($fixable, ...$pageFixable);
            \array_push($open, ...$pageOpen);
        }

        foreach ($fixable as $finding) {
            $output->writeln($this->format($finding));
        }
        if ($output->isVerbose()) {
            foreach ($open as $finding) {
                $output->writeln('[review] ' . $this->format($finding));
            }
        }
        $this->writeSummary($output, $fixable, $open, $isFix);

        foreach ($errors as $error) {
            $output->writeln('<error>' . $error . '</error>');
        }

        $report = $input->getOption('report');
        if (\is_string($report) && \file_put_contents($report, $this->createReport($sources, $fixable, $open, $errors, $isFix)) === false) {
            $output->writeln('<error>Could not write the report.</error>');

            return self::FAILURE;
        }

        return $errors !== [] || (!$isFix && $fixable !== []) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * The patches need the path in the repository, e.g. "reference/array/functions/count.xml".
     */
    private function findRoot(string $path): string
    {
        $directory = \is_file($path) ? \dirname($path) : $path;
        for ($root = $directory; $root !== \dirname($root); $root = \dirname($root)) {
            if (\file_exists($root . '/.git') || \file_exists($root . '/language-defs.ent')) {
                return $root;
            }
        }

        return $directory;
    }

    private function format(Finding $finding): string
    {
        return $finding->file . ':' . $finding->line . ' [' . $finding->topic . '] ' . $finding->subject . ': ' . $finding->message;
    }

    /**
     * @param array<int, Finding> $fixable
     * @param array<int, Finding> $open
     */
    private function writeSummary(OutputInterface $output, array $fixable, array $open, bool $isFix): void
    {
        $rows = [];
        foreach ([1 => $fixable, 3 => $open] as $column => $findings) {
            foreach ($findings as $finding) {
                $rows[$finding->topic] ??= [$finding->topic, 0, 0, 0];
                ++$rows[$finding->topic][$column === 1 && $finding->isPatch ? 2 : $column];
            }
        }
        \ksort($rows);
        $total = ['total', ...\array_map(static fn (int $column): int => (int) \array_sum(\array_column($rows, $column)), [1, 2, 3])];

        $verb = $isFix ? 'fixed' : 'fixable';
        (new Table($output))
            ->setHeaders(['topic', $verb . ' by rules', $verb . ' by patches', 'to review'])
            ->setRows([...\array_values($rows), $total])
            ->render();
    }

    /**
     * @param array<int, Finding> $fixable
     * @param array<int, Finding> $open
     * @param array<int, string>  $errors  One for each page that could not be checked.
     */
    private function createReport(PhpSources $sources, array $fixable, array $open, array $errors, bool $isFix): string
    {
        $report = "# PHP manual\n\nCompared with PHP " . \implode(', ', $sources->labels()) . ".\n";
        if ($errors !== []) {
            $report .= "\n## Not checked (" . \count($errors) . ")\n\n- " . \implode("\n- ", $errors) . "\n";
        }

        $descriptions = ManualFixer::topics();
        foreach ([$isFix ? 'Fixed' : 'Fixable' => $fixable, 'To review' => $open] as $title => $findings) {
            $report .= "\n## " . $title . ' (' . \count($findings) . ")\n";
            $lines = [];
            foreach ($findings as $finding) {
                $lines[$finding->topic][] = '- `' . $finding->file . ':' . $finding->line . '` ' . $finding->subject . ': ' . $finding->message;
            }
            \ksort($lines);
            foreach ($lines as $topic => $topicLines) {
                $report .= "\n### " . $topic . "\n\n" . \ucfirst($descriptions[$topic] ?? '') . ":\n\n" . \implode("\n", $topicLines) . "\n";
            }
        }

        return $report;
    }
}
