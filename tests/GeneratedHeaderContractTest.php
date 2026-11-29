<?php

declare(strict_types=1);

use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookieHeaderLimits;

it('consumes and validates later fields even after detecting a duplicate name', function (): void {
    $visited = 0;
    $fields = (static function () use (&$visited): Generator {
        foreach (['sid=first', 'sid=second', 'other=valid'] as $field) {
            ++$visited;
            yield $field;
        }
    })();

    expect(fn () => CookieHeader::uniqueFromHeaders($fields, 'sid'))->toThrow(InvalidArgumentException::class)
        ->and($visited)->toBe(3);
});

it('preserves ordered pairs and unique lookup across generated physical field partitions', function (): void {
    $random = new Random\Randomizer(new Random\Engine\Mt19937(20261130));
    $limits = new CookieHeaderLimits();
    for ($case = 0; $case < 128; ++$case) {
        $expected = [];
        $fields = [];
        $current = [];
        $matches = [];
        $total = $random->getInt(1, 32);
        for ($i = 0; $i < $total; ++$i) {
            $name = ['sid', 'SID', 'other', '0'][$random->getInt(0, 3)];
            $value = $random->getInt(0, 3) === 0 ? '' : rawurlencode($random->getBytes($random->getInt(1, 8)));
            $expected[] = $name . '=' . $value;
            if ($name === 'sid') {
                $matches[] = $value;
            }
            $current[] = $name . " \t= \t" . $value;
            if ($random->getInt(0, 1) === 0 || $i === $total - 1) {
                $fields[] = implode(';', $current);
                $current = [];
            }
        }

        expect(CookieHeader::serialize(CookieHeader::parseFromHeaders($fields, $limits)))
            ->toBe(implode('; ', $expected));
        if (count($matches) > 1) {
            expect(fn () => CookieHeader::uniqueFromHeaders($fields, 'sid', $limits))
                ->toThrow(InvalidArgumentException::class);
        } else {
            $found = CookieHeader::uniqueFromHeaders($fields, 'sid', $limits);
            expect($found?->value)->toBe($matches[0] ?? null);
        }
    }
});

it('rejects a malformed trailing pair irrespective of a preceding unique or repeated credential', function (): void {
    foreach (['sid=valid', 'sid=first; sid=second'] as $prefix) {
        $fields = [$prefix, 'unrelated=valid', 'broken'];
        expect(fn () => CookieHeader::uniqueFromHeaders($fields, 'sid'))
            ->toThrow(InvalidArgumentException::class)
            ->and(fn () => CookieHeader::parseFromHeaders($fields))
            ->toThrow(InvalidArgumentException::class);
    }
});
