<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie;

use Componenta\Http\Cookie\Internal\Grammar;
use InvalidArgumentException;
use SensitiveParameter;

/** An immutable outgoing Set-Cookie field value. */
final readonly class Cookie
{
    /** @internal Earliest supported expiry: 1601-01-01 UTC. */
    public const int MIN_EXPIRY = -11644473600;
    /** @internal Latest supported expiry: 9999-12-31 23:59:59 UTC. */
    public const int MAX_EXPIRY = 253402300799;

    public function __construct(
        public CookieDefinition $definition,
        #[SensitiveParameter] public string $value,
        public ?int $expiresAt = null,
        public ?int $maxAge = null,
    ) {
        Grammar::wireValue($value);
        if (strlen($value) > Grammar::MAX_NAME_VALUE_BYTES - strlen($definition->name)) {
            throw new InvalidArgumentException('Cookie name and wire value exceed the supported browser size limit.');
        }
        if ($expiresAt !== null && ($expiresAt < self::MIN_EXPIRY || $expiresAt > self::MAX_EXPIRY)) {
            throw new InvalidArgumentException('Cookie expiry is outside the supported date range.');
        }
        if ($maxAge !== null && $maxAge < 0) {
            throw new InvalidArgumentException('Cookie Max-Age must be non-negative.');
        }
    }

    public function toHeader(): string
    {
        $d = $this->definition;
        $parts = [$d->name . '=' . $this->value];
        if ($d->path !== null) {
            $parts[] = 'Path=' . $d->path;
        }
        if ($d->domain !== null) {
            $parts[] = 'Domain=' . $d->domain;
        }
        if ($d->sameSite !== null) {
            $parts[] = 'SameSite=' . $d->sameSite->value;
        }
        if ($d->secure) {
            $parts[] = 'Secure';
        }
        if ($d->httpOnly) {
            $parts[] = 'HttpOnly';
        }
        if ($d->partitioned) {
            $parts[] = 'Partitioned';
        }
        if ($this->expiresAt !== null) {
            $parts[] = 'Expires=' . gmdate('D, d M Y H:i:s', $this->expiresAt) . ' GMT';
        }
        if ($this->maxAge !== null) {
            $parts[] = 'Max-Age=' . $this->maxAge;
        }

        return implode('; ', $parts);
    }

    /** @return array{definition: CookieDefinition, value: string, expiresAt: int|null, maxAge: int|null} */
    public function __debugInfo(): array
    {
        return ['definition' => $this->definition, 'value' => '[redacted]',
            'expiresAt' => $this->expiresAt, 'maxAge' => $this->maxAge];
    }
}
