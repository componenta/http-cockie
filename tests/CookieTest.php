<?php

declare(strict_types=1);

use Componenta\Http\Cookie\Cookie;
use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookiePair;
use Componenta\Http\Cookie\SameSite;
use Componenta\Http\Cookie\SetCookieHeaders;

it('creates secure host-only session cookies and explicit expiration', function (): void {
    $definition = new CookieDefinition('__Host-auth_session');
    expect($definition->create('abc +%;é')->toHeader())
        ->toBe('__Host-auth_session=abc%20%2B%25%3B%C3%A9; Path=/; SameSite=Lax; Secure; HttpOnly')
        ->and($definition->expire()->toHeader())
        ->toBe('__Host-auth_session=; Path=/; SameSite=Lax; Secure; HttpOnly; Expires=Thu, 01 Jan 1970 00:00:00 GMT; Max-Age=0');
});

it('serializes all attributes without depending on system time', function (): void {
    $d = new CookieDefinition('sid', '/app', '.Example.COM', true, false, SameSite::None, true);
    expect($d->domain)->toBe('example.com')
        ->and($d->createForLifetime('test', 3600, 0)->toHeader())
        ->toBe('sid=test; Path=/app; Domain=example.com; SameSite=None; Secure; Partitioned; Expires=Thu, 01 Jan 1970 01:00:00 GMT; Max-Age=3600')
        ->and((new CookieDefinition('x', null, null, false, false, null))->createRaw('a=b')->toHeader())->toBe('x=a=b');
});

it('accepts case-insensitive SameSite configuration', function (): void {
    expect(SameSite::fromString('lAx'))->toBe(SameSite::Lax)
        ->and(SameSite::fromString('NONE'))->toBe(SameSite::None)
        ->and(SameSite::fromString('strict'))->toBe(SameSite::Strict);
    expect(fn () => SameSite::fromString(' Lax'))->toThrow(InvalidArgumentException::class);
});

it('rejects invalid cookie names', function (string $name): void {
    expect(fn () => new CookieDefinition($name))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new CookiePair($name, 'v'))->toThrow(InvalidArgumentException::class);
})->with(['', "bad\n", "bad\r", 'a=b', 'a;b', 'a b', 'a,b', 'é', "a\0", 'x/y', 'x:y']);

it('rejects header injection and invalid domain/path syntax', function (?string $path, ?string $domain): void {
    expect(fn () => new CookieDefinition('sid', $path, $domain))->toThrow(InvalidArgumentException::class);
})->with([
    ['', null], ['relative', null], ['/x;', null], ["/x\r\nX: evil", null], ['/x ', null], ['/é', null],
    ['/', ''], ['/', '..example.com'], ['/', 'example.com.'], ['/', 'https://example.com'],
    ['/', "example.com\r\n"], ['/', 'example.com; Secure'], ['/', '-example.com'],
    ['/', 'example-.com'], ['/', 'a..b'], ['/', 'é.example'], ['/', str_repeat('a', 64) . '.com'],
]);

it('enforces security prefixes and attribute combinations', function (string $name, ?string $path, ?string $domain, bool $secure, bool $httpOnly, ?SameSite $sameSite, bool $partitioned): void {
    expect(fn () => new CookieDefinition($name, $path, $domain, $secure, $httpOnly, $sameSite, $partitioned))
        ->toThrow(InvalidArgumentException::class);
})->with([
    ['__sEcUrE-id', '/', null, false, true, SameSite::Lax, false],
    ['__HOST-id', '/', 'example.com', true, true, SameSite::Lax, false],
    ['__host-id', null, null, true, true, SameSite::Lax, false],
    ['__Host-id', '/app', null, true, true, SameSite::Lax, false],
    ['__Host-id', '/', null, false, true, SameSite::Lax, false],
    ['__Http-id', '/', null, true, false, SameSite::Lax, false],
    ['__Host-Http-id', '/', null, true, false, SameSite::Lax, false],
    ['x', '/', null, false, true, SameSite::None, false],
    ['x', '/', null, false, true, SameSite::Lax, true],
]);

it('rejects unsafe raw values but safely encodes the same logical bytes', function (string $value): void {
    $d = new CookieDefinition('x');
    expect(fn () => $d->createRaw($value))->toThrow(InvalidArgumentException::class)
        ->and($d->create($value)->value)->toBe(rawurlencode($value));
})->with(["a\r\nInjected: yes", "a\0", 'a b', 'a;b', 'a,b', 'a"b', 'a\\b', 'é', '"unterminated']);

