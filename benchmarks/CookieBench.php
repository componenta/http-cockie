<?php

declare(strict_types=1);

namespace Componenta\Http\Cookie\Benchmarks;

use Componenta\Http\Cookie\Cookie;
use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\CookieHeader;
use Componenta\Http\Cookie\CookieHeaderLimits;
use Componenta\Http\Cookie\CookiePair;
use Componenta\Http\Cookie\SetCookieHeaders;
use PhpBench\Attributes as Bench;

#[Bench\BeforeMethods('setUp')]
#[Bench\Iterations(5)]
#[Bench\Revs(1000)]
final class CookieBench
{
    private CookieDefinition $definition;
    private Cookie $cookie;
    private string $short;
    private string $long;
    /** @var list<string> */
    private array $fields;
    private CookieHeaderLimits $limits;

    public function setUp(): void
    {
        $this->definition = new CookieDefinition('__Host-sid');
        $this->cookie = $this->definition->createForLifetime(str_repeat('a', 64), 3600, 1_800_000_000);
        $this->short = 'other=x; __Host-sid=' . str_repeat('a', 64);
        $parts = ['__Host-sid=' . str_repeat('a', 64)];
        $this->fields = ['__Host-sid=old; Path=/; Secure; HttpOnly'];
        for ($i = 0; $i < 64; ++$i) {
            $parts[] = 'c' . $i . '=' . str_repeat('a', 48);
            $this->fields[] = 'c' . $i . '=other; Path=/; HttpOnly';
        }
        $this->long = implode('; ', $parts);
        $this->limits = new CookieHeaderLimits();
    }

    public function benchDefinitionReuse(): void
    {
        $this->definition->create('abc');
    }

    public function benchDefinitionCreation(): void
    {
        (new CookieDefinition('__Host-sid'))->create('abc');
    }

    public function benchSerialize(): void
    {
        $this->cookie->toHeader();
    }

    public function benchShortLookup(): void
    {
        CookieHeader::unique($this->short, '__Host-sid', $this->limits);
    }

    public function benchLongLookup(): void
    {
        CookieHeader::unique($this->long, '__Host-sid', $this->limits);
    }

    /** Reference implementation: allocate every pair before unique lookup. */
    public function benchLongFullParseLookup(): void
    {
        $found = null;
        foreach (CookieHeader::parse($this->long, $this->limits) as $pair) {
            if ($pair->name !== '__Host-sid') {
                continue;
            }
            if ($found !== null) {
                throw new \InvalidArgumentException('Duplicate cookie name.');
            }
            $found = $pair;
        }
        if (!$found instanceof CookiePair) {
            throw new \RuntimeException('Missing benchmark credential.');
        }
    }

    public function benchScopedReplace(): void
    {
        SetCookieHeaders::replace($this->fields, $this->cookie);
    }

    public function benchExclusiveReplace(): void
    {
        SetCookieHeaders::replaceExclusive($this->fields, $this->cookie);
    }
}
