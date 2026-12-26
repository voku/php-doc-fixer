<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Rule;

use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Synopsis;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * Finds exceptions in the section "Errors/Exceptions" that the C code of the function does not mention.
 *
 * The code can also throw an exception in a way that this rule does not see, so it never changes a page.
 */
final class ExceptionRule implements Rule
{
    public const TOPIC = 'exceptions';

    /**
     * What to look for if it is not the name of the class entry. Every function can throw the errors for wrong arguments.
     */
    private const PATTERNS = [
        'typeerror'            => '//',
        'argumentcounterror'   => '//',
        'valueerror'           => '/value_error|must_not_be_empty|MUST_BE|OUT_OF_BOUND|INVALID_FIELD|_PATH|Z_PARAM_P|encoding\(|zend_argument_error/',
        'error'                => '/zend_throw_error|zend_ce_error|_error\(/',
        'exception'            => '/throw_exception|zend_ce_exception/',
        'divisionbyzeroerror'  => '/division_by_zero/',
        'arithmeticerror'      => '/arithmetic/',
        'jsonexception'        => '/json_exception|JSON_THROW/',
    ];

    public static function topics(): array
    {
        return [self::TOPIC => 'exceptions that the function does not seem to throw'];
    }

    public function check(Page $page, PhpSources $sources): array
    {
        $section = $page->findSection('errors');
        $synopsis = Synopsis::findAll($page)[0] ?? null;
        if ($section === null || $synopsis === null) {
            return [];
        }

        $code = null;
        $findings = [];
        foreach ($section->descendantsNamed('exceptionname', 'classname') as $element) {
            $name = \ltrim($page->text($element), '\\');
            if (isset($findings[$name]) || \preg_match('/(?:Exception|Error)$/', $name) !== 1) {
                continue;
            }

            $code ??= $sources->newest()->findCode($synopsis->name);
            if ($code === null || \preg_match($this->findPattern($name), $code) === 1) {
                continue;
            }

            $findings[$name] = new Finding(
                self::TOPIC,
                $page->file,
                $page->line($element->start),
                $synopsis->name . '()',
                'there is no sign of ' . $name . ' in the source of PHP ' . $sources->newest()->label
            );
        }

        return \array_values($findings);
    }

    private function findPattern(string $exception): string
    {
        if (isset(self::PATTERNS[\strtolower($exception)])) {
            return self::PATTERNS[\strtolower($exception)];
        }

        // "DateObjectError" is "date_ce_date_object_error", "PharException" is "phar_ce_PharException"
        $parts = \explode('\\', $exception);
        $stem = (string) \preg_replace('/(?:Exception|Error)$/', '', \end($parts));

        return '/' . \preg_replace('/(?<=[a-z])(?=[A-Z])/', '_?', $stem) . '/i';
    }
}
