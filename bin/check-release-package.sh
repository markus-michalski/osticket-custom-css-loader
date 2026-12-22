#!/usr/bin/env bash
# Builds the release ZIP the way the release tooling does and checks its content:
# production vendor/ (composer install --no-dev), files picked by the .releaseinclude
# whitelist. The ZIP must hold the plugin, the src/ classes and the autoloader,
# no tests or development files, and the unpacked plugin must load without errors.
#
# Needs bash, php, composer, zip and unzip. Run from anywhere: bin/check-release-package.sh
# RELEASEINCLUDE=<file> checks another whitelist, to prove that the check rejects a bad one.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
whitelist="$(readlink -f "${RELEASEINCLUDE:-$root/.releaseinclude}")"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

fail() {
    echo "FAIL: $*" >&2
    exit 1
}

# 1. Copy of the working tree with a production vendor/ (leaves the dev vendor/ alone)
mkdir "$work/source"
tar -C "$root" --exclude=./vendor --exclude=./.git --exclude=./.claude --exclude=./dist -cf - . \
    | tar -C "$work/source" -xf -
(cd "$work/source" && composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet)

# 2. Pick files by .releaseinclude (exact paths and globs). This repeats the include mode of
#    the external release script (state of 2026-12): change both together.
mkdir -p "$work/stage/plugin"
cd "$work/source"
while IFS= read -r pattern || [ -n "$pattern" ]; do
    pattern="$(echo "$pattern" | sed 's/^[[:space:]]*//;s/[[:space:]]*$//')"
    [[ -z "$pattern" || "$pattern" == \#* ]] && continue
    if [[ "$pattern" == *"*"* ]]; then
        base_dir="$(dirname "$pattern")"
        mkdir -p "$work/stage/plugin/$base_dir"
        # shellcheck disable=SC2086
        cp ./$pattern "$work/stage/plugin/$base_dir/" 2>/dev/null || true
    elif [ -e "./$pattern" ]; then
        mkdir -p "$(dirname "$work/stage/plugin/$pattern")"
        cp -R "./$pattern" "$work/stage/plugin/$pattern"
    fi
done < "$whitelist"

(cd "$work/stage" && zip -rq "$work/plugin.zip" plugin)
entries="$(unzip -Z1 "$work/plugin.zip")"

# 3. Required entries, and nothing outside the allowed ones
for required in plugin.php class.CustomCssLoaderPlugin.php config.php LICENSE \
    assets/demo/custom-staff.css assets/demo/custom-client.css \
    vendor/autoload.php vendor/composer/autoload_real.php src/CssLoaderOrchestrator.php; do
    grep -qxF "plugin/$required" <<< "$entries" || fail "missing in ZIP: $required"
done

allowed='^plugin/(|plugin\.php|class\.CustomCssLoaderPlugin\.php|config\.php|README\.md|LICENSE|CHANGELOG\.md|src/.*|assets/.*|vendor/|vendor/autoload\.php|vendor/composer/.*)$'
unexpected="$(grep -vE "$allowed" <<< "$entries" || true)"
[ -z "$unexpected" ] || fail "not allowed in ZIP:"$'\n'"$unexpected"

# 4. The unpacked plugin loads with its own autoloader and boots without errors
mkdir "$work/unpacked"
unzip -q "$work/plugin.zip" -d "$work/unpacked"
cat > "$work/smoke.php" <<'PHP'
<?php
set_error_handler(static function (int $no, string $message, string $file, int $line): bool {
    fwrite(STDERR, "PHP error: $message in $file:$line\n");
    exit(1);
});
$pageRoot = $argv[3] . '/';
mkdir($pageRoot . 'assets/custom/css', 0755, true);
file_put_contents($pageRoot . 'assets/custom/css/x-client.css', 'body {}');
define('ROOT_DIR', $pageRoot);
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1];
require $argv[2];
if (!CustomCssLoaderPlugin::isAutoloaderAvailable()) {
    fwrite(STDERR, "src/ classes cannot be autoloaded from the ZIP\n");
    exit(1);
}
(new CustomCssLoaderPlugin())->bootstrap();
// Runs every class that adding a stylesheet needs, all from the ZIP
if (!str_contains(custom_css_loader_ob_callback('<html><head></head></html>'), 'x-client.css')) {
    fwrite(STDERR, "no stylesheet was added to a page\n");
    exit(1);
}
ob_end_clean();
echo "ok\n";
PHP
smoke="$(php -d log_errors=0 -d display_errors=stderr "$work/smoke.php" \
    "$root/tests/Mocks/OsTicketMocks.php" "$work/unpacked/plugin/class.CustomCssLoaderPlugin.php" "$work/helpdesk")" \
    || fail "plugin from the ZIP does not load"
[ "$smoke" = "ok" ] || fail "unexpected output while loading the plugin: $smoke"

echo "Release ZIP OK ($(wc -l <<< "$entries") entries)"
