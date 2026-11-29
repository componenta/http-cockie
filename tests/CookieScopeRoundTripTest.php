<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\SetCookieHeaders;

it('does not generate paths that the shared scope classifier must treat as ambiguous', function (string $path): void {
    expect(fn () => new CookieDefinition('sid', path: $path))->toThrow(InvalidArgumentException::class);
})->with(['/app,other=x', '/app, other =x', '/a,second_cookie=1']);

it('retains valid commas and equals in paths when not ambiguous and replaces its own fields', function (string $path): void {
    $definition = new CookieDefinition('sid', path: $path);
    $old = $definition->create('old');
    $new = $definition->create('new');
    expect(SetCookieHeaders::matching([$old->toHeader()], $definition))->toBe([$old->toHeader()])
        ->and(SetCookieHeaders::replace([$old->toHeader()], $new))->toBe([$new->toHeader()])
        ->and(SetCookieHeaders::replaceExclusive([$old->toHeader()], $new))->toBe([$new->toHeader()]);
})->with(['/a,b', '/a=b', '/a=b,c', '/a%2Cb=c', '/a,b/c=d', '/a, b']);

it('continues preserving a potentially folded field in scoped operations', function (): void {
    $definition = new CookieDefinition('sid', path: '/app');
    $folded = 'sid=old; Path=/app, other=x';
    $new = $definition->create('new');
    expect(SetCookieHeaders::replace([$folded], $new))->toBe([$folded, $new->toHeader()]);
    expect(fn () => SetCookieHeaders::replaceExclusive([$folded], $new))->toThrow(InvalidArgumentException::class);
});
