<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Rule;

use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Xml\Page;

interface Rule
{
    /**
     * @return array<string, string> The topics of the findings with a description.
     */
    public static function topics(): array;

    /**
     * @return array<int, Finding>
     */
    public function check(Page $page, PhpSources $sources): array;
}
