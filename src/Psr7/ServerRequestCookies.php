<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie\Psr7;

use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookieHeaderLimits;
use Componenta\Http\Cookie\CookiePair;
use Componenta\Http\Cookie\Internal\Grammar;
use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;
use SensitiveParameter;

/**
 * Logical cookies of an incoming server request.
 *
 * Original Cookie fields are authoritative when present. Otherwise the
 * independently supplied, already decoded cookie parameters are authoritative.
 * Changes retain that choice of source for the lifetime of the returned request.
 */
final class ServerRequestCookies
{
    /** Read one logical value; reject malformed fields and duplicate matching names. */
    public static function get(
        #[SensitiveParameter] ServerRequestInterface $request,
        string $name,
        ?CookieHeaderLimits $limits = null,
    ): ?string {
        $headers = $request->getHeader('Cookie');

        return CookieHeader::readValue(
            $headers,
            $headers === [] && !$request->hasHeader('Cookie') ? $request->getCookieParams() : [],
            $name,
            $limits,
        );
    }

    /**
     * Set a logical value. If original fields exist, update the wire pair
     * and the corresponding parsed parameter; otherwise update only the map.
     * Unrelated parameters are preserved and never synthesized into headers.
     *
     * @template T of ServerRequestInterface
     * @param T $request
     * @return T
     */
    public static function set(
        #[SensitiveParameter] ServerRequestInterface $request,
        string $name,
        #[SensitiveParameter] string $value,
        ?CookieHeaderLimits $limits = null,
    ): ServerRequestInterface {
        Grammar::name($name);
        if ($request->hasHeader('Cookie')) {
            // Percent encoding never shortens a logical value.
            if ($limits !== null && strlen($value) > $limits->maxBytes - strlen($name) - 1) {
                throw new InvalidArgumentException('Resulting Cookie field exceeds configured limits.');
            }
            $request = RequestCookies::set($request, CookiePair::fromValue($name, $value), $limits);
        }

        $params = $request->getCookieParams();
        if (array_key_exists($name, $params) && $params[$name] === $value) {
            return $request;
        }

        // Replace the slot, rather than assigning through a possible PHP
        // reference shared with the original request or another parameter.
        return $request->withCookieParams(array_replace($params, [$name => $value]));
    }

    /**
     * Remove a logical value from the authoritative representation and its
     * parsed counterpart. On an incoming request, retain an empty Cookie
     * field after removing the last wire pair: otherwise stale parsed
     * parameters could become authoritative. Use RequestCookies for outbound
     * header editing, where the empty field should instead be removed.
     *
     * @template T of ServerRequestInterface
     * @param T $request
     * @return T
     */
    public static function remove(
        #[SensitiveParameter] ServerRequestInterface $request,
        string $name,
        ?CookieHeaderLimits $limits = null,
    ): ServerRequestInterface {
        Grammar::name($name);
        if ($request->hasHeader('Cookie')) {
            $request = RequestCookies::remove($request, $name, $limits);
            if (!$request->hasHeader('Cookie')) {
                $request = $request->withHeader('Cookie', '');
            }
        }

        $params = $request->getCookieParams();
        if (!array_key_exists($name, $params)) {
            return $request;
        }

        unset($params[$name]);
        return $request->withCookieParams($params);
    }

    private function __construct() {}
}
