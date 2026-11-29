<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie\Internal;

use InvalidArgumentException;
use SensitiveParameter;

/** @internal */
final class Grammar
{
    public const int MAX_NAME_VALUE_BYTES = 4096;
    public const int MAX_ATTRIBUTE_VALUE_BYTES = 1024;

    /** @return array{string, string} */
    public static function splitPair(#[SensitiveParameter] string $pair): array
    {
        $pair = trim($pair, " \t");
        $separator = strpos($pair, '=');
        if ($separator === false) {
            throw new InvalidArgumentException('Invalid cookie pair.');
        }

        // RFC 6265bis section 4.1.1 permits BWS around "=". Interpret it
        // only as SP/HTAB, never as whitespace inside a name or value.
        return [rtrim(substr($pair, 0, $separator), " \t"), ltrim(substr($pair, $separator + 1), " \t")];
    }

    public static function name(string $name): void
    {
        if (preg_match("/\\A[!#$%&'*+.^_\\x60|~0-9A-Za-z-]+\\z/D", $name) !== 1) {
            throw new InvalidArgumentException('Invalid cookie name.');
        }
    }

    public static function outgoingValueSize(string $name, #[SensitiveParameter] string $value): void
    {
        if (strlen($value) > self::MAX_NAME_VALUE_BYTES - strlen($name)) {
            throw new InvalidArgumentException('Cookie name and wire value exceed the supported browser size limit.');
        }
    }

    public static function wireValue(#[SensitiveParameter] string $value): void
    {
        // Quoted values are retained exactly as transmitted. A quote is
        // permitted only as the surrounding pair, not inside the value.
        if (preg_match('/\A(?:[\x21\x23-\x2B\x2D-\x3A\x3C-\x5B\x5D-\x7E]*|"[\x21\x23-\x2B\x2D-\x3A\x3C-\x5B\x5D-\x7E]*")\z/D', $value) !== 1) {
            throw new InvalidArgumentException('Invalid wire cookie value.');
        }
    }

    public static function path(?string $path): void
    {
        if ($path === null) {
            return;
        }

        if ($path === '' || $path[0] !== '/' || strlen($path) > self::MAX_ATTRIBUTE_VALUE_BYTES
            || str_ends_with($path, ' ')
            || preg_match('/[\x00-\x1F\x7F-\xFF;]/', $path) !== 0
            || self::possiblyCombined($path)) {
            throw new InvalidArgumentException('Invalid cookie path.');
        }
    }

    public static function domain(?string $domain): ?string
    {
        if ($domain === null) {
            return null;
        }

        // The leading dot is ignored by user agents. Only one is accepted.
        $domain = strtolower(str_starts_with($domain, '.') ? substr($domain, 1) : $domain);
        if ($domain === '' || strlen($domain) > 253) {
            throw new InvalidArgumentException('Invalid cookie domain.');
        }

        foreach (explode('.', $domain) as $label) {
            if (preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/D', $label) !== 1) {
                throw new InvalidArgumentException('Invalid cookie domain.');
            }
        }

        return $domain;
    }

    /**
     * A comma followed by another apparent cookie-pair cannot be reliably
     * distinguished from a folded Set-Cookie field. Expires dates do not
     * match this pattern.
     */
    public static function possiblyCombined(#[SensitiveParameter] string $value): bool
    {
        return preg_match("/,[ \t]*[!#$%&'*+.^_\\x60|~0-9A-Za-z-]+[ \t]*=/", $value) !== 0;
    }

    /** Validate collection members without implicitly casting objects or scalars. */
    public static function fieldString(#[SensitiveParameter] mixed $header): string
    {
        if (!is_string($header)) {
            throw new InvalidArgumentException('Cookie header field must be a string.');
        }

        return $header;
    }

    public static function headerValue(#[SensitiveParameter] string $header): void
    {
        if (preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $header) !== 0) {
            throw new InvalidArgumentException('Invalid cookie header value.');
        }
    }

    private function __construct() {}
}
