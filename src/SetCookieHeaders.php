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
     *
     * @param list<string> $headers
     * @return list<string>
     */
    public static function replace(#[SensitiveParameter] array $headers, #[SensitiveParameter] Cookie $cookie): array
    {
        $d = $cookie->definition;
        $result = [];
        foreach ($headers as $header) {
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
            Grammar::headerValue($header);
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
