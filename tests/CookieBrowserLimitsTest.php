<?php

declare(strict_types=1);

use Componenta\Http\Cookie\Cookie;
use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\SetCookieHeaders;

it('bounds generated cookies by encoded name and value bytes rather than logical input bytes', function (): void {
    $definition = new CookieDefinition('id');
    $value = str_repeat('a', 4094);
    expect($definition->createRaw($value)->value)->toBe($value)
        ->and($definition->create(str_repeat(' ', 1364) . 'ab')->value)->toHaveLength(4094);
    expect(fn () => $definition->createRaw($value . 'a'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $definition->create(str_repeat(' ', 1365)))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Cookie($definition, $value . 'a'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new CookieDefinition(str_repeat('x', 4097)))->toThrow(InvalidArgumentException::class);
    $maxName = new CookieDefinition(str_repeat('x', 4096));
    expect($maxName->expire()->value)->toBe('');
    expect(fn () => $maxName->create('x'))->toThrow(InvalidArgumentException::class);
});

it('rejects paths that compliant modern user agents would ignore', function (): void {
    $path = '/' . str_repeat('x', 1023);
    $definition = new CookieDefinition('sid', path: $path);
    $cookie = $definition->create('value');
    expect(SetCookieHeaders::matching([$cookie->toHeader()], $definition))->toBe([$cookie->toHeader()]);
    expect(fn () => new CookieDefinition('sid', path: $path . 'x'))->toThrow(InvalidArgumentException::class);
});

it('does not impose outgoing browser size limits on the independent raw request parser', function (): void {
    $value = str_repeat('x', 4097);
    expect(CookieHeader::unique('id=' . $value, 'id')?->value)->toBe($value);
});


it('rejects oversized logical and raw input without changing exact valid boundaries', function (): void {
    $definition = new CookieDefinition('sid');
    $large = str_repeat('x', 1024 * 1024);
    expect(fn () => $definition->create($large))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $definition->createRaw($large))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new CookieDefinition($large))->toThrow(InvalidArgumentException::class)
        ->and($definition->create(str_repeat('a', 4093))->value)->toHaveLength(4093);
});
