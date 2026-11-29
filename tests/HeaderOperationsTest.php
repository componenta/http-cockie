<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookiePair;
use Componenta\Http\Cookie\SetCookieHeaders;

it('finds and removes explicit response scopes without changing unrelated bytes', function (): void {
    $definition = new CookieDefinition('sid', '/app', '.example.com');
    $matching = 'sid=one; Domain=EXAMPLE.com; Path=/app; Future=attribute';
    $other = ['sid=other; Domain=example.com; Path=/', 'sid=implicit; Domain=example.com', 'broken'];
    $fields = [$matching, ...$other];
    expect(SetCookieHeaders::matching($fields, $definition))->toBe([$matching])
        ->and(SetCookieHeaders::remove($fields, $definition))->toBe($other)
        ->and(SetCookieHeaders::replace($fields, $definition->expire()))->toBe([...$other, $definition->expire()->toHeader()]);
});

it('replaces only one explicit exclusive cookie name and preserves unrelated fields', function (): void {
    $cookie = (new CookieDefinition('__Host-sid'))->create('new');
    $other = 'other=old; Path=/; Future=x';
    expect(SetCookieHeaders::replaceExclusive(['__Host-sid=a; Path=/', $other, '__Host-sid=b; Path=/'], $cookie))
        ->toBe([$other, $cookie->toHeader()]);
});

it('rejects conflicting or ambiguous fields in exclusive responses', function (string $field): void {
    $cookie = (new CookieDefinition('__Host-sid'))->expire();
    expect(fn () => SetCookieHeaders::replaceExclusive([$field], $cookie))->toThrow(InvalidArgumentException::class);
})->with([
    '__Host-sid=x',
    '__Host-sid=x; Path=/other',
    '__Host-sid=x; Path=/; Partitioned',
    '__Host-sid=x; Path=/; Domain=example.com',
    '__Host-sid=x; Path=/; Path=/other',
    'other=x, __Host-sid=y',
    'invalid',
]);

it('edits request pairs explicitly without collapsing unrelated duplicate names', function (): void {
    $pairs = CookieHeader::parse('a=1; b=2; b=3; a=4; A=5');
    expect(CookieHeader::serialize(CookieHeader::remove($pairs, 'a')))->toBe('b=2; b=3; A=5')
        ->and(CookieHeader::serialize(CookieHeader::replace($pairs, CookiePair::fromValue('a', 'new value'))))
        ->toBe('b=2; b=3; A=5; a=new%20value');
});


it('validates unique response names independently of explicit scope and case', function (): void {
    SetCookieHeaders::assertUniqueNames(['a=x; Path=/', 'A=y; Path=/other', '0=zero', '00=other']);
    SetCookieHeaders::assertUniqueNames([]);
    expect(fn () => SetCookieHeaders::assertUniqueNames(['a=x; Path=/', 'a=y; Path=/other']))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => SetCookieHeaders::assertUniqueNames(['a=x; Path=/', 'a=y; Path=/; Partitioned']))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => SetCookieHeaders::assertUniqueNames(['other=x, a=y']))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => SetCookieHeaders::assertUniqueNames(['a=x; Path=/; Path=/other']))
        ->toThrow(InvalidArgumentException::class);
});


it('keeps the unique response scope lookup contract in the transport-independent core', function (): void {
    $definition = new CookieDefinition('sid', '/app');
    $field = 'sid=old; Path=/app; Future=feature';
    $other = 'sid=other; Path=/';
    expect(SetCookieHeaders::unique([$other], $definition))->toBeNull()
        ->and(SetCookieHeaders::unique([$other, $field], $definition))->toBe($field)
        ->and(SetCookieHeaders::unique(['sid=x; Path=/app; Path=/'], $definition))->toBeNull();
    expect(fn () => SetCookieHeaders::unique([$field, $field], $definition))->toThrow(InvalidArgumentException::class);
    expect(fn () => SetCookieHeaders::unique(["other=x\r\nX-Bad: x", $field], $definition))->toThrow(InvalidArgumentException::class);
});
