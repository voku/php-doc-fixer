<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Source;

/**
 * The attribute "#[\Deprecated(since: '8.6', message: 'use foo() instead')]".
 */
final class Deprecation
{
    /**
     * @param string $since E.g. "8.6".
     */
    public function __construct(
        public readonly string $since,
        public readonly ?string $message
    ) {
    }
}
