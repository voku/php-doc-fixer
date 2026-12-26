<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual;

use voku\PhpDocFixer\Manual\Xml\Edit;

/**
 * Something that is wrong in the manual.
 */
final class Finding
{
    /**
     * @param string           $topic   The name of the rule or of the patch, one topic is one pull request.
     * @param string           $subject E.g. the name of the function.
     * @param array<int, Edit> $edits   Empty if a person has to look at it.
     * @param bool             $isPatch True if the change was written by a person, false if it follows from php-src.
     */
    public function __construct(
        public readonly string $topic,
        public readonly string $file,
        public readonly int $line,
        public readonly string $subject,
        public readonly string $message,
        public readonly array $edits = [],
        public readonly bool $isPatch = false
    ) {
    }

    public function isFixable(): bool
    {
        return $this->edits !== [];
    }
}
