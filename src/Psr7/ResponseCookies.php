<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie\Psr7;

use Componenta\Http\Cookie\Cookie;
use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\SetCookieHeaders;
use Psr\Http\Message\ResponseInterface;
use SensitiveParameter;

/** Scope-aware operations on individual Set-Cookie fields of a PSR-7 response. */
final class ResponseCookies
{
    /** @return list<string> Exact individual field values, without parsing. */
    public static function all(#[SensitiveParameter] ResponseInterface $response): array
    {
        return array_values($response->getHeader('Set-Cookie'));
    }

    /** @return list<string> Exact fields with the specified explicit scope. */
    public static function matching(
        #[SensitiveParameter] ResponseInterface $response,
        CookieDefinition $definition,
    ): array {
        return SetCookieHeaders::matching(self::all($response), $definition);
    }

    /** Return the exact matching field, or null; reject repeated matching scopes. */
    public static function get(
        #[SensitiveParameter] ResponseInterface $response,
        CookieDefinition $definition,
    ): ?string {
        return SetCookieHeaders::unique(self::all($response), $definition);
    }

    /** Replace only the matching explicit scope; preserve other fields. */
    public static function set(
        #[SensitiveParameter] ResponseInterface $response,
        #[SensitiveParameter] Cookie $cookie,
    ): ResponseInterface {
        return $response->withHeader('Set-Cookie', SetCookieHeaders::replace(self::all($response), $cookie));
    }

    /** Require an exclusive name; reject conflicting scopes or unclassifiable fields. */
    public static function setExclusive(
        #[SensitiveParameter] ResponseInterface $response,
        #[SensitiveParameter] Cookie $cookie,
    ): ResponseInterface {
        return $response->withHeader('Set-Cookie', SetCookieHeaders::replaceExclusive(self::all($response), $cookie));
    }

    /** Publish an expired cookie with the same explicit scope. */
    public static function expire(
        #[SensitiveParameter] ResponseInterface $response,
        CookieDefinition $definition,
    ): ResponseInterface {
        return self::set($response, $definition->expire());
    }

    /** Remove staged fields of a scope, not a cookie in the browser. */
    public static function remove(
        #[SensitiveParameter] ResponseInterface $response,
        CookieDefinition $definition,
    ): ResponseInterface {
        $fields = self::all($response);
        $remaining = SetCookieHeaders::remove($fields, $definition);

        if ($remaining === $fields) {
            return $response;
        }

        return $remaining === []
            ? $response->withoutHeader('Set-Cookie')
            : $response->withHeader('Set-Cookie', $remaining);
    }

    /** Check the complete response for separate, classifiable fields with unique names. */
    public static function assertUniqueNames(#[SensitiveParameter] ResponseInterface $response): void
    {
        SetCookieHeaders::assertUniqueNames(self::all($response));
    }

    /** Reject an already staged name or an unclassifiable field. */
    public static function assertNameAbsent(#[SensitiveParameter] ResponseInterface $response, string $name): void
    {
        SetCookieHeaders::assertNameAbsent(self::all($response), $name);
    }

    private function __construct() {}
}
