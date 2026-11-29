<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie;

use Componenta\Http\Cookie\Internal\Grammar;
use InvalidArgumentException;
use SensitiveParameter;

/** Strict request Cookie field parsing, without implicit decoding or key folding. */
final class CookieHeader
{
    /** @return list<CookiePair> */
    public static function parse(#[SensitiveParameter] string $header): array
    {
        Grammar::headerValue($header);
        if (trim($header, " \t") === '') {
            return [];
        }

        $pairs = [];
        foreach (explode(';', $header) as $part) {
            $pairs[] = CookiePair::parse(trim($part, " \t"));
        }
        return $pairs;
    }

    /** @param iterable<CookiePair> $pairs */
    public static function serialize(#[SensitiveParameter] iterable $pairs): string
    {
        $parts = [];
        foreach ($pairs as $pair) {
            $parts[] = $pair->toHeader();
        }
        return implode('; ', $parts);
    }

    /** Reject duplicate names rather than silently choosing an authentication credential. */
    public static function unique(#[SensitiveParameter] string $header, string $name): ?CookiePair
    {
        return self::uniqueFromHeaders([$header], $name);
    }

    /**
     * Search individual Cookie fields, as received over HTTP/2 and HTTP/3.
     * Duplicate matching names across fields are just as ambiguous as
     * duplicates in a single field. Malformed fields are rejected.
     *
     * @param iterable<string> $headers
     */
    public static function uniqueFromHeaders(
        #[SensitiveParameter] iterable $headers,
        string $name,
    ): ?CookiePair {
        Grammar::name($name);
        $found = null;
        foreach ($headers as $header) {
            foreach (self::parse($header) as $pair) {
                if ($pair->name !== $name) {
                    continue;
                }
                if ($found !== null) {
                    throw new InvalidArgumentException('Duplicate cookie name.');
                }
                $found = $pair;
            }
        }
        return $found;
    }

    private function __construct() {}
}
