# Componenta HTTP Cookie

Framework-independent HTTP cookies for 64-bit PHP 8.4+. The core has no PSR-7 imports, global state or native SAPI calls. The included PSR-7 adapters depend only on `psr/http-message` (1.x or 2.x), not on a particular implementation.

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

`CookieDefinition::create(string $value, ?int $expiresAt = null, ?int $maxAge = null): Cookie` percent-encodes a logical value. `createRaw()` accepts a valid wire value without encoding. `createForLifetime(string $value, int $lifetime, int $now): Cookie` requires a positive lifetime and explicit Unix timestamp; use `expire(): Cookie` to delete with the original scope. Timestamps are seconds UTC, supported expiry years 1601–9999; Max-Age=0 means immediate expiration. No hidden clock. Outgoing names plus encoded values are limited to 4096 bytes and Path to 1024 bytes; these are conservative browser-interoperability limits based on the 6265bis user-agent algorithm. Actual browser limits may be lower. Path values that resemble a folded field (`comma + cookie-name + equals`) are rejected to make scope classification unambiguous. This intentionally restricts otherwise syntactically possible paths.

### Incoming cookies

`CookieHeader::parse(string $header, ?CookieHeaderLimits $limits = null): array` returns a list of pairs, including duplicates. `CookieHeader::unique(string $header, string $name): ?CookiePair` and `uniqueFromHeaders(iterable $headers, string $name): ?CookiePair` reject ambiguity, including duplicates in multiple Cookie fields. Pass the individual field values, not a comma-joined header. Header parsing rejects invalid names, values and delimiters; SP/HTAB around `=` is tolerated as BWS (RFC 9110 §5.6.3; 6265bis §4.1.1). Empty fields contribute no pairs. Invalid syntax raises InvalidArgumentException. Names are case-sensitive, security prefixes are checked case-insensitively. Values may contain binary data only via encoding.

`parseFromHeaders(iterable $headers, ?CookieHeaderLimits $limits = null): array` retains every pair in wire order. `replace(iterable $pairs, CookiePair $pair): array` replaces all occurrences of the specified name and appends the new pair; `remove(iterable $pairs, string $name): array` removes all occurrences of that name without touching unrelated duplicates. `serialize(iterable $pairs, ?CookieHeaderLimits $limits = null): string` renders a single canonical field. If limits are supplied, the encoded size (including separators) and pair count are bounded before allocating the result; input pair counts are checked before splitting each field.

All read/parse methods accept an optional `CookieHeaderLimits` (defaults when supplied: 16,384 bytes across field values, 256 pairs, 32 fields). Null means no library-imposed limit; set appropriate HTTP server limits as well. The parsed parameter fallback is already materialized, so wire limits apply only to raw fields.

`CookieHeader::readValue(array $headers, array $parameters, string $name): ?string` uses raw fields when available (including an empty field), rejects malformed or duplicate fields, and percent-decodes the selected value once. Only when no fields are available does it use the already parsed map without decoding. This policy deliberately treats wire fields as authoritative; adapters that intentionally override parsed parameters should choose their own policy.

### Outgoing response fields

`SetCookieHeaders::replace(array $headers, Cookie $cookie): array` preserves unrelated/malformed fields that are safe as HTTP field values (control characters are rejected), does not combine fields with commas (possibly combined fields are preserved), and distinguishes absent Domain/Path from explicit values. No browser origin, public suffix or default path inference. Unknown attributes on unrelated existing fields are preserved. This is a scope-aware server-side helper, not a browser cookie jar. Preserving other scopes is intentional; callers must still avoid producing multiple same-name cookies when constructing a response (RFC 6265, §4.1.1). Origin/HTTPS, public suffix checks, partition key context, authentication, CSRF and delivery remain the caller's responsibility.

