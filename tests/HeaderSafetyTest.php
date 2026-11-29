<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\SetCookieHeaders;

it('finds a cookie across individual HTTP fields without treating names case insensitively', function (): void {
    expect(CookieHeader::uniqueFromHeaders(['a=one', 'SID=other; sid=abc%2Bdef'], 'sid')?->decodedValue())
        ->toBe('abc+def')
        ->and(CookieHeader::uniqueFromHeaders(['a=1', 'b=2'], 'sid'))->toBeNull()
        ->and(CookieHeader::uniqueFromHeaders([], 'sid'))->toBeNull();
});

it('rejects duplicates even when split into physical fields or separated by other cookies', function (array $headers): void {
    expect(fn () => CookieHeader::uniqueFromHeaders($headers, 'sid'))->toThrow(InvalidArgumentException::class);
})->with([
    [['sid=a', 'sid=b']],
    [['sid=a; other=x', 'another=y; sid=a']],
    [['sid=a; sid=b']],
    [['sid=a', 'malformed']],
    [['sid=a, sid=b']],
    [["sid=a\r\nX: y"]],
]);

it('never returns existing header field values containing control characters', function (string $header): void {
    $cookie = (new CookieDefinition('sid'))->create('new');
    expect(fn () => SetCookieHeaders::replace([$header], $cookie))->toThrow(InvalidArgumentException::class);
})->with(["other=x\r\nX-Evil: yes", "sid=x\n; Path=/", "a=\0", "a=\x7f", "a=\x0b"]);

it('preserves safe malformed fields without losing unrelated valid cookies', function (): void {
    $cookie = (new CookieDefinition('sid'))->create('new');
    $fields = ['bad', 'other=x; Path=/', 'sid=old; Path=/'];
    expect(SetCookieHeaders::replace($fields, $cookie))->toBe(['bad', 'other=x; Path=/', $cookie->toHeader()]);
});
