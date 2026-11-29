<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Componenta\Http\Cookie\CookieDefinition;

$session = new CookieDefinition('__Host-probe');
$secondary = new CookieDefinition('__Host-secondary');
$safe = new CookieDefinition('__Host-safe');
$boundary = new CookieDefinition('__Host-edge');

try {
    $boundary->createRaw(str_repeat('a', 4097 - strlen($boundary->name)));
    throw new LogicException('An oversized outgoing cookie was accepted.');
} catch (InvalidArgumentException) {
    // Expected: the server-side profile has a 4096-byte name/value limit.
}

echo json_encode([
    '/issue' => [
        $session->create('a+b %')->toHeader(),
        $secondary->create('keep')->toHeader(),
    ],
    '/expire' => [$session->expire()->toHeader()],
    '/safe' => [$safe->createRaw(str_repeat('a', 3500 - strlen($safe->name)))->toHeader()],
    '/boundary' => [$boundary->createRaw(str_repeat('a', 4096 - strlen($boundary->name)))->toHeader()],
], JSON_THROW_ON_ERROR), PHP_EOL;
