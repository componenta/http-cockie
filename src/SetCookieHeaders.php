<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie;

use Componenta\Http\Cookie\Internal\Grammar;
use InvalidArgumentException;
use SensitiveParameter;

use function in_array;
use function strpos;
use function trim;

/** Operations on individual Set-Cookie field values (never comma-joined). */
final class SetCookieHeaders
{
    /**
     * Replace only the same explicit name/domain/path/partitioned scope.
     * Preserve unrelated or ambiguous existing fields byte-for-byte.
     * Reject unsafe control characters instead of returning them for emission.
     *
     * @param array<array-key, string> $headers
     * @return list<string>
     */
    public static function replace(#[SensitiveParameter] array $headers, #[SensitiveParameter] Cookie $cookie): array
    {
        return [...self::remove($headers, $cookie->definition), $cookie->toHeader()];
    }

    /**
     * Find raw fields with precisely the specified explicit scope.
     * No browser scope inference or lossy re-serialization is performed.
     *
     * @param array<array-key, string> $headers
     * @return list<string>
     */
    public static function matching(
        #[SensitiveParameter] array $headers,
        CookieDefinition $definition,
    ): array {
        $target = self::definitionScope($definition);
        $result = [];
        foreach ($headers as $header) {
            $header = Grammar::fieldString($header);
            Grammar::headerValue($header);
            if (self::scope($header) === $target) {
                $result[] = $header;
            }
        }
        return $result;
    }

    /**
     * Return one raw field for the explicit scope, or null if absent.
     * Repeated matching scopes are rejected; ambiguous fields are not matched.
     *
     * @param array<array-key, string> $headers
     */
    public static function unique(
        #[SensitiveParameter] array $headers,
        CookieDefinition $definition,
    ): ?string {
        $fields = self::matching($headers, $definition);
        if (count($fields) > 1) {
            throw new InvalidArgumentException('Duplicate Set-Cookie scope.');
        }

        return $fields[0] ?? null;
    }

    /**
     * Remove pending fields of the explicit scope; this does not expire a
     * cookie in a browser. To expire, replace using definition->expire().
     *
     * @param array<array-key, string> $headers
     * @return list<string>
     */
    public static function remove(
        #[SensitiveParameter] array $headers,
        CookieDefinition $definition,
    ): array {
        $target = self::definitionScope($definition);
        $result = [];
        foreach ($headers as $header) {
            $header = Grammar::fieldString($header);
            Grammar::headerValue($header);
            if (self::scope($header) !== $target) {
                $result[] = $header;
            }
        }
        return $result;
    }

    /**
     * For security-sensitive cookies that must occur only once per name in
     * a response. Reject unclassifiable fields and same-name other scopes
     * instead of silently erasing or emitting ambiguous credentials.
     *
     * @param array<array-key, string> $headers
     * @return list<string>
     */
    public static function replaceExclusive(
        #[SensitiveParameter] array $headers,
        #[SensitiveParameter] Cookie $cookie,
    ): array {
        $target = self::definitionScope($cookie->definition);
        $result = [];
        foreach ($headers as $header) {
            $header = Grammar::fieldString($header);
            Grammar::headerValue($header);
            $scope = self::scope($header);
            if ($scope === null) {
                throw new InvalidArgumentException('Ambiguous Set-Cookie field in exclusive replacement.');
            }
            if ($scope[0] !== $target[0]) {
                $result[] = $header;
                continue;
            }
            if ($scope !== $target) {
                throw new InvalidArgumentException('Conflicting scope for exclusive cookie name.');
            }
        }
        $result[] = $cookie->toHeader();
        return $result;
    }

    /**
     * Check the complete response for classifiable, separate Set-Cookie fields
     * with unique names, regardless of scope (RFC 6265 §4.1.1 recommendation;
     * RFC 6265bis §4.1.1 requirement). This is not a full user-agent parser or
     * a validator of all attribute semantics.
     *
     * @param array<array-key, string> $headers
     */
    public static function assertUniqueNames(#[SensitiveParameter] array $headers): void
    {
        $seen = [];
        foreach ($headers as $header) {
            $header = Grammar::fieldString($header);
            Grammar::headerValue($header);
            $scope = self::scope($header);
            if ($scope === null) {
                throw new InvalidArgumentException('Ambiguous Set-Cookie field.');
            }
            if (isset($seen[$scope[0]])) {
                throw new InvalidArgumentException('Duplicate Set-Cookie name.');
            }

            $seen[$scope[0]] = true;
        }
    }

    /**
     * Reject an already staged name regardless of scope. Unclassifiable
     * fields are rejected because absence cannot be established safely.
     * Unrelated repeated names are permitted.
     *
     * @param array<array-key, string> $headers
     */
    public static function assertNameAbsent(#[SensitiveParameter] array $headers, string $name): void
    {
        Grammar::name($name);
        foreach ($headers as $header) {
            $header = Grammar::fieldString($header);
            Grammar::headerValue($header);
            $scope = self::scope($header);
            if ($scope === null) {
                throw new InvalidArgumentException('Ambiguous Set-Cookie field.');
            }
            if ($scope[0] === $name) {
                throw new InvalidArgumentException('Set-Cookie name is already staged.');
            }
        }
    }

    /** @return array{string, ?string, ?string, bool} */
    private static function definitionScope(CookieDefinition $definition): array
    {
        return [$definition->name, $definition->domain, $definition->path, $definition->partitioned];
    }

    /** @return array{string, ?string, ?string, bool}|null */
    private static function scope(#[SensitiveParameter] string $header): ?array
    {
        try {
            // A combined field may contain an unrelated cookie after a comma.
            // Expires dates also contain a comma; do not split on commas or
            // replace a field that could contain another cookie-pair.
            if (Grammar::possiblyCombined($header)) {
                return null;
            }

            $parts = explode(';', $header);
            $pair = CookiePair::parse($parts[0]);
            $domain = $path = null;
            $partitioned = false;
            $seen = [];

            for ($index = 1, $count = count($parts); $index < $count; ++$index) {
                $part = $parts[$index];
                $equals = strpos($part, '=');
                $attribute = strtolower(trim($equals === false ? $part : substr($part, 0, $equals), " \t"));
                if (!in_array($attribute, ['domain', 'path', 'partitioned'], true)) {
                    continue;
                }
                if (isset($seen[$attribute])) {
                    return null;
                }
                $seen[$attribute] = true;

                if ($attribute === 'partitioned') {
                    if ($equals !== false) {
                        return null;
                    }
                    $partitioned = true;
                    continue;
                }

                if ($equals === false) {
                    return null;
                }
                $value = trim(substr($part, $equals + 1), " \t");
                if ($attribute === 'domain') {
                    $domain = Grammar::domain($value);
                } else {
                    Grammar::path($value);
                    $path = $value;
                }
            }

            return [$pair->name, $domain, $path, $partitioned];
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function __construct() {}
}
