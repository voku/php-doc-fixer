<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Source;

use Symfony\Component\Finder\Finder;

/**
 * The functions in the C files, to find out what a PHP function can do.
 */
final class CFunctions
{
    /**
     * How far to follow the calls of a function, e.g. "PHP_FUNCTION(foo)" > "php_foo()" > "php_foo_error()".
     */
    private const MAX_DEPTH = 3;

    private const PHP_FUNCTION = '/\b(?:PHP_FUNCTION|ZEND_FUNCTION|PHP_NAMED_FUNCTION|PHP_METHOD|ZEND_METHOD|IC_METHOD)\(\s*([\w\s,]+?)\s*\)/';

    /**
     * @var array<string, array{file: string, body: string}> Keyed by the lower-case name of the PHP function.
     */
    private array $phpFunctions = [];

    /**
     * @var array<string, array<string, string>> The bodies by the name of the C function or macro and by the file.
     */
    private array $functions = [];

    public function __construct(string $path)
    {
        $files = (new Finder())->files()->in($path)->exclude('tests')->name(['*.c', '*.cpp', '*.h'])->notName('*_arginfo.h');
        foreach ($files as $file) {
            $this->readFile($file->getPathname(), $file->getContents());
        }
    }

    /**
     * @return string|null The body of the function and of the functions that it calls, null if it was not found.
     */
    public function findCode(string $phpFunction): ?string
    {
        $function = $this->phpFunctions[\strtolower($phpFunction)] ?? null;
        if ($function === null) {
            return null;
        }

        $code = $function['body'];
        $todo = [$function['body']];
        $seen = [];
        for ($depth = 0; $depth < self::MAX_DEPTH; ++$depth) {
            $next = [];
            foreach ($todo as $body) {
                \preg_match_all('/\b(\w+)\s*\(/', $body, $calls);
                foreach (\array_unique($calls[1]) as $name) {
                    $bodies = isset($seen[$name]) ? [] : ($this->functions[$name] ?? []);
                    $seen[$name] = true;
                    $called = $bodies[$function['file']] ?? (\count($bodies) === 1 ? \reset($bodies) : null);
                    if ($called !== null) {
                        $next[] = $called;
                        $code .= $called;
                    }
                }
            }
            $todo = $next;
        }

        return $code;
    }

    /**
     * It is enough to know that the body of a function starts and ends in the first column.
     */
    private function readFile(string $file, string $content): void
    {
        \preg_match_all('/^#\s*define\s+(\w+)\([^)]*\)((?:.*\\\\\r?\n)*.*)$/m', $content, $macros, \PREG_SET_ORDER);
        foreach ($macros as $macro) {
            $this->functions[$macro[1]][$file] = $macro[2];
        }

        $header = '';
        $body = null;
        foreach (\explode("\n", $content) as $line) {
            if ($body !== null) {
                if (($line[0] ?? '') === '}') {
                    $this->addFunction($file, $header, $body);
                    $header = '';
                    $body = null;
                } else {
                    $body .= $line . "\n";
                }
            } elseif (\str_starts_with($line, '{') || (\str_ends_with(\rtrim($line), '{') && \str_contains($line, '(') && !\str_starts_with($line, ' '))) {
                $header .= $line;
                $body = '';
            } elseif ($line === '' || $line[0] === '#' || $line[0] === '}' || \str_starts_with($line, '/*') || \str_ends_with($line, ';')) {
                $header = '';
            } else {
                $header .= $line . ' ';
            }
        }
    }

    private function addFunction(string $file, string $header, string $body): void
    {
        if (\preg_match(self::PHP_FUNCTION, $header, $match) === 1) {
            $parts = \array_map('trim', \explode(',', \strtolower($match[1])));
            if (\str_starts_with($match[0], 'IC_METHOD')) {
                \array_unshift($parts, 'intlchar');
            }

            // "PHP_METHOD(Pdo_Sqlite, openBlob)" can be "Pdo\Sqlite::openBlob()"
            $names = \count($parts) === 1 ? $parts : [$parts[0] . '::' . $parts[1], \str_replace('_', '\\', $parts[0]) . '::' . $parts[1]];
            foreach ($names as $name) {
                $this->phpFunctions[$name] ??= ['file' => $file, 'body' => $body];
            }
        } elseif (\preg_match('/(\w+)\s*\(/', $header, $match) === 1) {
            $this->functions[$match[1]][$file] = $body;
        }
    }
}