Use `matching(array $headers, CookieDefinition $definition): array` to retrieve raw matching fields, `unique(array $headers, CookieDefinition $definition): ?string` to retrieve one field (rejecting duplicate matching scopes), and `remove(array $headers, CookieDefinition $definition): array` to remove staged fields. Neither is a browser-side deletion; issue `definition->expire()` instead. For credentials with one exclusive name, `replaceExclusive(array $headers, Cookie $cookie): array` rejects unclassifiable fields and same-name conflicting scopes; it preserves unrelated classifiable fields. This conservative mode is intentionally stricter than ordinary scoped replacement. `assertUniqueNames(array $headers): void` checks that all fields are classifiable and have distinct case-sensitive names, irrespective of scope. It is not a full attribute validator; use generated `Cookie` objects for known-valid output. Ordinary scoped operations preserve existing ambiguous fields, so call the assertion before emitting a response if enforcing the stricter profile. `assertNameAbsent(array $headers, string $name): void` reserves a name for a single response producer by rejecting any staged occurrence or unclassifiable field, without constructing or modifying a cookie.

`SensitiveParameter` and redacted debug dumps are not encryption: serialization, JSON encoding, reflection, direct property access and ordinary application logging can reveal values.

## PSR-7 integration

The PSR-7 integration is split by responsibility under `Componenta\Http\Cookie\Psr7`. All helpers are stateless and return immutable messages; no concrete implementation is required at runtime.

### RequestCookies — wire fields

| Method | Contract |
|---|---|
| `all(RequestInterface $request, ?CookieHeaderLimits $limits = null): array` | All wire pairs, including duplicates, in field order. |
| `get(RequestInterface $request, string $name, ?CookieHeaderLimits $limits = null): ?CookiePair` | Unique wire pair; rejects malformed fields and duplicate matching names. |
| `set(RequestInterface $request, CookiePair $pair, ?CookieHeaderLimits $limits = null): RequestInterface` | Replaces all matching wire pairs with one; preserves unrelated duplicates. |
| `remove(RequestInterface $request, string $name, ?CookieHeaderLimits $limits = null): RequestInterface` | Removes matching wire pairs; removes the field when the last pair is removed. Missing names are a no-op. |

These operations work on any PSR-7 request, including an outbound client request. They do not read or change `getCookieParams()`. When modified, wire pairs are serialized into a single field. Limits apply to the input and resulting wire fields.

### ServerRequestCookies — logical incoming values

| Method | Contract |
|---|---|
| `get(ServerRequestInterface $request, string $name, ?CookieHeaderLimits $limits = null): ?string` | Reads a unique, percent-decoded wire value if a Cookie field is present; otherwise reads an already decoded string parameter. |
| `set(ServerRequestInterface $request, string $name, string $value, ?CookieHeaderLimits $limits = null): ServerRequestInterface` | Sets a logical value in the authoritative representation. If wire fields exist, updates the pair and its parsed counterpart; otherwise changes only the parsed map. |
| `remove(ServerRequestInterface $request, string $name, ?CookieHeaderLimits $limits = null): ServerRequestInterface` | Removes the requested name from both representations, without exposing stale parameters. |

**Authority is preserved across edits.** An incoming request with an original Cookie field continues to use that field even if its last pair is removed: an explicit empty field is retained as an in-memory representation of zero wire cookies. Other parsed parameters remain untouched but are not used as fallback in this case. A request with only parsed parameters remains in that representation; setting a cookie does not create a header that masks unrelated parameters. No wire pairs are synthesized from unrelated parsed parameters.

Use `RequestCookies` for outbound header editing; `ServerRequestCookies` is intended for server-side request processing, not reconstructing an outbound Cookie header. Wire limits do not limit already materialized parameters. Neither adapter falls back to the parsed map after a malformed field or ambiguous wire lookup. Parameter values are never percent-decoded a second time.

### ResponseCookies

| Method | Contract |
|---|---|
| `all(ResponseInterface $response): array` | Raw, separate Set-Cookie fields. |
| `matching(ResponseInterface $response, CookieDefinition $definition): array` | All raw fields with the matching explicit name/domain/path/partitioned scope. |
| `get(ResponseInterface $response, CookieDefinition $definition): ?string` | Exact matching raw field or null; rejects repeated matching scopes. |
| `set(ResponseInterface $response, Cookie $cookie): ResponseInterface` | Replaces only the matching scope. |
| `setExclusive(ResponseInterface $response, Cookie $cookie): ResponseInterface` | Rejects ambiguous fields or same-name conflicting scopes. Recommended for credentials. |
| `expire(ResponseInterface $response, CookieDefinition $definition): ResponseInterface` | Issues a deletion cookie for the explicit scope. For an exclusive name, use `setExclusive($response, $definition->expire())`. |
| `remove(ResponseInterface $response, CookieDefinition $definition): ResponseInterface` | Removes staged fields, not cookies from a browser. |
| `assertUniqueNames(ResponseInterface $response): void` | Rejects unclassifiable fields or repeated names across the response. |
| `assertNameAbsent(ResponseInterface $response, string $name): void` | Rejects an already staged name at any scope or an unclassifiable field; unrelated duplicate names remain allowed. |

