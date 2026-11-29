<?php

declare(strict_types=1);

use Componenta\Http\Cookie\Cookie;
use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookieHeaderLimits;
use Componenta\Http\Cookie\CookiePair;
use Componenta\Http\Cookie\Psr7\RequestCookies;
use Componenta\Http\Cookie\Psr7\ResponseCookies;
use Componenta\Http\Cookie\Psr7\ServerRequestCookies;
use Componenta\Http\Cookie\SetCookieHeaders;
use Nyholm\Psr7\Request;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

it('uses documented default header limits and permits every minimum positive limit', function (): void {
    $defaults = new CookieHeaderLimits();
    expect([$defaults->maxBytes, $defaults->maxPairs, $defaults->maxFields])->toBe([16384, 256, 32]);
    $minimum = new CookieHeaderLimits(1, 1, 1);
    expect([$minimum->maxBytes, $minimum->maxPairs, $minimum->maxFields])->toBe([1, 1, 1]);
});

it('rejects each invalid limit independently', function (int $bytes, int $pairs, int $fields): void {
    expect(fn () => new CookieHeaderLimits($bytes, $pairs, $fields))->toThrow(InvalidArgumentException::class);
})->with([
    'zero bytes' => [0, 1, 1],
    'zero pairs' => [1, 0, 1],
    'zero fields' => [1, 1, 0],
    'negative bytes' => [-1, 1, 1],
    'negative pairs' => [1, -1, 1],
    'negative fields' => [1, 1, -1],
]);

it('accepts a resulting Cookie field exactly at both limits', function (): void {
    $request = new Request('GET', '/');
    $changed = RequestCookies::set($request, new CookiePair('x', '1'), new CookieHeaderLimits(3, 1, 1));
    expect($changed->getHeader('Cookie'))->toBe(['x=1'])
        ->and($request->hasHeader('Cookie'))->toBeFalse();
});

it('rejects a resulting Cookie field one byte beyond its limit even if the input is valid', function (): void {
    $request = new Request('GET', '/', ['Cookie' => 'x=1']);
    expect(fn () => RequestCookies::set($request, new CookiePair('x', '12'), new CookieHeaderLimits(3, 1, 1)))
        ->toThrow(InvalidArgumentException::class);
    expect($request->getHeader('Cookie'))->toBe(['x=1']);
});

it('does not read stale parsed parameters when a PSR-7 transport exposes an explicitly present empty field array', function (): void {
    // A boundary stub represents a transport that exposes the field name but
    // no field values. Actual PSR implementations typically expose [''].
    $request = $this->createStub(ServerRequestInterface::class);
    $request->method('getHeader')->willReturn([]);
    $request->method('hasHeader')->willReturn(true);
    $request->method('getCookieParams')->willReturn(['sid' => 'stale']);

    expect(ServerRequestCookies::get($request, 'sid'))->toBeNull();
});

it('returns a list of response fields even when the transport supplies nonsequential keys', function (): void {
    $response = $this->createStub(ResponseInterface::class);
    $response->method('getHeader')->willReturn([3 => 'x=1', 7 => 'y=2']);

    expect(ResponseCookies::all($response))->toBe(['x=1', 'y=2']);
});

