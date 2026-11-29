<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookieHeaderLimits;
use Componenta\Http\Cookie\SetCookieHeaders;

it('rejects non-string physical Cookie fields as invalid header data without parsed fallback', function (mixed $field): void {
    $headers = ['sid=valid', $field];
    $limits = new CookieHeaderLimits();

    expect(fn () => CookieHeader::parseFromHeaders($headers))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CookieHeader::uniqueFromHeaders($headers, 'sid', $limits))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CookieHeader::readValue($headers, ['sid' => 'fallback'], 'sid'))->toThrow(InvalidArgumentException::class);
})->with([
    'null' => [null],
    'integer' => [1],
    'boolean' => [true],
    'array' => [['sid=x']],
    'stringable object' => [fn () => new class implements Stringable {
        public function __toString(): string { return 'other=x'; }
    }],
]);

it('rejects non-string Set-Cookie fields consistently in every operation', function (mixed $field): void {
    $definition = new CookieDefinition('sid');
    $cookie = $definition->create('new');
    $headers = ['other=x; Path=/', $field];

    expect(fn () => SetCookieHeaders::matching($headers, $definition))->toThrow(InvalidArgumentException::class)
        ->and(fn () => SetCookieHeaders::unique($headers, $definition))->toThrow(InvalidArgumentException::class)
        ->and(fn () => SetCookieHeaders::remove($headers, $definition))->toThrow(InvalidArgumentException::class)
        ->and(fn () => SetCookieHeaders::replace($headers, $cookie))->toThrow(InvalidArgumentException::class)
        ->and(fn () => SetCookieHeaders::replaceExclusive($headers, $cookie))->toThrow(InvalidArgumentException::class)
        ->and(fn () => SetCookieHeaders::assertUniqueNames($headers))->toThrow(InvalidArgumentException::class);
})->with([
    'null' => [null],
    'integer' => [1],
    'array' => [['other=x']],
    'boolean' => [false],
]);
