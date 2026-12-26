<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Rule;

use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\Source\IniSetting;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Xml\Edit;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * Compares the column "Changeable" of the tables with the flags in the C files.
 */
final class IniSettingRule implements Rule
{
    public const TOPIC = 'ini-settings';

    public static function topics(): array
    {
        return [self::TOPIC => 'where a setting of the php.ini can be changed'];
    }

    public function check(Page $page, PhpSources $sources): array
    {
        $findings = [];
        foreach ($page->findAll('row') as $row) {
            $entries = $row->childrenNamed('entry');
            if (\count($entries) < 3) {
                continue;
            }

            $name = $page->text($entries[0]);
            $documented = $page->text($entries[2]);
            if (\preg_match('/^(?:PHP_)?(INI_(?:ALL|PERDIR|SYSTEM|USER))$/', $documented, $match) !== 1) {
                continue;
            }

            $settings = $sources->findIniSettings($name);
            $changeable = \array_unique(\array_map(static fn (IniSetting $setting): string => $setting->changeable, $settings));
            if ($settings === [] || \in_array($match[1], $changeable, true)) {
                continue;
            }

            $dependsOnStage = \array_filter($settings, static fn (IniSetting $setting): bool => $setting->dependsOnStage) !== [];
            $findings[] = new Finding(
                self::TOPIC,
                $page->file,
                $page->line($entries[2]->start),
                $name,
                'the flag in the source is ' . \implode(' or ', $changeable) . ', not ' . $match[1]
                    . ($dependsOnStage ? ', but the handler has its own check' : ''),
                \count($changeable) === 1 && !$dependsOnStage ? [
                    new Edit(
                        $entries[2]->innerStart + (int) \strpos($page->inner($entries[2]), $match[1]),
                        \strlen($match[1]),
                        $changeable[\array_key_first($changeable)]
                    ),
                ] : []
            );
        }

        return $findings;
    }
}
