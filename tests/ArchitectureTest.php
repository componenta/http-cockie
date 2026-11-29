<?php

declare(strict_types=1);

use Componenta\Http\Cookie\Cookie;
use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookieHeaderLimits;
use Componenta\Http\Cookie\CookiePair;
use Componenta\Http\Cookie\SameSite;
use Componenta\Http\Cookie\SetCookieHeaders;

arch('library code declares strict types')
    ->expect('Componenta\Http\Cookie')
    ->toUseStrictTypes();

arch('public cookie values remain immutable')
    ->expect([Cookie::class, CookieDefinition::class, CookiePair::class, CookieHeaderLimits::class])
    ->toBeFinal()
    ->toBeReadonly();

arch('the core remains independent of HTTP message adapters')
    ->expect([
        Cookie::class, CookieDefinition::class, CookieHeader::class,
        CookieHeaderLimits::class, CookiePair::class, SameSite::class,
        SetCookieHeaders::class, 'Componenta\Http\Cookie\Internal',
    ])
    ->not->toUse(['Psr\Http\Message', 'Componenta\Http\Cookie\Psr7']);

arch('no cookie code performs ambient header emission or debugging')
    ->expect('Componenta\Http\Cookie')
    ->not->toUse(['header', 'header_remove', 'setcookie', 'setrawcookie', 'var_dump', 'print_r', 'die', 'exit']);
