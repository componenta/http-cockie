<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie;

use Componenta\Http\Cookie\Internal\Grammar;
use InvalidArgumentException;
use SensitiveParameter;

use function implode;
use function trim;

/** Strict request Cookie field parsing, without implicit decoding or key folding. */
final class CookieHeader
{
    /** @return list<CookiePair> */
    public static function parse(#[SensitiveParameter] string $header, ?CookieHeaderLimits $limits = null): array
    {
        return self::parseFromHeaders([$header], $limits);
    }

    /**
     * Preserve wire order, including repeated names across physical fields.
     *
     * @param iterable<string> $headers
     * @return list<CookiePair>
     */
    public static function parseFromHeaders(
        #[SensitiveParameter] iterable $headers,
        ?CookieHeaderLimits $limits = null,
    ): array {
        $pairs = [];
        foreach (self::parts($headers, $limits) as $part) {
            $pairs[] = CookiePair::parse($part);
        }
        return $pairs;
    }

    /**
     * Serialize a single Cookie field. When limits are supplied, check the
     * exact canonical byte and pair counts before allocating each wire pair.
     *
     * @param iterable<CookiePair> $pairs
     */
    public static function serialize(
        #[SensitiveParameter] iterable $pairs,
        ?CookieHeaderLimits $limits = null,
    ): string {
        $parts = [];
        $remaining = $limits->maxBytes ?? PHP_INT_MAX;
        foreach ($pairs as $pair) {
            $pair = self::requirePair($pair);
            if ($limits !== null) {
                // '=' plus the inter-pair '; ' delimiter, if needed.
                $overhead = $parts === [] ? 1 : 3;
                $nameBytes = strlen($pair->name);
                if (count($parts) >= $limits->maxPairs || $nameBytes > $remaining - $overhead) {
                    throw new InvalidArgumentException('Resulting Cookie field exceeds configured limits.');
                }
                $remaining -= $overhead + $nameBytes;
                $valueBytes = strlen($pair->value);
                if ($valueBytes > $remaining) {
                    throw new InvalidArgumentException('Resulting Cookie field exceeds configured limits.');
                }
                $remaining -= $valueBytes;
            }
            $parts[] = $pair->toHeader();
        }
        return implode('; ', $parts);
    }

    /**
     * Replace all occurrences of this name in an ordered request pair list.
     * Unrelated duplicates are retained.
     *
     * @param iterable<CookiePair> $pairs
     * @return list<CookiePair>
     */
    public static function replace(#[SensitiveParameter] iterable $pairs, #[SensitiveParameter] CookiePair $pair): array
    {
        return [...self::remove($pairs, $pair->name), $pair];
    }

    /**
     * @param iterable<CookiePair> $pairs
     * @return list<CookiePair>
     */
    public static function remove(#[SensitiveParameter] iterable $pairs, string $name): array
    {
        Grammar::name($name);
        $result = [];
        foreach ($pairs as $pair) {
            $pair = self::requirePair($pair);
            if ($pair->name !== $name) {
                $result[] = $pair;
            }
        }
        return $result;
    }

    /** Reject duplicate names rather than silently choosing an authentication credential. */
    public static function unique(
        #[SensitiveParameter] string $header,
        string $name,
        ?CookieHeaderLimits $limits = null,
    ): ?CookiePair {
        return self::uniqueFromHeaders([$header], $name, $limits);
    }

    /**
     * Search individual Cookie fields, validating all pairs even when a match
     * has already been found. Never resolve duplicates by position.
     *
     * @param iterable<string> $headers
     */
    public static function uniqueFromHeaders(
        #[SensitiveParameter] iterable $headers,
        string $name,
        ?CookieHeaderLimits $limits = null,
    ): ?CookiePair {
        Grammar::name($name);
        $found = null;
        $duplicate = false;
        foreach (self::parts($headers, $limits) as $part) {
            [$pairName, $value] = Grammar::splitPair($part);
            Grammar::name($pairName);
            Grammar::wireValue($value);
            if ($pairName !== $name) {
                continue;
            }
            if ($found !== null) {
                $duplicate = true;
                continue;
            }
            $found = $value;
        }
        if ($duplicate) {
            throw new InvalidArgumentException('Duplicate cookie name.');
        }
        return $found === null ? null : new CookiePair($name, $found);
    }

    /**
     * Read one logical value from authoritative wire fields, or from already
     * parsed parameters when the transport provides no original fields.
     *
     * @param array<array-key, string> $headers
     * @param array<array-key, mixed> $parameters
     */
    public static function readValue(
        #[SensitiveParameter] array $headers,
        #[SensitiveParameter] array $parameters,
        string $name,
        ?CookieHeaderLimits $limits = null,
    ): ?string {
        if ($headers !== []) {
            return self::uniqueFromHeaders($headers, $name, $limits)?->decodedValue();
        }

        Grammar::name($name);
        if (!array_key_exists($name, $parameters)) {
            return null;
        }
        $value = $parameters[$name];
        if (!is_string($value)) {
            throw new InvalidArgumentException('Invalid parsed cookie value.');
        }
        return $value;
    }

    /**
     * @param iterable<string> $headers
     * @return \Generator<int, string>
     */
    private static function parts(
        #[SensitiveParameter] iterable $headers,
        ?CookieHeaderLimits $limits,
    ): \Generator {
        $bytes = $fields = $pairs = 0;
        foreach ($headers as $header) {
            $header = Grammar::fieldString($header);
            if ($limits !== null) {
                $size = strlen($header);
                if (++$fields > $limits->maxFields || $size > $limits->maxBytes - $bytes) {
                    throw new InvalidArgumentException('Cookie header size or field limit exceeded.');
                }
                $bytes += $size;
            }

            Grammar::headerValue($header);
            if (trim($header, " \t") === '') {
                continue;
            }
            if ($limits !== null) {
                // A nonempty field has one more pair than semicolons.
                // Bound the split array before creating any of its elements.
                $separators = substr_count($header, ';');
                if ($separators >= $limits->maxPairs - $pairs) {
                    throw new InvalidArgumentException('Cookie pair limit exceeded.');
                }
                $pairs += $separators + 1;
            }
            foreach (explode(';', $header) as $part) {
                yield $part;
            }
        }
    }

    private static function requirePair(#[SensitiveParameter] mixed $pair): CookiePair
    {
        if (!$pair instanceof CookiePair) {
            throw new InvalidArgumentException('Expected a CookiePair.');
        }

        return $pair;
    }

    private function __construct() {}
}
