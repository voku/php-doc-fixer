<?php

declare(strict_types=1);

namespace voku\tests;

/**
 * @internal
 */
final class CheckerTest extends \PHPUnit\Framework\TestCase
{
    public static function testPhpStubsReader(): void
    {
        $PhpStubsPath = __DIR__ . '/../vendor/jetbrains/phpstorm-stubs/mbstring/';
        $phpTypesFromPhpStubs = new \voku\PhpDocFixer\PhpStubs\PhpStubsReader($PhpStubsPath);
        $PhpStubsInfo = $phpTypesFromPhpStubs->parse();

        $expected = [
            'return' => 'false|int',
            'params' => [
                'haystack' => 'string',
                'needle'   => 'string',
                'offset'   => 'int',
                'encoding' => 'null|string',
            ],
        ];

        static::assertSame($expected, $PhpStubsInfo['mb_strpos']);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideStubsWithDeprecatedConstants(): iterable
    {
        // only deprecated if the imap extension is loaded
        yield 'imap' => [__DIR__ . '/../vendor/jetbrains/phpstorm-stubs/imap/', 'imap_setflag_full', 'options'];

        yield 'core' => [__DIR__ . '/fixtures/stubs/deprecated-constant/', 'deprecated_constant', 'option'];
    }

    /**
     * @dataProvider provideStubsWithDeprecatedConstants
     */
    public static function testPhpStubsReaderHandlesDeprecatedConstantsInCurrentStubs(string $PhpStubsPath, string $functionName, string $paramName): void
    {
        $phpTypesFromPhpStubs = new \voku\PhpDocFixer\PhpStubs\PhpStubsReader($PhpStubsPath);

        $deprecations = [];
        \set_error_handler(
            static function (int $severity, string $message) use (&$deprecations): bool {
                if (($severity & (\E_DEPRECATED | \E_USER_DEPRECATED)) !== 0) {
                    $deprecations[] = $message;

                    return true;
                }

                return false;
            }
        );

        try {
            $PhpStubsInfo = $phpTypesFromPhpStubs->parse();
        } finally {
            \restore_error_handler();
        }

        static::assertSame([], $deprecations);
        static::assertSame('int', $PhpStubsInfo[$functionName]['params'][$paramName]);
    }

    public static function testPhpStubsReaderNormalizesRefinedPhpDocTypes(): void
    {
        $PhpStubsPath = __DIR__ . '/fixtures/stubs/refined-phpdoc-types/';
        $phpTypesFromPhpStubs = new \voku\PhpDocFixer\PhpStubs\PhpStubsReader($PhpStubsPath);
        $PhpStubsInfo = $phpTypesFromPhpStubs->parse();

        $expected = [
            'return' => 'false|int',
            'params' => [
                'value'    => 'string',
                'callback' => 'callable',
                'key'      => 'int|string',
            ],
        ];

        static::assertSame($expected, $PhpStubsInfo['refined_phpdoc_types']);
    }

    public static function testPhpStubsReaderPrefersTheStubOverTheRunningPhpVersion(): void
    {
        $PhpStubsPath = __DIR__ . '/fixtures/stubs/runtime-symbols/';
        $PhpStubsInfo = (new \voku\PhpDocFixer\PhpStubs\PhpStubsReader($PhpStubsPath))->parse();

        static::assertSame(
            [
                'return' => 'true',
                'params' => [
                    'not_the_runtime_name' => 'array',
                    'second'               => 'float|null',
                ],
            ],
            $PhpStubsInfo['strlen']
        );
        static::assertSame(['return' => 'string'], $PhpStubsInfo['ArrayObject::count']);
        static::assertSame(
            ['return' => '', 'params' => ['not_the_runtime_name' => 'string']],
            $PhpStubsInfo['ArrayObject::__construct']
        );
        static::assertSame(['return' => ''], $PhpStubsInfo['ArrayObject::getFlags']);
    }

    public static function testPhpStubsReaderResolvesInheritedMethodsFromTheStubs(): void
    {
        $PhpStubsPath = __DIR__ . '/fixtures/stubs/runtime-symbols/';
        $PhpStubsInfo = (new \voku\PhpDocFixer\PhpStubs\PhpStubsReader($PhpStubsPath))->parse();

        static::assertSame(
            ['return' => 'null|string', 'params' => ['value' => 'int']],
            $PhpStubsInfo['ArrayObject::inherited']
        );
        static::assertSame(
            ['return' => 'null|string', 'params' => ['value' => 'int']],
            $PhpStubsInfo['RuntimeSymbolsChild::fromInterface']
        );
    }

    public static function testPhpStubsReaderResolvesOverriddenMethodsCaseInsensitive(): void
    {
        $PhpStubsPath = __DIR__ . '/fixtures/stubs/runtime-symbols/';
        $PhpStubsInfo = (new \voku\PhpDocFixer\PhpStubs\PhpStubsReader($PhpStubsPath))->parse();

        static::assertSame(['return' => 'stdClass'], $PhpStubsInfo['RuntimeSymbolsOverrideChild::MIXEDCase']);
        static::assertArrayNotHasKey('RuntimeSymbolsOverrideChild::mixedCase', $PhpStubsInfo);
    }

    public static function testPhpStubsReaderUsesTheNewestLanguageLevelType(): void
    {
        $PhpStubsPath = __DIR__ . '/fixtures/stubs/language-level-types/';
        $PhpStubsInfo = (new \voku\PhpDocFixer\PhpStubs\PhpStubsReader($PhpStubsPath))->parse();

        static::assertSame(
            [
                'return' => 'Vendor\Newest|false',
                'params' => [
                    'handle'       => 'Vendor\Handle',
                    'only_default' => 'string',
                    'native'       => 'string',
                ],
            ],
            $PhpStubsInfo['language_level_types']
        );
    }

    public static function testPhpDocXmlReader(): void
    {
        $xmlPath = __DIR__ . '/fixtures/bcpow.xml';
        $phpDocXmlReader = new \voku\PhpDocFixer\XmlDocs\XmlReader($xmlPath);
        $phpDocXmlReaderInfo = self::removeLocalPathForTheTest($phpDocXmlReader->parse());

        $expected = [
            'bcpow' => [
                'absoluteFilePath' => 'php-doc-fixer/tests/fixtures/bcpow.xml',
                'return'           => 'string',
                'params'           => [
                    'num'      => 'string',
                    'exponent' => 'string',
                    'scale'    => 'int|null',
                ],
            ],
        ];

        static::assertSame($expected, $phpDocXmlReaderInfo);
    }

    public static function testPhpDocXmlReaderParsesAllSupportedSynopsesInOneFile(): void
    {
        $xmlPath = __DIR__ . '/fixtures/multi-synopsis.xml';
        $phpDocXmlReader = new \voku\PhpDocFixer\XmlDocs\XmlReader($xmlPath);
        $phpDocXmlReaderInfo = self::removeLocalPathForTheTest($phpDocXmlReader->parse());

        $expected = [
            'first_function' => [
                'absoluteFilePath' => 'php-doc-fixer/tests/fixtures/multi-synopsis.xml',
                'return'           => 'string',
                'params'           => [
                    'input' => 'string',
                ],
            ],
            'SecondClass::secondMethod' => [
                'absoluteFilePath' => 'php-doc-fixer/tests/fixtures/multi-synopsis.xml',
                'return'           => 'int',
                'params'           => [
                    'count' => 'int',
                ],
            ],
        ];

        static::assertSame($expected, $phpDocXmlReaderInfo);
    }

    /**
     * @param array $result
     *
     * @return array
     */
    public static function removeLocalPathForTheTest(array $result): array
    {
        // hack for CI
        $pathReplace = \realpath(\getcwd() . '/../') . '/';
        if (!\is_array($result)) {
            return $result;
        }

        $helper = [];
        foreach ($result as $key => $value) {
            if (\is_string($key)) {
                $key = (string) \str_replace($pathReplace, '', $key);
            }

            if (\is_array($value)) {
                $helper[$key] = self::removeLocalPathForTheTest($value);
            } else {
                if (\is_string($value)) {
                    $helper[$key] = \str_replace($pathReplace, '', $value);
                } else {
                    $helper[$key] = $value;
                }
            }
        }

        return $helper;
    }
}
