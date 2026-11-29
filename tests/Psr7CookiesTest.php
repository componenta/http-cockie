<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\CookieHeaderLimits;
use Componenta\Http\Cookie\CookiePair;
use Componenta\Http\Cookie\Psr7\RequestCookies;
use Componenta\Http\Cookie\Psr7\ResponseCookies;
use Componenta\Http\Cookie\Psr7\ServerRequestCookies;
use GuzzleHttp\Psr7\HttpFactory as GuzzleFactory;
use Laminas\Diactoros\ResponseFactory as DiactorosResponseFactory;
use Laminas\Diactoros\ServerRequestFactory as DiactorosRequestFactory;
use Nyholm\Psr7\Factory\Psr17Factory as NyholmFactory;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Slim\Psr7\Factory\ResponseFactory as SlimResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory as SlimRequestFactory;

dataset('cookie psr7 implementations', [
    'Nyholm' => [new NyholmFactory(), new NyholmFactory()],
    'Guzzle' => [new GuzzleFactory(), new GuzzleFactory()],
    'Diactoros' => [new DiactorosRequestFactory(), new DiactorosResponseFactory()],
    'Slim' => [new SlimRequestFactory(), new SlimResponseFactory()],
]);

it('preserves separate request fields and unrelated duplicates without touching parsed parameters', function (
    ServerRequestFactoryInterface $requests,
    ResponseFactoryInterface $responses,
): void {
    $request = $requests->createServerRequest('GET', 'https://example.test/')
        ->withHeader('Cookie', ['sid=a%2Bb', 'other=one; other=two; SID=case'])
        ->withCookieParams(['sid' => 'stale', 'nested' => ['x']]);
    expect(RequestCookies::get($request, 'sid')?->value)->toBe('a%2Bb')
        ->and(ServerRequestCookies::get($request, 'sid'))->toBe('a+b')
        ->and(count(RequestCookies::all($request)))->toBe(4)
        ->and(ServerRequestCookies::get($request, 'nested'))->toBeNull();

    $changed = RequestCookies::set($request, CookiePair::fromValue('sid', 'new +'));
    expect($changed->getHeader('Cookie'))->toBe(['other=one; other=two; SID=case; sid=new%20%2B'])
        ->and($changed->getCookieParams())->toBe($request->getCookieParams())
        ->and($request->getHeader('Cookie'))->toBe(['sid=a%2Bb', 'other=one; other=two; SID=case']);

    $removed = RequestCookies::remove($changed, 'other');
    expect($removed->getHeader('Cookie'))->toBe(['SID=case; sid=new%20%2B'])
        ->and(RequestCookies::remove($removed, 'missing'))->toBe($removed);
    $removed = RequestCookies::remove(RequestCookies::remove($removed, 'SID'), 'sid');
    expect($removed->hasHeader('Cookie'))->toBeFalse()
        ->and(RequestCookies::get($removed, 'sid'))->toBeNull()
        ->and(ServerRequestCookies::get($removed, 'sid'))->toBe('stale');
})->with('cookie psr7 implementations');

it('reads parsed parameters only without wire fields and rejects ambiguous or malformed input', function (
    ServerRequestFactoryInterface $requests,
    ResponseFactoryInterface $responses,
): void {
    $request = $requests->createServerRequest('GET', 'https://example.test/')
        ->withCookieParams(['sid' => 'a%20+b', 'bad' => ['x']]);
    expect(RequestCookies::get($request, 'sid'))->toBeNull()
        ->and(ServerRequestCookies::get($request, 'sid'))->toBe('a%20+b')
        ->and(ServerRequestCookies::get($request->withHeader('Cookie', 'other=x'), 'sid'))->toBeNull();
    expect(fn () => ServerRequestCookies::get($request, 'bad'))->toThrow(InvalidArgumentException::class);
    expect(fn () => RequestCookies::get($request->withHeader('Cookie', ['sid=1', 'sid=2']), 'sid'))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => ServerRequestCookies::get($request->withHeader('Cookie', ['sid=1', 'broken']), 'sid'))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => RequestCookies::set($request->withHeader('Cookie', 'a=1'), CookiePair::fromValue('b', '2'), new CookieHeaderLimits(maxPairs: 1)))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => RequestCookies::get($request->withHeader('Cookie', 'sid=123'), 'sid', new CookieHeaderLimits(maxBytes: 6)))
        ->toThrow(InvalidArgumentException::class);
})->with('cookie psr7 implementations');

