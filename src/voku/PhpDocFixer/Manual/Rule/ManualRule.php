<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Rule;

use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\Source\PhpSources;

/**
 * A rule that needs all pages for its result, so it is only used if the whole manual is checked.
 */
interface ManualRule extends Rule
{
    /**
     * Is called once, after "check()" was called for every page.
     *
     * @return array<int, Finding> A person has to look at them, they can not have edits.
     */
    public function finish(PhpSources $sources): array;
}
