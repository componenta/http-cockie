<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookiePair;
use Random\Engine\Mt19937;
use Random\Randomizer;

it('round-trips deterministic arbitrary bytes and preserves unrelated duplicate pairs', function (): void {
    $random = new Randomizer(new Mt19937(20261129));
    for ($i = 0; $i < 256; ++$i) {
        $value = $random->getBytes($random->getInt(1, 256));
        $pair = CookiePair::fromValue('sid', $value);
        $header = CookieHeader::serialize([new CookiePair('other', 'a'), $pair, new CookiePair('other', 'b')]);
        expect(CookieHeader::unique($header, 'sid')?->decodedValue())->toBe($value);
        expect(CookieHeader::serialize(CookieHeader::parse($header)))->toBe($header);
    }
});

it('does not skip malformed pairs after finding a credential', function (): void {
    foreach (["\r", "\n", "\0", "\x7f", ',', ' ', '"', "\\"] as $invalid) {
        expect(fn () => CookieHeader::uniqueFromHeaders(['sid=valid', 'other=x' . $invalid . 'y'], 'sid'))
            ->toThrow(InvalidArgumentException::class);
    }
});
