<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\SetCookieHeaders;

it('classifies scope fields with OWS and BWS without losing unrelated raw fields', function (): void {
    $definition = new CookieDefinition('sid', '/app', 'example.test', partitioned: true);
    $field = " \tsid\t= old\t; \tDOMAIN \t= .EXAMPLE.TEST\t ; Extension=abc; \tPath\t=\t/app \t; Partitioned \t;";
    $other = 'other=x; Future=preserved';
    $new = $definition->create('new');
    expect(SetCookieHeaders::matching([$other, $field], $definition))->toBe([$field])
        ->and(SetCookieHeaders::replace([$other, $field], $new))->toBe([$other, $new->toHeader()])
        ->and(SetCookieHeaders::replaceExclusive([$other, $field], $new))->toBe([$other, $new->toHeader()])
        ->and(SetCookieHeaders::remove([$other, $field], $definition))->toBe([$other]);
});

it('continues scanning after commas that cannot start a folded cookie pair', function (string $path): void {
    expect(fn () => new CookieDefinition('sid', $path))->toThrow(InvalidArgumentException::class);
    $field = 'sid=old; Path=' . $path;
    $definition = new CookieDefinition('sid');
    expect(fn () => SetCookieHeaders::replaceExclusive([$field], $definition->create('new')))
        ->toThrow(InvalidArgumentException::class);
})->with(['/a,,x=1', '/a, , b = 2', '/a,=invalid, c=3', '/a,?other, d=4']);

it('preserves non-folded commas and final commas in explicit paths', function (string $path): void {
    $definition = new CookieDefinition('sid', $path);
    $field = $definition->create('old')->toHeader();
    $new = $definition->create('new')->toHeader();
    expect(SetCookieHeaders::matching([$field], $definition))->toBe([$field])
        ->and(SetCookieHeaders::replaceExclusive([$field], $definition->create('new')))->toBe([$new]);
})->with(['/a,', '/a,,', '/a,=b', '/a, b/c=d', '/a, b,c']);

it('enforces the path and field-value byte restrictions independently', function (): void {
    $definition = new CookieDefinition('sid');
    for ($byte = 0; $byte <= 255; ++$byte) {
        $character = chr($byte);
        $path = '/a' . $character . 'b';
        if ($byte >= 32 && $byte <= 126 && $character !== ';') {
            expect((new CookieDefinition('sid', $path))->path)->toBe($path);
        } else {
            expect(fn () => new CookieDefinition('sid', $path))->toThrow(InvalidArgumentException::class);
        }

        $field = 'sid=old; Extension=a' . $character . 'b; Path=/';
        if (($byte < 32 && $byte !== 9) || $byte === 127) {
            expect(fn () => SetCookieHeaders::matching([$field], $definition))->toThrow(InvalidArgumentException::class);
        } else {
            expect(SetCookieHeaders::matching([$field], $definition))->toBe([$field]);
        }
    }
});