it('rejects invalid lookup names even if no input can match them', function (): void {
    expect(fn () => CookieHeader::unique('', 'bad name'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CookieHeader::uniqueFromHeaders(['a=1'], 'bad name'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CookieHeader::readValue([], [], 'bad name'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CookieHeader::remove([], 'bad name'))->toThrow(InvalidArgumentException::class);
});

it('rejects an invalid unrelated pair name rather than skipping it during credential lookup', function (): void {
    expect(fn () => CookieHeader::unique('sid=valid; bad name=x', 'sid'))->toThrow(InvalidArgumentException::class);
});

it('finds scopes after unrecognized attributes and does not interpret the cookie name as an attribute', function (): void {
    $definition = new CookieDefinition('Path', '/app', 'example.test', partitioned: true);
    $field = 'Path=opaque; Extension=keep; Partitioned; Secure; Domain=.EXAMPLE.TEST; Path=/app';
    expect(SetCookieHeaders::unique([$field], $definition))->toBe($field);
});

it('rejects ambiguous scope attributes in strict operations but preserves raw fields in scoped editing', function (string $field): void {
    $definition = new CookieDefinition('sid');
    $cookie = $definition->create('new');
    $newHeader = 'sid=new; Path=/; SameSite=Lax; Secure; HttpOnly';
    expect(SetCookieHeaders::replace([$field], $cookie))->toBe([$field, $newHeader])
        ->and(SetCookieHeaders::unique([$field], $definition))->toBeNull()
        ->and(fn () => SetCookieHeaders::replaceExclusive([$field], $cookie))->toThrow(InvalidArgumentException::class)
        ->and(fn () => SetCookieHeaders::assertUniqueNames([$field]))->toThrow(InvalidArgumentException::class);
})->with([
    'valued partitioned' => ['sid=x; Path=/; Partitioned=1'],
    'repeated partitioned' => ['sid=x; Path=/; Partitioned; Partitioned'],
    'path without equals' => ['sid=x; Path'],
    'domain without equals' => ['sid=x; Domain'],
    'duplicate domain' => ['sid=x; Path=/; Domain=a.test; Domain=b.test'],
    'relative path' => ['sid=x; Path=relative'],
    'empty path' => ['sid=x; Path='],
    'empty domain' => ['sid=x; Path=/; Domain='],
]);

it('rejects unsafe unrelated attributes in every strict response operation', function (): void {
    $field = "other=x; Path=/; Extension=a\r\nInjected: yes";
    $definition = new CookieDefinition('sid');
    $cookie = $definition->create('new');
    expect(fn () => SetCookieHeaders::replaceExclusive([$field], $cookie))->toThrow(InvalidArgumentException::class)
        ->and(fn () => SetCookieHeaders::assertUniqueNames([$field]))->toThrow(InvalidArgumentException::class);
});

it('accepts a 253-byte DNS name and rejects the next byte independently of label length', function (): void {
    $domain = str_repeat('a', 63) . '.' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.' . str_repeat('d', 61);
    expect((new CookieDefinition('sid', domain: '.' . strtoupper($domain)))->domain)->toBe($domain)
        ->and(fn () => new CookieDefinition('sid', domain: $domain . 'd'))->toThrow(InvalidArgumentException::class);
});

it('honors fixed expiry bounds without relying on implementation constants', function (): void {
    $definition = new CookieDefinition('sid');
    expect($definition->createForLifetime('v', 1, -11644473600)->expiresAt)->toBe(-11644473599)
        ->and($definition->createForLifetime('v', 1, 253402300798)->expiresAt)->toBe(253402300799)
        ->and($definition->create('v', -11644473600)->toHeader())->toContain('Mon, 01 Jan 1601 00:00:00 GMT')
        ->and($definition->create('v', 253402300799)->toHeader())->toContain('Fri, 31 Dec 9999 23:59:59 GMT');

    expect(fn () => $definition->create('v', -11644473601))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $definition->create('v', 253402300800))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $definition->createForLifetime('v', 2, -11644473601))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $definition->createForLifetime('v', 2, 253402300798))->toThrow(InvalidArgumentException::class);
});

it('redacts only secret values while retaining diagnostic metadata', function (): void {
    $definition = new CookieDefinition('sid');
    $cookie = $definition->create('secret', 60, 30);
    expect($cookie->__debugInfo())->toBe(['definition' => $definition, 'value' => '[redacted]', 'expiresAt' => 60, 'maxAge' => 30])
        ->and((new CookiePair('sid', 'secret'))->__debugInfo())->toBe(['name' => 'sid', 'value' => '[redacted]']);
});


it('allows a lifetime spanning the complete supported timestamp range', function (): void {
    $definition = new CookieDefinition('sid');
    $cookie = $definition->createForLifetime('v', 265047774399, -11644473600);
    expect($cookie->expiresAt)->toBe(253402300799)
        ->and($cookie->maxAge)->toBe(265047774399)
        ->and($cookie->toHeader())->toContain('Expires=Fri, 31 Dec 9999 23:59:59 GMT; Max-Age=265047774399');
});
