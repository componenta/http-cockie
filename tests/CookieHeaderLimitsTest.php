<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookieHeaderLimits;
use Componenta\Http\Cookie\CookiePair;

it('preserves all pairs across physical fields in wire order', function (): void {
    $pairs = CookieHeader::parseFromHeaders(['x=1', 'x=2; X=3', 'empty=']);
    expect(CookieHeader::serialize($pairs))->toBe('x=1; x=2; X=3; empty=')
        ->and(count($pairs))->toBe(4);
});

it('enforces optional aggregate request limits exactly', function (): void {
    $limits = new CookieHeaderLimits(maxBytes: 6, maxPairs: 2, maxFields: 2);
    expect(CookieHeader::uniqueFromHeaders(['a=1', 'b=2'], 'a', $limits)?->value)->toBe('1');
    expect(fn () => CookieHeader::uniqueFromHeaders(['a=1', 'b=22'], 'a', $limits))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => CookieHeader::parseFromHeaders(['a=1', '', ''], $limits))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => CookieHeader::parse('a=1;b=2', new CookieHeaderLimits(maxPairs: 1)))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => new CookieHeaderLimits(maxPairs: 0))->toThrow(InvalidArgumentException::class);
});

it('keeps strict single lookup equivalent to complete parsing', function (): void {
    foreach (['', 'a=', 'a=one; A=two', 'b=1; a=%25; c=x=y', 'a="quoted"'] as $wire) {
        $matches = array_values(array_filter(CookieHeader::parse($wire), fn (CookiePair $p) => $p->name === 'a'));
        expect(CookieHeader::unique($wire, 'a')?->value)->toBe($matches[0]->value ?? null);
    }
    foreach (['a=1; b=bad value', 'a=1; a=2', 'a=1; broken', 'a=1;'] as $wire) {
        expect(fn () => CookieHeader::unique($wire, 'a'))->toThrow(InvalidArgumentException::class);
    }
});

it('round-trips all byte values through explicit percent encoding', function (): void {
    $value = implode('', array_map(chr(...), range(0, 255)));
    $pair = CookiePair::fromValue('all', $value);
    expect(CookieHeader::unique($pair->toHeader(), 'all')?->decodedValue())->toBe($value);
});
