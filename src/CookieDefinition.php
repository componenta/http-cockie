<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie;

use Componenta\Http\Cookie\Internal\Grammar;
use InvalidArgumentException;
use SensitiveParameter;

/** Reusable server-side cookie name, scope and attributes, without a value. */
final readonly class CookieDefinition
{
    public ?string $domain;

    public function __construct(
        public string $name,
        public ?string $path = '/',
        ?string $domain = null,
        public bool $secure = true,
        public bool $httpOnly = true,
        public ?SameSite $sameSite = SameSite::Lax,
        public bool $partitioned = false,
    ) {
        Grammar::name($name);
        Grammar::path($path);
        $this->domain = Grammar::domain($domain);

        $lower = strtolower($name);
        $host = str_starts_with($lower, '__host-');
        $http = str_starts_with($lower, '__http-') || str_starts_with($lower, '__host-http-');
        if (($host || $http || str_starts_with($lower, '__secure-') || $partitioned || $sameSite === SameSite::None)
            && !$secure) {
            throw new InvalidArgumentException('Cookie attributes or name prefix require Secure.');
        }
        if ($host && ($path !== '/' || $this->domain !== null)) {
            throw new InvalidArgumentException('__Host- cookies require Path=/ and no Domain.');
        }
        if ($http && !$httpOnly) {
            throw new InvalidArgumentException('HTTP-only cookie name prefix requires HttpOnly.');
        }
    }

    /** Encode a logical value with rawurlencode(). Null expiry fields mean a session cookie. */
    public function create(
        #[SensitiveParameter] string $value,
        ?int $expiresAt = null,
        ?int $maxAge = null,
    ): Cookie {
        return new Cookie($this, rawurlencode($value), $expiresAt, $maxAge);
    }

    /** Use an already encoded RFC cookie value without transforming it. */
    public function createRaw(
        #[SensitiveParameter] string $value,
        ?int $expiresAt = null,
        ?int $maxAge = null,
    ): Cookie {
        return new Cookie($this, $value, $expiresAt, $maxAge);
    }

    /** Create a persistent cookie, using an explicit Unix timestamp supplied by the caller. */
    public function createForLifetime(#[SensitiveParameter] string $value, int $lifetime, int $now): Cookie
    {
        if ($lifetime < 1 || $now < Cookie::MIN_EXPIRY || $now > Cookie::MAX_EXPIRY
            || $lifetime > Cookie::MAX_EXPIRY - $now) {
            throw new InvalidArgumentException('Cookie lifetime is outside the supported date range.');
        }

        return $this->create($value, $now + $lifetime, $lifetime);
    }

    /** Expire a cookie with the same scope and security attributes. */
    public function expire(): Cookie
    {
        return $this->create('', 0, 0);
    }
}
