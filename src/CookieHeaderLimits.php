<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie;

use InvalidArgumentException;
use SensitiveParameter;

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

    /** @param array<array-key, mixed> $data */
    public function __unserialize(#[SensitiveParameter] array $data): void
    {
        if (count($data) !== 3 || !is_int($data['maxBytes'] ?? null)
            || !is_int($data['maxPairs'] ?? null) || !is_int($data['maxFields'] ?? null)) {
            throw new InvalidArgumentException('Invalid serialized cookie header limits.');
        }
        $this->__construct($data['maxBytes'], $data['maxPairs'], $data['maxFields']);
    }
}