it('replaces and removes scoped response cookies without losing unrelated or future attributes', function (
    ServerRequestFactoryInterface $requests,
    ResponseFactoryInterface $responses,
): void {
    $definition = new CookieDefinition('sid', '/app', 'example.test');
    $same = 'sid=old; Path=/app; Domain=.EXAMPLE.TEST; Future=feature';
    $other = 'sid=other; Path=/; Domain=example.test';
    $future = 'future=x; Path=/; Extension=keep; Expires=Thu, 01 Jan 1970 00:00:00 GMT';
    $response = $responses->createResponse(201)->withHeader('Set-Cookie', [$same, $other, $future])->withHeader('X-Other', 'value');

    expect(ResponseCookies::all($response))->toBe([$same, $other, $future])
        ->and(ResponseCookies::get($response, $definition))->toBe($same)
        ->and(ResponseCookies::matching($response, $definition))->toBe([$same])
        ->and(ResponseCookies::get($response, new CookieDefinition('absent')))->toBeNull();
    $cookie = $definition->create('new +');
    $changed = ResponseCookies::set($response, $cookie);
    expect($changed->getHeader('Set-Cookie'))->toBe([$other, $future, $cookie->toHeader()])
        ->and($changed->getStatusCode())->toBe(201)
        ->and($changed->getHeaderLine('X-Other'))->toBe('value')
        ->and($response->getHeader('Set-Cookie'))->toBe([$same, $other, $future]);
    expect(ResponseCookies::expire($changed, $definition)->getHeader('Set-Cookie'))
        ->toBe([$other, $future, $definition->expire()->toHeader()]);
    expect(ResponseCookies::remove($changed, $definition)->getHeader('Set-Cookie'))->toBe([$other, $future]);
    expect(ResponseCookies::remove($response, new CookieDefinition('absent')))->toBe($response);
    expect(ResponseCookies::remove(ResponseCookies::set($responses->createResponse(), $cookie), $definition)->hasHeader('Set-Cookie'))->toBeFalse();
    $duplicate = $response->withAddedHeader('Set-Cookie', $same);
    expect(ResponseCookies::matching($duplicate, $definition))->toBe([$same, $same]);
    expect(fn () => ResponseCookies::get($duplicate, $definition))->toThrow(InvalidArgumentException::class);
})->with('cookie psr7 implementations');

it('uses exclusive response policy for credential names without combining fields', function (
    ServerRequestFactoryInterface $requests,
    ResponseFactoryInterface $responses,
): void {
    $definition = new CookieDefinition('__Host-auth');
    $cookie = $definition->expire();
    $other = 'other=one; Path=/; Future=x';
    $response = $responses->createResponse()->withHeader('Set-Cookie', [
        '__Host-auth=old; Path=/; Secure; HttpOnly',
        $other,
        '__Host-auth=older; Path=/; Secure; HttpOnly',
    ]);
    expect(ResponseCookies::setExclusive($response, $cookie)->getHeader('Set-Cookie'))
        ->toBe([$other, $cookie->toHeader()]);
    expect(fn () => ResponseCookies::setExclusive($response->withAddedHeader('Set-Cookie', '__Host-auth=x; Path=/; Partitioned'), $cookie))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => ResponseCookies::setExclusive($response->withAddedHeader('Set-Cookie', 'other=x, __Host-auth=y'), $cookie))
        ->toThrow(InvalidArgumentException::class);
})->with('cookie psr7 implementations');

it('also edits ordinary outbound PSR-7 requests without server parameters', function (): void {
    $request = new \Nyholm\Psr7\Request('GET', 'https://example.test/');
    $updated = RequestCookies::set($request, CookiePair::fromValue('a', 'b'));
    expect(RequestCookies::get($updated, 'a')?->decodedValue())->toBe('b')
        ->and(RequestCookies::remove($updated, 'a')->hasHeader('Cookie'))->toBeFalse()
        ->and($request->hasHeader('Cookie'))->toBeFalse();
});


it('explicitly synchronizes only the requested name across both PSR-7 cookie representations', function (
    ServerRequestFactoryInterface $requests,
    ResponseFactoryInterface $responses,
): void {
    $original = $requests->createServerRequest('GET', 'https://example.test/')
        ->withHeader('Cookie', 'sid=old')
        ->withCookieParams(['sid' => 'stale', 'other' => ['nested']]);

    $updated = ServerRequestCookies::set($original, 'sid', 'literal%20 +');
    expect($updated->getHeader('Cookie'))->toBe(['sid=literal%2520%20%2B'])
        ->and($updated->getCookieParams())->toBe(['sid' => 'literal%20 +', 'other' => ['nested']])
        ->and(ServerRequestCookies::get($updated, 'sid'))->toBe('literal%20 +')
        ->and($original->getCookieParams())->toBe(['sid' => 'stale', 'other' => ['nested']])
        ->and($original->getHeader('Cookie'))->toBe(['sid=old']);

    $removed = ServerRequestCookies::remove($updated, 'sid');
    expect($removed->getHeader('Cookie'))->toBe([''])
        ->and($removed->getCookieParams())->toBe(['other' => ['nested']])
        ->and(ServerRequestCookies::get($removed, 'sid'))->toBeNull()
        ->and(ServerRequestCookies::remove($removed, 'absent'))->toBe($removed);

    $fallback = $original->withoutHeader('Cookie');
    expect(ServerRequestCookies::get(ServerRequestCookies::remove($fallback, 'sid'), 'sid'))->toBeNull();

    expect(fn () => ServerRequestCookies::set($original->withHeader('Cookie', 'broken'), 'sid', 'new'))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => ServerRequestCookies::remove($original->withHeader('Cookie', 'broken'), 'sid'))
        ->toThrow(InvalidArgumentException::class);
})->with('cookie psr7 implementations');


