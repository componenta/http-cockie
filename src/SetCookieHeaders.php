<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie;

use Componenta\Http\Cookie\Internal\Grammar;
use InvalidArgumentException;
use SensitiveParameter;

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
        $d = $cookie->definition;
        $result = [];
        foreach ($headers as $header) {
            Grammar::headerValue($header);
            $scope = self::scope($header);
            if ($scope !== [$d->name, $d->domain, $d->path, $d->partitioned]) {
                $result[] = $header;
            }
        }
        $result[] = $cookie->toHeader();
        return $result;
    }

    /** @return array{string, ?string, ?string, bool}|null */
    private static function scope(#[SensitiveParameter] string $header): ?array
    {
        try {
            // A combined field may contain an unrelated cookie after a comma.
            // Expires dates also contain a comma; do not split on commas or
            // replace a field that could contain another cookie-pair.
            if (preg_match("/,[ \t]*[!#$%&'*+.^_\\x60|~0-9A-Za-z-]+[ \t]*=/", $header) === 1) {
                return null;
            }

            $parts = explode(';', $header);
            $pair = CookiePair::parse(trim($parts[0], " \t"));
            $domain = $path = null;
            $partitioned = false;
            $seen = [];

            foreach (array_slice($parts, 1) as $part) {
                $part = trim($part, " \t");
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
