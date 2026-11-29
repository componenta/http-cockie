<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookiePair;
use Componenta\Http\Cookie\SetCookieHeaders;

it('accepts only SP and HTAB around the pair delimiter and serializes canonical syntax', function (): void {
    $fields = ["sid \t= \tvalue", "other\t =  \"quoted\"; empty = "];
    $pairs = CookieHeader::parseFromHeaders($fields);
    expect(CookieHeader::serialize($pairs))->toBe('sid=value; other="quoted"; empty=')
        ->and(CookieHeader::uniqueFromHeaders($fields, 'sid')?->value)->toBe('value')
        ->and(CookiePair::parse("name\t= \tvalue=tail")->toHeader())->toBe('name=value=tail');
    expect(fn () => CookieHeader::uniqueFromHeaders(["sid = a", "sid\t=b"], 'sid'))
        ->toThrow(InvalidArgumentException::class);
});

it('uses the same whitespace handling for response scope replacement', function (): void {
    $definition = new CookieDefinition('sid', '/app', 'example.test');
    $old = "sid \t= \told; PATH \t= /app; DOMAIN = .EXAMPLE.TEST";
    $other = 'other=keep; Path=/';
    expect(SetCookieHeaders::matching([$old], $definition))->toBe([$old])
        ->and(SetCookieHeaders::replaceExclusive([$old, $other], $definition->create('new')))
        ->toBe([$other, $definition->create('new')->toHeader()]);
});

it('never treats CR LF or NUL as delimiter whitespace', function (string $wire): void {
    expect(fn () => CookieHeader::parse($wire))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CookiePair::parse($wire))->toThrow(InvalidArgumentException::class);
})->with(["sid\r=x", "sid=\nx", "sid\0=x", "sid=\0x"]);
