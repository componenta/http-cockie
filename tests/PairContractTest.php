<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookiePair;
use Componenta\Http\Cookie\Psr7\RequestCookies;
use Componenta\Http\Cookie\Psr7\ServerRequestCookies;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\ServerRequest;

it('uses one OWS and BWS policy for individual pairs and complete headers', function (): void {
    $field = " \t sid \t= \tvalue\t ";
    $pair = CookiePair::parse($field);
    expect($pair->name)->toBe('sid')
        ->and($pair->value)->toBe('value')
        ->and(CookieHeader::parse($field)[0]->toHeader())->toBe($pair->toHeader())
        ->and(CookieHeader::unique($field, 'sid')?->toHeader())->toBe($pair->toHeader());
    expect(fn () => CookiePair::parse("\r sid=x"))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CookiePair::parse("sid=x\n"))->toThrow(InvalidArgumentException::class);
});

it('does not accept structurally similar objects instead of validated cookie pairs', function (): void {
    $unvalidated = new class {
        public string $name = 'other';
        public function toHeader(): string
        {
            return "other=x\r\nX-Injected: yes";
        }
    };

    foreach ([$unvalidated, null, 'other=x'] as $invalid) {
        expect(fn () => CookieHeader::serialize([$invalid]))->toThrow(InvalidArgumentException::class)
            ->and(fn () => CookieHeader::remove([$invalid], 'sid'))->toThrow(InvalidArgumentException::class)
            ->and(fn () => CookieHeader::replace([$invalid], new CookiePair('sid', 'x')))->toThrow(InvalidArgumentException::class);
    }
});

it('removes empty outgoing Cookie fields but retains explicit empty incoming source', function (): void {
    $outgoing = new Request('GET', '/', ['Cookie' => '']);
    expect(RequestCookies::remove($outgoing, 'sid')->hasHeader('Cookie'))->toBeFalse();
    $incoming = (new ServerRequest('GET', '/'))
        ->withHeader('Cookie', '')
        ->withCookieParams(['other' => 'stale']);
    $changed = ServerRequestCookies::remove($incoming, 'sid');
    expect($changed->hasHeader('Cookie'))->toBeTrue()
        ->and(ServerRequestCookies::get($changed, 'other'))->toBeNull();
});
