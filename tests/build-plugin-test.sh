#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
TMP="$(mktemp -d "${TMPDIR:-/tmp}/swimlog-build-test.XXXXXXXX")"
trap 'rm -rf -- "$TMP"' EXIT
PROJECT="$TMP/project"
SLUG="chriss-swim-training-progress-evaluation"

mkdir -p "$PROJECT/scripts" "$TMP/bin" "$PROJECT/docs" "$PROJECT/assets/wordpress-org-assets"
cp "$ROOT/scripts/build-plugin.sh" "$PROJECT/scripts/build-plugin.sh"
cp "$ROOT/build-release.sh" "$ROOT/build-release.ps1" "$ROOT/.gitignore" "$PROJECT/"
printf '{}\n' > "$PROJECT/composer.json"
printf '<?php\n' > "$PROJECT/swim-log-evaluation.php"
printf 'development only\n' > "$PROJECT/docs/private.txt"
printf 'artwork\n' > "$PROJECT/assets/wordpress-org-assets/icon.png"

# The fixture avoids network access while exercising the staging contract.
cat > "$TMP/bin/composer" <<'COMPOSER'
#!/usr/bin/env bash
set -euo pipefail
[[ "$*" == "install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts --no-plugins" ]]
mkdir -p vendor
printf '<?php\n' > vendor/autoload.php
COMPOSER
chmod +x "$TMP/bin/composer"
export PATH="$TMP/bin:$PATH"

git -C "$PROJECT" init -q
git -C "$PROJECT" config user.name "Build test"
git -C "$PROJECT" config user.email "build-test@example.invalid"
git -C "$PROJECT" add .
git -C "$PROJECT" commit -qm "Synthetic fixture"
REVISION="$(git -C "$PROJECT" rev-parse --short=12 HEAD)"
mkdir -p "$PROJECT/dist"
printf 'old package\n' > "$PROJECT/dist/old.zip"

bash "$PROJECT/scripts/build-plugin.sh" > "$TMP/build.log"
ARCHIVE="$PROJECT/dist/$SLUG-$REVISION.zip"
test -f "$ARCHIVE"
unzip -tq "$ARCHIVE" >/dev/null
unzip -Z1 "$ARCHIVE" > "$TMP/list"
grep -Fxq "$SLUG/swim-log-evaluation.php" "$TMP/list"
grep -Fxq "$SLUG/vendor/autoload.php" "$TMP/list"
if grep -Eq "^$SLUG/(dist|scripts|docs|assets/wordpress-org-assets)(/|$)" "$TMP/list"; then
    echo "Development files leaked into the package." >&2
    exit 1
fi

# Verify the Windows entry point where PowerShell is available.
if command -v pwsh >/dev/null 2>&1; then
    pwsh -NoProfile -File "$PROJECT/build-release.ps1" -Release 9.8.7 > "$TMP/powershell.log"
    unzip -Z1 "$PROJECT/dist/$SLUG-9.8.7.zip" > "$TMP/ps-list"
    grep -Fxq "$SLUG/vendor/autoload.php" "$TMP/ps-list"
    if grep -Eq "^$SLUG/(dist|scripts|docs|assets/wordpress-org-assets)(/|$)" "$TMP/ps-list"; then
        echo "Development files leaked into the PowerShell package." >&2
        exit 1
    fi
else
    echo "PowerShell checks skipped (pwsh not installed)."
fi

# Generated output does not mark a clean checkout dirty.
bash "$PROJECT/scripts/build-plugin.sh" > "$TMP/build.log"
test -f "$ARCHIVE"
printf '// modified\n' >> "$PROJECT/swim-log-evaluation.php"
bash "$PROJECT/scripts/build-plugin.sh" > "$TMP/build.log"
test -f "$PROJECT/dist/$SLUG-$REVISION-dirty.zip"

bash "$PROJECT/scripts/build-plugin.sh" -release 1.2.3 > "$TMP/build.log"
test -f "$PROJECT/dist/$SLUG-1.2.3.zip"
if bash "$PROJECT/scripts/build-plugin.sh" -release invalid > "$TMP/build.log" 2>&1; then
    echo "Invalid release version was accepted." >&2
    exit 1
fi

bash "$PROJECT/build-release.sh" --stage-only "$TMP/staged" > "$TMP/build.log"
test -f "$TMP/staged/vendor/autoload.php"
test ! -e "$TMP/staged/dist"
test ! -e "$TMP/staged/scripts"
if bash "$PROJECT/build-release.sh" --stage-only "$TMP/staged" > "$TMP/build.log" 2>&1; then
    echo "An existing staging directory was overwritten." >&2
    exit 1
fi

bash "$PROJECT/build-release.sh" "$TMP/custom output.zip" > "$TMP/build.log"
test -f "$TMP/custom output.zip"
printf 'confidential\n' > "$PROJECT/private.pdf"
printf 'existing output\n' > "$TMP/unchanged.zip"
if bash "$PROJECT/scripts/build-plugin.sh" "$TMP/unchanged.zip" > "$TMP/build.log" 2>&1; then
    echo "A package containing a PDF was accepted." >&2
    exit 1
fi
grep -Fxq "existing output" "$TMP/unchanged.zip"
rm "$PROJECT/private.pdf"
printf 'confidential\n' > "$TMP/outside.pdf"
ln -s "$TMP/outside.pdf" "$PROJECT/private-link.txt"
if bash "$PROJECT/scripts/build-plugin.sh" "$TMP/unchanged.zip" > "$TMP/build.log" 2>&1; then
    echo "A package containing a symbolic link was accepted." >&2
    exit 1
fi
grep -Fxq "existing output" "$TMP/unchanged.zip"
echo "Plugin build fixture checks passed."