it('can enforce unique cookie names across a complete PSR-7 response', function (
    ServerRequestFactoryInterface $requests,
    ResponseFactoryInterface $responses,
): void {
    $response = $responses->createResponse()->withHeader('Set-Cookie', ['a=one; Path=/', 'A=two; Path=/other']);
    ResponseCookies::assertUniqueNames($response);
    expect(fn () => ResponseCookies::assertUniqueNames($response->withAddedHeader('Set-Cookie', 'a=three; Path=/other')))
        ->toThrow(InvalidArgumentException::class);
})->with('cookie psr7 implementations');


it('preserves the authoritative cookie representation across logical edits', function (
    ServerRequestFactoryInterface $requests,
    ResponseFactoryInterface $responses,
): void {
    $original = $requests->createServerRequest('GET', 'https://example.test/')
        ->withCookieParams(['sid' => 'old', 'other' => 'untouched', 'nested' => ['x']]);
    $changed = ServerRequestCookies::set($original, 'sid', '%20+');
    expect($changed->hasHeader('Cookie'))->toBeFalse()
        ->and(ServerRequestCookies::get($changed, 'sid'))->toBe('%20+')
        ->and(ServerRequestCookies::get($changed, 'other'))->toBe('untouched')
        ->and($original->getCookieParams()['sid'])->toBe('old')
        ->and(ServerRequestCookies::set($changed, 'sid', '%20+'))->toBe($changed);
    $removed = ServerRequestCookies::remove($changed, 'sid');
    expect($removed->hasHeader('Cookie'))->toBeFalse()
        ->and(ServerRequestCookies::get($removed, 'sid'))->toBeNull()
        ->and(ServerRequestCookies::get($removed, 'other'))->toBe('untouched');

    $wire = $original->withHeader('Cookie', 'sid=wire');
    $removedWire = ServerRequestCookies::remove($wire, 'sid');
    expect($removedWire->getHeader('Cookie'))->toBe([''])
        ->and(ServerRequestCookies::get($removedWire, 'sid'))->toBeNull()
        ->and(ServerRequestCookies::get($removedWire, 'other'))->toBeNull()
        ->and($removedWire->getCookieParams()['other'])->toBe('untouched');
    $restored = ServerRequestCookies::set($removedWire, 'sid', 'new +');
    expect($restored->getHeader('Cookie'))->toBe(['sid=new%20%2B'])
        ->and(ServerRequestCookies::get($restored, 'sid'))->toBe('new +')
        ->and(ServerRequestCookies::get($restored, 'other'))->toBeNull();
    expect(fn () => ServerRequestCookies::set($original, 'bad name', 'x'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => ServerRequestCookies::remove($original, 'bad name'))->toThrow(InvalidArgumentException::class);
})->with('cookie psr7 implementations');


it('changes a referenced cookie slot without modifying the original request or its aliases', function (
    ServerRequestFactoryInterface $requests,
    ResponseFactoryInterface $responses,
): void {
    foreach ([false, true] as $wire) {
        $value = 'old';
        $request = $requests->createServerRequest('GET', 'https://example.test/')
            ->withCookieParams(['first' => 'a', 'sid' => &$value, 'alias' => &$value, 'last' => 'z']);
        if ($wire) {
            $request = $request->withHeader('Cookie', 'sid=old');
        }

        $updated = ServerRequestCookies::set($request, 'sid', 'new +');
        expect($value)->toBe('old')
            ->and($request->getCookieParams())->toBe(['first' => 'a', 'sid' => 'old', 'alias' => 'old', 'last' => 'z'])
            ->and($updated->getCookieParams())->toBe(['first' => 'a', 'sid' => 'new +', 'alias' => 'old', 'last' => 'z'])
            ->and(ServerRequestCookies::get($updated, 'sid'))->toBe('new +')
            ->and($request->getHeader('Cookie'))->toBe($wire ? ['sid=old'] : [])
            ->and($updated->getHeader('Cookie'))->toBe($wire ? ['sid=new%20%2B'] : []);
        $removed = ServerRequestCookies::remove($updated, 'sid');
        expect($removed->getCookieParams())->toBe(['first' => 'a', 'alias' => 'old', 'last' => 'z'])
            ->and($updated->getCookieParams()['sid'])->toBe('new +');
    }
})->with('cookie psr7 implementations');

it('retains numeric cookie names and their original parameter keys during replacement', function (
    ServerRequestFactoryInterface $requests,
    ResponseFactoryInterface $responses,
): void {
    $request = $requests->createServerRequest('GET', 'https://example.test/')
        ->withCookieParams([7 => 'old', 42 => 'other', '07' => 'distinct']);
    $updated = ServerRequestCookies::set($request, '7', 'new');
    expect($updated->getCookieParams())->toBe([7 => 'new', 42 => 'other', '07' => 'distinct'])
        ->and(ServerRequestCookies::get($updated, '07'))->toBe('distinct')
        ->and(ServerRequestCookies::remove($updated, '7')->getCookieParams())->toBe([42 => 'other', '07' => 'distinct']);
})->with('cookie psr7 implementations');
