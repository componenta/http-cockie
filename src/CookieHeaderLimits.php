<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie;

use InvalidArgumentException;

/** Optional aggregate limits for untrusted request Cookie fields. */
final readonly class CookieHeaderLimits
{
    public function __construct(
        public int $maxBytes = 16384,
        public int $maxPairs = 256,
        public int $maxFields = 32,
    ) {
        if ($maxBytes < 1 || $maxPairs < 1 || $maxFields < 1) {
            throw new InvalidArgumentException('Cookie header limits must be positive.');
        }
    }
}