it('handles expiry boundaries and refuses arithmetic overflow', function (): void {
    $d = new CookieDefinition('x');
    expect($d->createForLifetime('v', 1, Cookie::MAX_EXPIRY - 1)->expiresAt)->toBe(Cookie::MAX_EXPIRY)
        ->and($d->create('v', Cookie::MIN_EXPIRY)->toHeader())->toContain('Mon, 01 Jan 1601 00:00:00 GMT');
    foreach ([0, -1, PHP_INT_MAX] as $ttl) {
        expect(fn () => $d->createForLifetime('v', $ttl, 0))->toThrow(InvalidArgumentException::class);
    }
    expect(fn () => $d->createForLifetime('v', 1, PHP_INT_MAX))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $d->createForLifetime('v', 1, PHP_INT_MIN))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $d->create('v', Cookie::MAX_EXPIRY + 1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $d->create('v', maxAge: -1))->toThrow(InvalidArgumentException::class);
});

it('parses repeated cookie names without implicit decoding or collapsing case', function (): void {
    $pairs = CookieHeader::parse('sid=a%20b; sid=second; SID="quoted"; empty=; plus=a+b; equals=a=b');
    expect(array_map(fn (CookiePair $p) => [$p->name, $p->value], $pairs))
        ->toBe([['sid','a%20b'],['sid','second'],['SID','"quoted"'],['empty',''],['plus','a+b'],['equals','a=b']])
        ->and($pairs[0]->decodedValue())->toBe('a b')
        ->and($pairs[4]->decodedValue())->toBe('a+b')
        ->and(CookieHeader::serialize($pairs))->toBe('sid=a%20b; sid=second; SID="quoted"; empty=; plus=a+b; equals=a=b')
        ->and(CookieHeader::unique('sid=x; SID=y', 'sid')?->value)->toBe('x')
        ->and(CookieHeader::unique('other=x', 'sid'))->toBeNull()
        ->and(CookieHeader::parse(" \t"))->toBe([]);
    expect(fn () => CookieHeader::unique('sid=a; sid=b', 'sid'))->toThrow(InvalidArgumentException::class);
});

it('rejects malformed request cookie fields', function (string $header): void {
    expect(fn () => CookieHeader::parse($header))->toThrow(InvalidArgumentException::class);
})->with(['bare', 'x=1;;y=2', 'x=1;', 'x=a,b', "x=a\r\nX:evil", 'x="bad', '=x', 'x y=z', 'x= y z', "x\r=y", "x=\ny"]);

it('replaces only the matching explicitly scoped Set-Cookie values', function (): void {
    $headers = [
        'sid=old; path=/; domain=.EXAMPLE.com; Secure',
        'sid=other-path; Path=/app; Domain=example.com',
        'sid=host-only; Path=/',
        'sid=partition; Path=/; Domain=example.com; Partitioned',
        'SID=case; Path=/; Domain=example.com',
        'sid=implicit; Domain=example.com',
        'sid=ambiguous; Path=/; Path=/app; Domain=example.com',
        'broken',
        'other=abc; Expires=Thu, 01 Jan 1970 00:00:00 GMT; Path=/',
        'sid=old2; Domain=example.com; Path=/; Unknown=attribute',
    ];
    $cookie = (new CookieDefinition('sid', '/', 'example.com'))->create('new');
    expect(SetCookieHeaders::replace($headers, $cookie))->toBe([
        ...array_slice($headers, 1, 8), $cookie->toHeader(),
    ]);
});

it('redacts credentials in debug dumps', function (): void {
    $pair = new CookiePair('sid', 'SECRET');
    $cookie = (new CookieDefinition('sid'))->create('SECRET');
    expect(print_r($pair, true))->not->toContain('SECRET')
        ->and(print_r($cookie, true))->not->toContain('SECRET');
});


it('does not erase a possibly combined Set-Cookie field containing another cookie', function (): void {
    $definition = new CookieDefinition('sid');
    $combined = [
        'sid=old; Path=/; Secure, other=value',
        'sid=old; Path=/; Expires=Thu, 01 Jan 1970 00:00:00 GMT, other=value',
        'sid=old; Path=/; extension=x,another=value',
        "sid=old; Path=/; extension=x,\tnext+\x60|~ \t=two",
    ];
    $valid = 'sid=old; Path=/; Expires=Thu, 01 Jan 1970 00:00:00 GMT';
    expect(SetCookieHeaders::replace([...$combined, $valid], $definition->create('new')))
        ->toBe([...$combined, $definition->create('new')->toHeader()]);
});

it('creates a wire pair from logical bytes without double decoding', function (): void {
    $pair = CookiePair::fromValue('name', 'a+b c%');
    expect($pair->value)->toBe('a%2Bb%20c%25')
        ->and($pair->decodedValue())->toBe('a+b c%')
        ->and(CookieHeader::serialize([$pair]))->toBe('name=a%2Bb%20c%25');
});


it('accepts PSR header arrays with arbitrary keys and returns an ordered list', function (): void {
    $cookie = (new CookieDefinition('sid'))->create('new');
    expect(SetCookieHeaders::replace([
        2 => 'sid=old; Path=/',
        'preserve' => 'other=x; Path=/',
        9 => 'sid=other; Path=/app',
    ], $cookie))->toBe(['other=x; Path=/', 'sid=other; Path=/app', $cookie->toHeader()]);
});
