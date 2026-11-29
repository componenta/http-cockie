# Pinned Cookie and Auth consumer verification

This isolated gate is maintained on `verify/consumer-integration`. It tests the exact
Cookie main snapshot and ten Auth refactoring branches, plus the existing Session
and CSRF consumers. It does not publish version tags or change any original
checkout. All Componenta packages must come from the immutable revisions listed
in `sources.json`; the version field is a proposed release version for Composer
resolution in this disposable graph, not a published tag. The repository name
`componenta/http-cockie` intentionally differs from the Composer package name.

Requirements: Git, Python 3, Composer 2, PHP 8.4 or 8.5 with the extensions
required by the chosen consumer, including PDO SQLite, mbstring, OpenSSL and sodium
where applicable. Network access to GitHub and Packagist is required.

From this verification branch:

```sh
python3 -m unittest discover -s integration -p 'test_*.py'
python3 integration/prepare-consumer.py prepare auth-http /tmp/auth-http-verify
(cd /tmp/auth-http-verify/sources/auth-http && composer update --no-scripts)
python3 integration/prepare-consumer.py verify auth-http /tmp/auth-http-verify
(cd /tmp/auth-http-verify/sources/auth-http && composer test && composer phpstan)
```

Use another listed consumer and a fresh workspace for the remaining suites.
Runtime dependencies are collected recursively from their actual manifests;
development dependencies are included only for the selected consumer.
Composer must resolve all original requirements without platform ignores or
component replacement. The generated source lock and Composer lock must agree
with the actual installed path symlinks. Unpinned Componenta packages and
fallback to a released package are rejected.

The workflow is manual to avoid automatic matrix consumption of CI minutes.
Select a single consumer/PHP version, or all/both for the full matrix. The
existing native CSRF SAPI test is retained. A prepared graph or passing
runner unit test alone does not establish that the real integration suite passed.

Verification reconstructs the dependency graph from the pinned Git manifests,
not from the generated source lock alone. It rejects changed tracked source
files and unexpected untracked files, even if HEAD has not changed. Only the
selected root's generated Composer manifest (checked against the expected
transformation), Composer lock and vendor installation are permitted. Run
verification immediately after installation, before generating test artifacts.
The runner integrity tests use real temporary Git repositories.
