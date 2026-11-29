<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie;

use InvalidArgumentException;

enum SameSite: string
{
    case Strict = 'Strict';
    case Lax = 'Lax';
    case None = 'None';

    public static function fromString(string $value): self
    {
        return match (strtolower($value)) {
            'strict' => self::Strict,
            'lax' => self::Lax,
            'none' => self::None,
            default => throw new InvalidArgumentException('Invalid SameSite value.'),
        };
    }
}
