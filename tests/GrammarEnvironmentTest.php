<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookieHeaderLimits;
use Componenta\Http\Cookie\CookiePair;
use Componenta\Http\Cookie\SetCookieHeaders;

it('keeps the cookie grammar independent of restrictive PCRE limits', function (): void {
    $backtrack = ini_set('pcre.backtrack_limit', '1');
    $recursion = ini_set('pcre.recursion_limit', '1');
    try {
        $definition = new CookieDefinition('sid', '/app,archive', '.EXAMPLE.TEST');
        $cookie = $definition->createRaw('""', expiresAt: 0);
        $field = $cookie->toHeader();
        $pairs = CookieHeader::parseFromHeaders(['sid=abc', 'quoted=""'], new CookieHeaderLimits());
        $lookup = CookieHeader::unique('sid=abc', 'sid')?->value;
        $matching = SetCookieHeaders::matching([$field], $definition);
        $replacement = SetCookieHeaders::replaceExclusive([$field, 'other=keep'], $definition->create('new'));
        $invalid = [
            fn () => new CookiePair('bad name', 'abc'),
            fn () => new CookiePair('sid', '"broken'),
            fn () => new CookieDefinition('sid', '/app, other =x'),
            fn () => new CookieDefinition('sid', domain: '-example.test'),
            fn () => CookieHeader::parse("sid=abc\x00"),
            fn () => SetCookieHeaders::assertUniqueNames(['sid=abc; Path=/, other=x']),
        ];
        $rejected = 0;
        foreach ($invalid as $operation) {
            try {
                $operation();
            } catch (InvalidArgumentException) {
                ++$rejected;
            }
        }
    } finally {
        if ($backtrack !== false) {
            ini_set('pcre.backtrack_limit', $backtrack);
        }
        if ($recursion !== false) {
            ini_set('pcre.recursion_limit', $recursion);
        }
    }

    expect($definition->domain)->toBe('example.test')
        ->and($field)->toBe('sid=""; Path=/app,archive; Domain=example.test; SameSite=Lax; Secure; HttpOnly; Expires=Thu, 01 Jan 1970 00:00:00 GMT')
        ->and(CookieHeader::serialize($pairs))->toBe('sid=abc; quoted=""')
        ->and($lookup)->toBe('abc')
        ->and($matching)->toBe([$field])
        ->and($replacement)->toBe(['other=keep', 'sid=new; Path=/app,archive; Domain=example.test; SameSite=Lax; Secure; HttpOnly'])
        ->and($rejected)->toBe(count($invalid));
});

it('agrees with the RFC byte grammar for generated names and wire values', function (): void {
    $random = new Random\Randomizer(new Random\Engine\Mt19937(20261129));
    $alphabet = "abcXYZ019!#$%&'*+-.^_`|~ /\t,=;\"\\";
    $accepts = static function (callable $operation): bool {
        try {
            $operation();
            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    };

    for ($i = 0; $i < 512; ++$i) {
        $sample = '';
        for ($remaining = $random->getInt(0, 64); $remaining > 0; --$remaining) {
            $sample .= $alphabet[$random->getInt(0, strlen($alphabet) - 1)];
        }
        foreach ([$sample, $random->getBytes($random->getInt(1, 64)), '"' . $sample . '"'] as $candidate) {
            $nameValid = preg_match("/\A[!#$%&'*+.^_\x60|~0-9A-Za-z-]+\z/D", $candidate) === 1;
            $valueValid = preg_match('/\A(?:[\x21\x23-\x2B\x2D-\x3A\x3C-\x5B\x5D-\x7E]*|"[\x21\x23-\x2B\x2D-\x3A\x3C-\x5B\x5D-\x7E]*")\z/D', $candidate) === 1;
            expect($accepts(fn () => new CookiePair($candidate, 'x')))->toBe($nameValid)
                ->and($accepts(fn () => new CookiePair('sid', $candidate)))->toBe($valueValid);
        }
    }
});
