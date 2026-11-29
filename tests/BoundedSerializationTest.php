<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookieHeaderLimits;
use Componenta\Http\Cookie\CookiePair;
use Componenta\Http\Cookie\Psr7\RequestCookies;
use Componenta\Http\Cookie\Psr7\ServerRequestCookies;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\ServerRequest;

it('enforces canonical serialization limits including delimiter bytes', function (): void {
    $pairs = [new CookiePair('a', '1'), new CookiePair('b', '')];
    expect(CookieHeader::serialize($pairs, new CookieHeaderLimits(7, 2, 1)))->toBe('a=1; b=')
        ->and(CookieHeader::serialize([], new CookieHeaderLimits(1, 1, 1)))->toBe('')
        ->and(CookieHeader::serialize([new CookiePair('a', '')], new CookieHeaderLimits(2, 1, 1)))->toBe('a=')
        ->and(CookieHeader::serialize($pairs, new CookieHeaderLimits(PHP_INT_MAX, PHP_INT_MAX, PHP_INT_MAX)))->toBe('a=1; b=');
    expect(fn () => CookieHeader::serialize($pairs, new CookieHeaderLimits(6, 2, 1)))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CookieHeader::serialize($pairs, new CookieHeaderLimits(7, 1, 1)))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CookieHeader::serialize([new CookiePair('a', '123')], new CookieHeaderLimits(4, 1, 1)))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CookieHeader::serialize([new CookiePair('a', '')], new CookieHeaderLimits(1, 1, 1)))->toThrow(InvalidArgumentException::class);
});

it('stops consuming a pair iterable as soon as the output cannot fit', function (): void {
    $pairs = (static function (): Generator {
        yield new CookiePair('a', '1');
        yield new CookiePair('b', '2');
        throw new LogicException('A bounded serializer must not consume a third pair.');
    })();
    expect(fn () => CookieHeader::serialize($pairs, new CookieHeaderLimits(100, 1, 1)))
        ->toThrow(InvalidArgumentException::class);
});

it('enforces aggregate pair counts across physical fields without counting empty fields as pairs', function (): void {
    $fields = ['a=1;b=2', ' ', 'c=3'];
    $limits = new CookieHeaderLimits(11, 3, 3);
    expect(CookieHeader::serialize(CookieHeader::parseFromHeaders($fields, $limits)))->toBe('a=1; b=2; c=3')
        ->and(CookieHeader::uniqueFromHeaders($fields, 'c', $limits)?->value)->toBe('3');
    expect(fn () => CookieHeader::parseFromHeaders($fields, new CookieHeaderLimits(11, 2, 3)))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => CookieHeader::parse('a=1;' . str_repeat(';', 10000), new CookieHeaderLimits(20000, 2, 1)))
        ->toThrow(InvalidArgumentException::class);
});

it('checks output limits while editing both request representations', function (): void {
    $out = new Request('GET', '/', ['Cookie' => 'a=1']);
    expect(fn () => RequestCookies::set($out, new CookiePair('b', ''), new CookieHeaderLimits(6, 2, 1)))
        ->toThrow(InvalidArgumentException::class);
    expect(RequestCookies::set($out, new CookiePair('b', ''), new CookieHeaderLimits(7, 2, 1))->getHeader('Cookie'))->toBe(['a=1; b=']);

    $in = (new ServerRequest('GET', '/'))->withHeader('Cookie', 'x=old')->withCookieParams(['x' => 'stale']);
    expect(fn () => ServerRequestCookies::set($in, 'x', str_repeat(' ', 10000), new CookieHeaderLimits(5, 1, 1)))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => ServerRequestCookies::set($in, 'x', '  ', new CookieHeaderLimits(7, 1, 1)))
        ->toThrow(InvalidArgumentException::class);
    expect(ServerRequestCookies::set($in, 'x', '  ', new CookieHeaderLimits(8, 1, 1))->getHeader('Cookie'))->toBe(['x=%20%20'])
        ->and($in->getCookieParams())->toBe(['x' => 'stale']);
    expect(ServerRequestCookies::set($in, 'x', 'abc', new CookieHeaderLimits(5, 1, 1))->getHeader('Cookie'))->toBe(['x=abc']);
    expect(fn () => ServerRequestCookies::set($in, 'x', 'abcd', new CookieHeaderLimits(5, 1, 1)))
        ->toThrow(InvalidArgumentException::class);
    // Parsed-only edits remain independent of raw header budgets.
    expect(ServerRequestCookies::set($in->withoutHeader('Cookie'), 'x', 'long', new CookieHeaderLimits(1, 1, 1))->getCookieParams())->toBe(['x' => 'long']);
});