Matching and retrieval use the core scope classifier, not a full browser Set-Cookie parser. Raw values preserve extensions and unknown attributes. Other fields, response status and body are not changed. Set-Cookie fields are never folded into a comma-joined string.


## Standards and scope

- [RFC 6265](https://www.rfc-editor.org/rfc/rfc6265.html) §§4.1–4.2: server-side syntax, explicit attributes, dates, scope and Cookie pairs; §4.1.1 recommends unique names in a response. The current [6265bis draft](https://datatracker.ietf.org/doc/draft-ietf-httpbis-rfc6265bis/) tightens that recommendation and introduces SameSite and prefix rules. As of 2026-11-29 the draft is in the RFC Editor queue; the editorial text numbered 10025 is not treated as a published replacement.
- [RFC 9110](https://www.rfc-editor.org/rfc/rfc9110.html) §§5.3, 5.5, 5.6.2–5.6.3, 5.6.7: preserve separate Set-Cookie fields, reject control bytes, use token names, canonical serialization and IMF-fixdate.
- [RFC 9113 §8.2.3](https://www.rfc-editor.org/rfc/rfc9113.html#section-8.2.3) and [RFC 9114 §4.2.1](https://www.rfc-editor.org/rfc/rfc9114.html#section-4.2.1): consume separate Cookie fields in order; never comma-fold them.
- [PSR-7](https://www.php-fig.org/psr/psr-7/): immutable request/response operations and separate cookie parameters; the logical server adapter preserves the authoritative source and changes the corresponding parameter when editing a wire pair.
- The strict producer profile uses nonempty token names and ASCII cookie-octets (quoted values are preserved). Percent encoding is an explicit application convention, not an RFC requirement. `Max-Age=0` is deliberately retained for interoperable deletion: the producer ABNF specifies positive digits, but RFC 6265 §5.2.2 and 6265bis §5.6.2 define immediate expiry for zero/negative ages. `expire()` also sends an Expires date in the past. Negative Max-Age is not generated.
- Partitioned and `__Http-` / `__Host-Http-` are additional browser extensions, not requirements of published RFC 6265. Their local security constraints are enforced. Browser origin and public-suffix validation, cookie matching, eviction, partition storage and expiry caps (including the draft's recommended 400 days) are user-agent concerns. This package does not claim to implement a browser cookie jar; server-side applications must enforce their own credential expiry and cache policy.


```bash
composer install
composer check
```

## Quality checks

`composer check` runs the behavioral tests and maximum-level static analysis. With Xdebug coverage enabled, `composer coverage` enforces 95% line coverage and `composer mutation` enforces a 90% mutation score across the source. CI also checks dependency advisories, PSR-7 1.0, 1.0.1 and 2.x compatibility, architectural boundaries and randomized test order. Non-string members of Cookie/Set-Cookie field collections are rejected with InvalidArgumentException without implicit casting.

Native PHP serialization of the immutable cookie values is intended only for trusted application data (for example, configuration caches). Restoring `CookieDefinition`, `Cookie`, `CookiePair` or `CookieHeaderLimits` revalidates the complete property record through the constructor. Native serialization still contains cookie values: never use `unserialize()` on untrusted data and never log or expose serialized credentials.

Cookie byte validation is independent of PCRE settings. CI also compares PHPBench results against a baseline revision using the same dependencies, benchmark harness and runner (ten iterations, 2000 revolutions; a 50% tolerance guards against major regressions). The separate browser interoperability workflow checks actual HTTPS delivery, attributes, expiration and name/value size boundaries in Chromium and Firefox. Browser acceptance at 4096 bytes is reported, not required.
