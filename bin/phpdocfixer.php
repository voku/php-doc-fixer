<?php

declare(strict_types=1);

namespace voku\PhpDocFixer;

use Symfony\Component\Console\Application;

require_once dirname(__DIR__) . '/vendor/autoload.php';

(static function () {
    error_reporting(E_ALL);
    ini_set('display_errors', 'stderr');
    // the C files of php-src need more than the default of 128 MB
    ini_set('memory_limit', '-1');

    define('__PHPDOCFIXER_RUNNING__', true);

    $app = new Application('PhpDocFixer');

    /** @noinspection UnusedFunctionResultInspection */
    $app->add(new \voku\PhpDocFixer\CliCommand\PhpDocFixerCommand());

    /** @noinspection UnusedFunctionResultInspection */
    $app->add(new \voku\PhpDocFixer\CliCommand\StaticAnalysisFixerCommand());

    /** @noinspection UnusedFunctionResultInspection */
    $app->add(new \voku\PhpDocFixer\CliCommand\ManualCommand());

    /** @noinspection PhpUnhandledExceptionInspection */
    $app->run();
})();
