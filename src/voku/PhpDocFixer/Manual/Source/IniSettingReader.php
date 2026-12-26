<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Source;

use Symfony\Component\Finder\Finder;

/**
 * Reads the "PHP_INI_ENTRY()" macros and their relatives from the C files.
 */
final class IniSettingReader
{
    private const ENTRY = '/(?:STD_)?(?:PHP|ZEND)_INI_(?:ENTRY|BOOLEAN)\w*\s*\(\s*"(?<name>[^"]+)"\s*,'
        . '\s*(?:"(?:[^"\\\\]|\\\\.)*"|\w+(?:\([^)]*\))?|\s)+,'
        . '\s*(?<flags>(?:PHP|ZEND)_INI_\w+(?:\s*\|\s*(?:PHP|ZEND)_INI_\w+)*)\s*,\s*(?<handler>\w+)/';

    public function __construct(private readonly string $path)
    {
    }

    /**
     * @return array<string, IniSetting|false> False if it is registered more than once with different flags.
     */
    public function read(): array
    {
        $entries = [];
        $handlersWithStage = [];
        $files = (new Finder())->files()->in($this->path)->exclude('tests')->name(['*.c', '*.cpp', '*.h'])->contains('_INI_');
        foreach ($files as $file) {
            $content = $file->getContents();
            \preg_match_all(self::ENTRY, $content, $matches, \PREG_SET_ORDER);
            foreach ($matches as $match) {
                $entries[$match['name']][$this->findChangeable($match['flags'])][] = $match['handler'];
            }

            \preg_match_all('/^[\w ]*\b(?:PHP|ZEND)_INI_MH\((?<name>\w+)\)[^{;]*\{(?<body>.*?)^}/ms', $content, $matches, \PREG_SET_ORDER);
            foreach ($matches as $match) {
                if (\preg_match('/\bstage\b/', $match['body']) === 1) {
                    $handlersWithStage[$match['name']] = true;
                }
            }
        }

        $settings = [];
        foreach ($entries as $name => $handlersByChangeable) {
            if (\count($handlersByChangeable) !== 1) {
                $settings[$name] = false;

                continue;
            }

            $changeable = (string) \array_key_first($handlersByChangeable);
            $settings[$name] = new IniSetting(
                (string) $name,
                $changeable,
                \array_intersect_key($handlersWithStage, \array_flip($handlersByChangeable[$changeable])) !== []
            );
        }

        return $settings;
    }

    /**
     * The manual writes "INI_PERDIR" for "PHP_INI_PERDIR|PHP_INI_SYSTEM".
     */
    private function findChangeable(string $flags): string
    {
        foreach (['ALL', 'USER', 'PERDIR'] as $flag) {
            if (\preg_match('/_INI_' . $flag . '\b/', $flags) === 1) {
                return 'INI_' . $flag;
            }
        }

        return 'INI_SYSTEM';
    }
}
