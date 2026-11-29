<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\SameSite;

it('constructs definitions from explicit configuration without ambient host state', function (): void {
    $definition = CookieDefinition::fromArray(['name' => 'sid']);
    expect($definition->toArray())->toBe([
        'name' => 'sid', 'path' => '/', 'domain' => null,
        'secure' => true, 'httpOnly' => true, 'sameSite' => 'Lax', 'partitioned' => false,
    ]);
    $custom = CookieDefinition::fromArray([
        'name' => 'sid', 'path' => '/app', 'domain' => '.EXAMPLE.COM',
        'sameSite' => 'none', 'httpOnly' => false, 'partitioned' => true,
    ]);
    expect(CookieDefinition::fromArray($custom->toArray())->toArray())->toBe($custom->toArray())
        ->and($custom->create('a')->toHeader())->toContain('Path=/app')
        ->and($custom->domain)->toBe('example.com');
    expect(CookieDefinition::fromArray(['name' => 'a', 'path' => null, 'sameSite' => null])->toArray()['sameSite'])->toBeNull()
        ->and(CookieDefinition::fromArray(['name' => 'a', 'sameSite' => SameSite::Strict])->sameSite)->toBe(SameSite::Strict);
});

it('rejects missing, unknown, mistyped or unsafe cookie configuration', function (array $params): void {
    expect(fn () => CookieDefinition::fromArray($params))->toThrow(InvalidArgumentException::class);
})->with([
    [[]], [['name' => 1]], [['name' => 'x', 'secure' => 'false']],
    [['name' => 'x', 'httpOnly' => null]], [['name' => 'x', 'path' => 12]],
    [['name' => 'x', 'domain' => false]], [['name' => 'x', 'unknown' => true]],
    [['name' => 'x', 'sameSite' => 0]], [['name' => 'x', 'sameSite' => 'typo']],
    [['name' => '__Host-x', 'domain' => 'example.com']],
]);
