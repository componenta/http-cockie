<?php

declare(strict_types=1);

use Componenta\Http\Cookie\Cookie;
use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\CookieHeaderLimits;
use Componenta\Http\Cookie\CookiePair;
use Componenta\Http\Cookie\SameSite;

/** Build a native PHP object record without running the class constructor. */
function serializedCookieRecord(string $class, array $properties): string
{
    $record = serialize((object) $properties);
    $prefix = 'O:8:"stdClass":';

    return 'O:' . strlen($class) . ':"' . $class . '":' . substr($record, strlen($prefix));
}

it('round-trips valid cookie values through trusted PHP serialization', function (): void {
    $definition = new CookieDefinition('sid', '/app', '.EXAMPLE.TEST', sameSite: SameSite::Strict, partitioned: true);
    $restored = unserialize(serialize($definition));
    expect($restored)->toBeInstanceOf(CookieDefinition::class)
        ->and($restored->toArray())->toBe($definition->toArray());
    $minimal = new CookieDefinition('plain', null, null, false, false, null);
    expect(unserialize(serialize($minimal))->toArray())->toBe($minimal->toArray());
    expect(unserialize(serialize($minimal->create('x')))->toHeader())->toBe('plain=x');

    $cookie = $definition->createForLifetime('a +%', 60, 0);
    expect(unserialize(serialize($cookie))->toHeader())->toBe(
        'sid=a%20%2B%25; Path=/app; Domain=example.test; SameSite=Strict; Secure; HttpOnly; Partitioned; Expires=Thu, 01 Jan 1970 00:01:00 GMT; Max-Age=60'
    );
    expect(unserialize(serialize(CookiePair::fromValue('a', '+ %')))->decodedValue())->toBe('+ %');
    $limits = unserialize(serialize(new CookieHeaderLimits(123, 5, 2)));
    expect([$limits->maxBytes, $limits->maxPairs, $limits->maxFields])->toBe([123, 5, 2]);
});

it('rejects malformed native cookie-pair records rather than bypassing validation', function (array $properties): void {
    expect(fn () => unserialize(serializedCookieRecord(CookiePair::class, $properties)))
        ->toThrow(InvalidArgumentException::class);
})->with([
    [['name' => "x\r\nInjected", 'value' => 'a']],
    [['name' => 'x', 'value' => "a\r\nInjected: yes"]],
    [['name' => 'x']],
    [['name' => 'x', 'value' => 123]],
    [['name' => 'x', 'value' => 'a', 'extra' => true]],
]);

it('rejects malformed native definition records using the same constructor policy', function (array $changes): void {
    $properties = get_object_vars(new CookieDefinition('__Host-sid'));
    $properties = array_replace($properties, $changes);
    expect(fn () => unserialize(serializedCookieRecord(CookieDefinition::class, $properties)))
        ->toThrow(InvalidArgumentException::class);
})->with([
    [['path' => '/other']],
    [['domain' => 'example.test']],
    [['secure' => false]],
    [['sameSite' => 'Lax']],
    [['name' => 'bad name']],
    [['path' => 123]],
    [['domain' => false]],
    [['httpOnly' => 'true']],
    [['partitioned' => 0]],
    [['extra' => true]],
]);

it('rejects native cookies with invalid wire values or timestamps', function (array $changes): void {
    $properties = get_object_vars((new CookieDefinition('sid'))->create('old'));
    expect(fn () => unserialize(serializedCookieRecord(Cookie::class, array_replace($properties, $changes))))
        ->toThrow(InvalidArgumentException::class);
})->with([
    [['value' => "x\r\nInjected: yes"]],
    [['value' => str_repeat('a', 4094)]],
    [['expiresAt' => 253402300800]],
    [['maxAge' => -1]],
    [['maxAge' => '10']],
    [['definition' => null]],
]);

it('rejects native limit records that bypassed the positive-limit constructor', function (array $changes): void {
    $properties = get_object_vars(new CookieHeaderLimits());
    expect(fn () => unserialize(serializedCookieRecord(CookieHeaderLimits::class, array_replace($properties, $changes))))
        ->toThrow(InvalidArgumentException::class);
})->with([
    [['maxBytes' => 0]],
    [['maxPairs' => -1]],
    [['maxFields' => 0]],
    [['maxBytes' => '123']],
]);


it('rejects missing fields even when an unrelated key keeps the serialized field count unchanged', function (): void {
    $records = [
        [CookieDefinition::class, get_object_vars(new CookieDefinition('sid')), ['name', 'domain', 'path', 'sameSite', 'secure', 'httpOnly', 'partitioned']],
        [Cookie::class, get_object_vars((new CookieDefinition('sid'))->create('value')), ['definition', 'value', 'expiresAt', 'maxAge']],
        [CookiePair::class, ['name' => 'sid', 'value' => 'value'], ['name', 'value']],
        [CookieHeaderLimits::class, get_object_vars(new CookieHeaderLimits()), ['maxBytes', 'maxPairs', 'maxFields']],
    ];
    foreach ($records as [$class, $record, $keys]) {
        foreach ($keys as $key) {
            $broken = $record;
            unset($broken[$key]);
            $broken['unknown'] = null;
            expect(fn () => unserialize(serializedCookieRecord($class, $broken)))->toThrow(InvalidArgumentException::class);
        }
    }
});

it('rejects unsafe control characters in unknown response attributes when reserving a name', function (): void {
    expect(fn () => \Componenta\Http\Cookie\SetCookieHeaders::assertNameAbsent(["other=x; Path=/; Extension=a\r\nInjected: yes"], 'sid'))
        ->toThrow(InvalidArgumentException::class);
});
