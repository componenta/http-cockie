<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookieHeaderLimits;
use Componenta\Http\Cookie\Psr7\ServerRequestCookies;
use Nyholm\Psr7\ServerRequest;

// Run in a fresh CLI process with memory_limit=24M. Splitting 1 MiB of
// delimiters would allocate more than that budget even before validation.
try {
    CookieHeader::parse(str_repeat(';', 1048576), new CookieHeaderLimits(2097152, 256, 1));
    throw new LogicException('The pair limit was not enforced.');
} catch (InvalidArgumentException) {
    // Expected.
}

// An 8 MiB logical value cannot fit a 16 KiB Cookie field. Percent
// encoding it first could alone allocate 24 MiB.
$request = (new ServerRequest('GET', '/'))->withHeader('Cookie', 'sid=old');
try {
    ServerRequestCookies::set($request, 'sid', str_repeat(' ', 8388608), new CookieHeaderLimits());
    throw new LogicException('The output limit was not enforced.');
} catch (InvalidArgumentException) {
    // Expected.
}

echo "Bounded Cookie memory checks passed.\n";
