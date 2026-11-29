<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookiePair;
use Componenta\Http\Cookie\SameSite;

it('validates the RFC 9110 token alphabet for every byte', function (): void {
    $alphabet = "!#$%&'*+-.^_\x60|~0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz";
    for ($byte = 0; $byte <= 255; ++$byte) {
        $character = chr($byte);
        if (str_contains($alphabet, $character)) {
            expect((new CookiePair($character, 'x'))->name)->toBe($character);
            expect((new CookieDefinition($character))->name)->toBe($character);
        } else {
            expect(fn () => new CookiePair($character, 'x'))->toThrow(InvalidArgumentException::class);
            expect(fn () => new CookieDefinition($character))->toThrow(InvalidArgumentException::class);
        }
    }
});

it('validates the RFC 6265 cookie-octet grammar for every byte in both quoted and unquoted values', function (): void {
    $definition = new CookieDefinition('test');
    for ($byte = 0; $byte <= 255; ++$byte) {
        $character = chr($byte);
        $valid = $byte >= 0x21 && $byte <= 0x7e
            && !in_array($character, ['"', ',', ';', '\\'], true);
        foreach ([$character, '"' . $character . '"'] as $wire) {
            if ($valid) {
                expect($definition->createRaw($wire)->value)->toBe($wire);
                expect((new CookiePair('test', $wire))->value)->toBe($wire);
            } else {
                expect(fn () => $definition->createRaw($wire))->toThrow(InvalidArgumentException::class);
                expect(fn () => new CookiePair('test', $wire))->toThrow(InvalidArgumentException::class);
            }
        }
    }
});

it('treats HTTP 2 and HTTP 3 cookie field splitting as semantically equivalent', function (): void {
    $canonical = 'a=one; a=two; A=three; b="four"; c=';
    $fields = ['a=one', 'a=two; A=three', 'b="four"', 'c='];
    expect(CookieHeader::serialize(CookieHeader::parseFromHeaders($fields)))->toBe($canonical)
        ->and(CookieHeader::serialize(CookieHeader::parse($canonical)))->toBe($canonical)
        ->and(CookieHeader::uniqueFromHeaders($fields, 'A')?->value)->toBe('three');
    expect(fn () => CookieHeader::uniqueFromHeaders($fields, 'a'))->toThrow(InvalidArgumentException::class);
});

it('emits each attribute once, with IMF-fixdate and canonical separators', function (): void {
    $definition = new CookieDefinition('sid', '/', 'example.test', true, true, SameSite::None, true);
    $header = $definition->createForLifetime('abc', 60, 0)->toHeader();
    expect($header)->toBe('sid=abc; Path=/; Domain=example.test; SameSite=None; Secure; HttpOnly; Partitioned; Expires=Thu, 01 Jan 1970 00:01:00 GMT; Max-Age=60');
    $attributes = array_map(
        static fn (string $part): string => strtolower(explode('=', $part, 2)[0]),
        array_slice(explode('; ', $header), 1),
    );
    expect(array_unique($attributes))->toBe($attributes);
});
