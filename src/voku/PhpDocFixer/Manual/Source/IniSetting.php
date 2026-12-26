<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Source;

final class IniSetting
{
    /**
     * @param string $changeable One of "INI_ALL", "INI_PERDIR", "INI_SYSTEM" and "INI_USER".
     * @param bool   $dependsOnStage The handler can refuse a change although the flags allow it.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $changeable,
        public readonly bool $dependsOnStage
    ) {
    }
}
