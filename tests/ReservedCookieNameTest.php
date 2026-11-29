<?php

declare(strict_types=1);

use Componenta\Http\Cookie\SetCookieHeaders;
use Componenta\Http\Cookie\Psr7\ResponseCookies;
use Nyholm\Psr7\Response;

it('allows unrelated scoped cookie fields without rewriting the response', function (): void {
    $fields = ['other=x; Path=/', 'other=y; Path=/app', 'SID=x; Path=/; Future=keep'];
    $response = new Response(204, ['Set-Cookie' => $fields]);
    SetCookieHeaders::assertNameAbsent([], 'sid');
    SetCookieHeaders::assertNameAbsent($fields, 'sid');
    ResponseCookies::assertNameAbsent($response, 'sid');

    expect($response->getHeader('Set-Cookie'))->toBe($fields)
        ->and($response->getStatusCode())->toBe(204);
});

it('rejects the reserved cookie name at every explicit scope', function (string $header): void {
    $fields = ['other=x; Path=/', $header];
    expect(fn () => SetCookieHeaders::assertNameAbsent($fields, 'sid'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => ResponseCookies::assertNameAbsent(new Response(200, ['Set-Cookie' => $fields]), 'sid'))->toThrow(InvalidArgumentException::class);
})->with([
    'sid=old',
    'sid=old; Path=/',
    'sid=old; Path=/app; Domain=example.test',
    'sid=old; Path=/; Partitioned',
    "sid \t= old; PATH=/",
]);

it('fails closed when the absence of a reserved name cannot be established', function (string $header): void {
    expect(fn () => SetCookieHeaders::assertNameAbsent([$header], 'sid'))->toThrow(InvalidArgumentException::class);
})->with([
    'broken',
    'other=x, sid=y',
    'other=x; Path=/; Path=/other',
    "other=x\r\nX-Injected: yes",
]);

it('rejects an invalid reserved name and invalid field member types', function (): void {
    expect(fn () => SetCookieHeaders::assertNameAbsent([], 'bad name'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => SetCookieHeaders::assertNameAbsent([null], 'sid'))->toThrow(InvalidArgumentException::class);
});
