<?php

use JetBrains\PhpStorm\Internal\LanguageLevelTypeAware;

/**
 * @param resource $handle
 * @param string   $only_default
 *
 * @return resource|false
 */
#[LanguageLevelTypeAware(['8.10' => 'Vendor\Newest|false', '8.9' => 'Vendor\Older|false'], default: 'resource|false')]
function language_level_types(
    #[LanguageLevelTypeAware(['8.1' => '\Vendor\Handle'], default: 'resource')] $handle,
    #[LanguageLevelTypeAware([], default: '')] $only_default,
    #[LanguageLevelTypeAware(['8.0' => 'int'], default: '')] string $native
) {
}
