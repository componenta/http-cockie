# Componenta HTTP Cookie

Framework-independent HTTP cookies for 64-bit PHP 8.4+. No runtime dependencies, global state, PSR-7 or native SAPI calls.

```bash
composer require componenta/http-cookie
```

## Public API

| Type | Responsibility |
|---|---|
| `CookieDefinition` | Immutable name, path, domain, security flags and SameSite policy. Defaults: host-only, Path=/, Secure, HttpOnly, SameSite=Lax. |
| `Cookie` | Immutable outgoing cookie with explicit wire value and optional Expires/Max-Age; `toHeader(): string` returns one Set-Cookie field value. |
| `CookiePair` | Name and exact wire value. `fromValue()` encodes a logical value; `decodedValue(): string` explicitly percent-decodes (not form decoding). |
| `CookieHeader` | Strict request field parsing, serialization and explicit list editing; ordered duplicates retained. `unique()` rejects ambiguity. |
| `CookieHeaderLimits` | Optional aggregate request field, byte and pair limits. |
| `SetCookieHeaders` | Find, remove or replace an explicit scope, or enforce exclusive credential names. |
| `SameSite` | Strict, Lax, None; case-insensitive `fromString()`. |

### Configuration and outgoing cookies

`CookieDefinition::fromArray(array $params): CookieDefinition` accepts the required string `name` and optional `path`, `domain`, `secure`, `httpOnly`, `sameSite` (enum, case-insensitive string or null) and `partitioned`. Unknown keys and mistyped values are rejected. Explicit null for optional path/domain/SameSite is preserved. No domain is inferred from the request. `toArray(): array` returns normalized scalar configuration, with SameSite serialized as its string value.

`CookieDefinition::create(string $value, ?int $expiresAt = null, ?int $maxAge = null): Cookie` percent-encodes a logical value. `createRaw()` accepts a valid wire value without encoding. `createForLifetime(string $value, int $lifetime, int $now): Cookie` requires a positive lifetime and explicit Unix timestamp; use `expire(): Cookie` to delete with the original scope. Timestamps are seconds UTC, supported expiry years 1601–9999; Max-Age=0 means immediate expiration. No hidden clock.

### Incoming cookies

`CookieHeader::parse(string $header, ?CookieHeaderLimits $limits = null): array` returns a list of pairs, including duplicates. `CookieHeader::unique(string $header, string $name): ?CookiePair` and `uniqueFromHeaders(iterable $headers, string $name): ?CookiePair` reject ambiguity, including duplicates in multiple Cookie fields. Pass the individual field values, not a comma-joined header. Header parsing is strict; invalid syntax raises InvalidArgumentException. Names are case-sensitive, security prefixes are checked case-insensitively. Values may contain binary data only via encoding.

`parseFromHeaders(iterable $headers, ?CookieHeaderLimits $limits = null): array` retains every pair in wire order. `replace(iterable $pairs, CookiePair $pair): array` replaces all occurrences of the specified name and appends the new pair; `remove(iterable $pairs, string $name): array` removes all occurrences of that name without touching unrelated duplicates. `serialize()` renders the resulting list.

All read/parse methods accept an optional `CookieHeaderLimits` (defaults when supplied: 16,384 bytes across field values, 256 pairs, 32 fields). Null means no library-imposed limit; set appropriate HTTP server limits as well. The parsed parameter fallback is already materialized, so wire limits apply only to raw fields.

`CookieHeader::readValue(array $headers, array $parameters, string $name): ?string` uses raw fields when available (including an empty field), rejects malformed or duplicate fields, and percent-decodes the selected value once. Only when no fields are available does it use the already parsed map without decoding. This policy deliberately treats wire fields as authoritative; adapters that intentionally override parsed parameters should choose their own policy.

### Outgoing response fields

`SetCookieHeaders::replace(array $headers, Cookie $cookie): array` preserves unrelated/malformed fields that are safe as HTTP field values (control characters are rejected), does not combine fields with commas (possibly combined fields are preserved), and distinguishes absent Domain/Path from explicit values. No browser origin, public suffix or default path inference. Unknown attributes on unrelated existing fields are preserved. This is a scope-aware server-side helper, not a browser cookie jar. Preserving other scopes is intentional; callers must still avoid producing multiple same-name cookies when constructing a response (RFC 6265, §4.1.1). Origin/HTTPS, public suffix checks, partition key context, authentication, CSRF and delivery remain the caller's responsibility.

Use `matching(array $headers, CookieDefinition $definition): array` to retrieve raw matching fields and `remove(array $headers, CookieDefinition $definition): array` to remove staged fields. Neither is a browser-side deletion; issue `definition->expire()` instead. For credentials with one exclusive name, `replaceExclusive(array $headers, Cookie $cookie): array` rejects unclassifiable fields and same-name conflicting scopes; it preserves unrelated classifiable fields. This conservative mode is intentionally stricter than ordinary scoped replacement.

PSR-7 adapters may pass individual values from `getHeader('Cookie')` / `getHeader('Set-Cookie')` and apply returned response fields with `withHeader()`. `getCookieParams()` is a separate parsed representation; only pass it as fallback when appropriate. `SensitiveParameter` and redacted debug dumps are not encryption: serialization, JSON encoding, reflection, direct property access and ordinary application logging can reveal values.

References: [RFC 6265](https://www.rfc-editor.org/rfc/rfc6265.html), [6265bis draft](https://datatracker.ietf.org/doc/html/draft-ietf-httpbis-rfc6265bis), [Set-Cookie](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Set-Cookie).

```bash
composer install
composer check
```
