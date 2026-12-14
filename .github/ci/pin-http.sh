#!/usr/bin/env bash
set -euo pipefail

branch='refactor/shared-contracts-20261212'
if [[ "${GITHUB_REF:-}" != "refs/heads/$branch" && "${GITHUB_HEAD_REF:-}" != "$branch" ]]; then
    exit 0
fi

export HTTP_TOKEN_SOURCE_SHA=d4706875396bdea2462aa4efa1a458c0ec1a3f89

case "${1:-}" in
    configure)
        manifest="$(mktemp)"
        trap 'rm -f -- "$manifest"' EXIT
        curl --fail --silent --show-error --location --retry 3 \
            "https://raw.githubusercontent.com/componenta/http/$HTTP_TOKEN_SOURCE_SHA/composer.json" \
            --output "$manifest"
        repository="$(php -r '
            $package = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
            $sha = getenv("HTTP_TOKEN_SOURCE_SHA");
            $package["version"] = "2.2.0";
            $package["dist"] = [
                "type" => "zip",
                "url" => "https://api.github.com/repos/componenta/http/zipball/" . $sha,
                "reference" => $sha,
            ];
            echo json_encode(["type" => "package", "package" => $package], JSON_THROW_ON_ERROR);
        ' "$manifest")"
        composer config repositories.http-token-commit --json "$repository"
        ;;
    verify)
        php -r '
            require "vendor/autoload.php";
            $lock = json_decode(file_get_contents("composer.lock"), true, flags: JSON_THROW_ON_ERROR);
            $packages = array_column($lock["packages"], null, "name");
            $dist = $packages["componenta/http"]["dist"] ?? [];
            $sha = getenv("HTTP_TOKEN_SOURCE_SHA");
            if (($dist["type"] ?? null) !== "zip" || ($dist["reference"] ?? null) !== $sha
                || ($dist["url"] ?? null) !== "https://api.github.com/repos/componenta/http/zipball/" . $sha
                || Composer\InstalledVersions::getReference("componenta/http") !== $sha) {
                throw new RuntimeException("Expected the pinned HTTP ZIP in the lock and installed packages.");
            }
            echo "Verified componenta/http ", $sha, PHP_EOL;
        '
        ;;
    *)
        printf '%s\n' 'Usage: pin-http.sh configure|verify' >&2
        exit 2
        ;;
esac
