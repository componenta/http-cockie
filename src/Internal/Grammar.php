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

    private const string TOKEN_BYTES = '!#$%&\'*+-.^_`|~0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    private const string COOKIE_OCTETS = '!#$%&\'()*+-./0123456789:<=>?@ABCDEFGHIJKLMNOPQRSTUVWXYZ[]^_`abcdefghijklmnopqrstuvwxyz{|}~';
    private const string PATH_OCTETS = ' !"#$%&\'()*+,-./0123456789:<=>?@ABCDEFGHIJKLMNOPQRSTUVWXYZ[\\]^_`abcdefghijklmnopqrstuvwxyz{|}~';
    private const string DOMAIN_LABEL_BYTES = 'abcdefghijklmnopqrstuvwxyz0123456789-';
    private const string INVALID_FIELD_BYTES = "\x00\x01\x02\x03\x04\x05\x06\x07\x08\x0A\x0B\x0C\x0D\x0E\x0F"
        . "\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1A\x1B\x1C\x1D\x1E\x1F\x7F";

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
        if ($name === '' || strspn($name, self::TOKEN_BYTES) !== strlen($name)) {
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
        $length = strlen($value);
        if (str_starts_with($value, '"')) {
            if ($length >= 2 && str_ends_with($value, '"')
                && strspn($value, self::COOKIE_OCTETS, 1, $length - 2) === $length - 2) {
                return;
            }
        } elseif (strspn($value, self::COOKIE_OCTETS) === $length) {
            return;
        }
        throw new InvalidArgumentException('Invalid wire cookie value.');
    }

    public static function path(?string $path): void
    {
        if ($path === null) {
            return;
        }

        if ($path === '' || $path[0] !== '/' || strlen($path) > self::MAX_ATTRIBUTE_VALUE_BYTES
            || str_ends_with($path, ' ')
            || strspn($path, self::PATH_OCTETS) !== strlen($path)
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
        if (strlen($domain) > 253) {
            throw new InvalidArgumentException('Invalid cookie domain.');
        }

        foreach (explode('.', $domain) as $label) {
            $length = strlen($label);
            if ($length === 0 || $length > 63 || $label[0] === '-' || $label[$length - 1] === '-'
                || strspn($label, self::DOMAIN_LABEL_BYTES) !== $length) {
                throw new InvalidArgumentException('Invalid cookie domain.');
            }
        }

        return $domain;
    }

    /**
     * A comma followed by another apparent cookie-pair cannot be reliably
     * distinguished from a folded Set-Cookie field. Expires dates do not
     * match this pattern. Scan the same byte grammar without PCRE limits.
     */
    public static function possiblyCombined(#[SensitiveParameter] string $value): bool
    {
        $length = strlen($value);
        $offset = 0;
        while (($comma = strpos($value, ',', $offset)) !== false) {
            $offset = $comma + 1;
            $start = $offset + strspn($value, " \t", $offset);
            $end = $start + strspn($value, self::TOKEN_BYTES, $start);
            if ($end === $start) {
                continue;
            }
            $end += strspn($value, " \t", $end);
            if ($end < $length && $value[$end] === '=') {
                return true;
            }
        }
        return false;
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
        if (strcspn($header, self::INVALID_FIELD_BYTES) !== strlen($header)) {
            throw new InvalidArgumentException('Invalid cookie header value.');
        }
    }

    private function __construct() {}
}
