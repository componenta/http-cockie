<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie;

use Componenta\Http\Cookie\Internal\Grammar;
use SensitiveParameter;

final readonly class CookiePair
{
    /** The value is the wire representation, not an automatically decoded value. */
    public function __construct(
        public string $name,
        #[SensitiveParameter] public string $value,
    ) {
        Grammar::name($name);
        Grammar::wireValue($value);
    }

    public static function fromValue(string $name, #[SensitiveParameter] string $value): self
    {
        return new self($name, rawurlencode($value));
    }

    public static function parse(#[SensitiveParameter] string $pair): self
    {
        [$name, $value] = Grammar::splitPair($pair);
        return new self($name, $value);
    }

    /** Explicit percent decoding; '+' and surrounding quotes remain literal. */
    public function decodedValue(): string
    {
        return rawurldecode($this->value);
    }

    public function toHeader(): string
    {
        return $this->name . '=' . $this->value;
    }

    /** @return array{name: string, value: string} */
    public function __debugInfo(): array
    {
        return ['name' => $this->name, 'value' => '[redacted]'];
    }
}
