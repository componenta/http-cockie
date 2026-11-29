<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie\Psr7;

use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookieHeaderLimits;
use Componenta\Http\Cookie\CookiePair;
use InvalidArgumentException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ServerRequestInterface;
use SensitiveParameter;

/** Operations on the Cookie header of an immutable PSR-7 request. */
final class RequestCookies
{
    /** @return list<CookiePair> */
    public static function all(
        #[SensitiveParameter] RequestInterface $request,
        ?CookieHeaderLimits $limits = null,
    ): array {
        return CookieHeader::parseFromHeaders($request->getHeader('Cookie'), $limits);
    }

    /** Find a unique wire pair; duplicates and malformed fields are rejected. */
    public static function get(
        #[SensitiveParameter] RequestInterface $request,
        string $name,
        ?CookieHeaderLimits $limits = null,
    ): ?CookiePair {
        return CookieHeader::uniqueFromHeaders($request->getHeader('Cookie'), $name, $limits);
    }

    /**
     * Read a logical value. Only absent wire fields allow the independently
     * supplied, already decoded PSR-7 cookie parameters to be consulted.
     */
    public static function readValue(
        #[SensitiveParameter] ServerRequestInterface $request,
        string $name,
        ?CookieHeaderLimits $limits = null,
    ): ?string {
        $headers = $request->getHeader('Cookie');

        return CookieHeader::readValue(
            $headers,
            $headers === [] ? $request->getCookieParams() : [],
            $name,
            $limits,
        );
    }

    /**
     * Replace all wire pairs with this name, preserving unrelated duplicates.
     * Does not change ServerRequestInterface::getCookieParams().
     *
     * @template T of RequestInterface
     * @param T $request
     * @return T
     */
    public static function set(
        #[SensitiveParameter] RequestInterface $request,
        #[SensitiveParameter] CookiePair $pair,
        ?CookieHeaderLimits $limits = null,
    ): RequestInterface {
        return self::write($request, CookieHeader::replace(self::all($request, $limits), $pair), $limits);
    }

    /**
     * Remove all wire pairs with this name. Remove the field if no pairs remain.
     * Does not change ServerRequestInterface::getCookieParams().
     *
     * @template T of RequestInterface
     * @param T $request
     * @return T
     */
    public static function remove(
        #[SensitiveParameter] RequestInterface $request,
        string $name,
        ?CookieHeaderLimits $limits = null,
    ): RequestInterface {
        $pairs = self::all($request, $limits);
        $remaining = CookieHeader::remove($pairs, $name);

        if (count($remaining) === count($pairs)) {
            return $request;
        }

        return self::write($request, $remaining, $limits);
    }

    /**
     * @template T of RequestInterface
     * @param T $request
     * @param list<CookiePair> $pairs
     * @return T
     */
    private static function write(
        #[SensitiveParameter] RequestInterface $request,
        #[SensitiveParameter] array $pairs,
        ?CookieHeaderLimits $limits,
    ): RequestInterface {
        if ($pairs === []) {
            return $request->withoutHeader('Cookie');
        }

        $value = CookieHeader::serialize($pairs);
        if ($limits !== null && (count($pairs) > $limits->maxPairs || strlen($value) > $limits->maxBytes)) {
            throw new InvalidArgumentException('Resulting Cookie field exceeds configured limits.');
        }

        return $request->withHeader('Cookie', $value);
    }

    private function __construct() {}
}
