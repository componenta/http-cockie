<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie;

use Componenta\Http\Cookie\Internal\Grammar;
use InvalidArgumentException;
use SensitiveParameter;

use function str_starts_with;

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
        if (strlen($name) > Grammar::MAX_NAME_VALUE_BYTES) {
            throw new InvalidArgumentException('Cookie name exceeds the supported browser size limit.');
        }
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

    /**
     * Construct a definition from explicit configuration. Unknown keys and
     * mistyped values are rejected instead of being implicitly coerced.
     *
     * @param array<array-key, mixed> $params
     */
    public static function fromArray(array $params): self
    {
        $defaults = [
            'path' => '/',
            'domain' => null,
            'secure' => true,
            'httpOnly' => true,
            'sameSite' => SameSite::Lax,
            'partitioned' => false,
        ];
        if (array_diff_key($params, $defaults + ['name' => null]) !== []) {
            throw new InvalidArgumentException('Unknown cookie configuration key.');
        }

        $values = $params + $defaults;
        $name = $values['name'] ?? null;
        $path = $values['path'];
        $domain = $values['domain'];
        $secure = $values['secure'];
        $httpOnly = $values['httpOnly'];
        $sameSite = $values['sameSite'];
        $partitioned = $values['partitioned'];

        if (!is_string($name)
            || ($path !== null && !is_string($path))
            || ($domain !== null && !is_string($domain))
            || !is_bool($secure)
            || !is_bool($httpOnly)
            || !is_bool($partitioned)
            || ($sameSite !== null && !is_string($sameSite) && !$sameSite instanceof SameSite)) {
            throw new InvalidArgumentException('Invalid cookie configuration type.');
        }

        return new self($name, $path, $domain, $secure, $httpOnly,
            is_string($sameSite) ? SameSite::fromString($sameSite) : $sameSite, $partitioned);
    }

    /** @return array{name: string, path: ?string, domain: ?string, secure: bool, httpOnly: bool, sameSite: ?string, partitioned: bool} */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'path' => $this->path,
            'domain' => $this->domain,
            'secure' => $this->secure,
            'httpOnly' => $this->httpOnly,
            'sameSite' => $this->sameSite?->value,
            'partitioned' => $this->partitioned,
        ];
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(#[SensitiveParameter] array $data): void
    {
        if (count($data) !== 7 || !is_string($data['name'] ?? null)
            || !array_key_exists('path', $data) || !array_key_exists('domain', $data)
            || !array_key_exists('sameSite', $data)
            || !is_bool($data['secure'] ?? null) || !is_bool($data['httpOnly'] ?? null)
            || !is_bool($data['partitioned'] ?? null)) {
            throw new InvalidArgumentException('Invalid serialized cookie definition.');
        }

        $path = $data['path'];
        $domain = $data['domain'];
        $sameSite = $data['sameSite'];
        if (($path !== null && !is_string($path))
            || ($domain !== null && !is_string($domain))
            || ($sameSite !== null && !$sameSite instanceof SameSite)) {
            throw new InvalidArgumentException('Invalid serialized cookie definition.');
        }

        $this->__construct($data['name'], $path, $domain, $data['secure'], $data['httpOnly'], $sameSite, $data['partitioned']);
    }

    /** Encode a logical value with rawurlencode(). Null expiry fields mean a session cookie. */
    public function create(
        #[SensitiveParameter] string $value,
        ?int $expiresAt = null,
        ?int $maxAge = null,
    ): Cookie {
        // Encoding cannot shorten the input. Reject oversized logical data
        // before allocating its potentially much larger wire representation.
        Grammar::outgoingValueSize($this->name, $value);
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
