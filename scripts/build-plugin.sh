#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd -- "$SCRIPT_DIR/.." && pwd)"
PLUGIN_SLUG="chriss-swim-training-progress-evaluation"

usage() {
    printf 'Usage: %s [OUTPUT | --stage-only DIRECTORY | -release MAJOR.MINOR.PATCH]\n' "${0##*/}"
    printf 'Default: dist/%s-<commit>.zip (adds -dirty for local changes).\n' "$PLUGIN_SLUG"
}

STAGE_ONLY=false
if [[ "${1:-}" == --stage-only ]]; then
    [[ $# -eq 2 && -n "${2:-}" ]] || { usage >&2; exit 2; }
    STAGE_ONLY=true
    OUTPUT="$2"
elif [[ $# -eq 1 && ( "$1" == -h || "$1" == --help ) ]]; then
    usage
    exit 0
elif [[ $# -eq 1 && -n "$1" && "$1" != -* ]]; then
    OUTPUT="$1"
else
    if [[ $# -eq 0 ]]; then
        if ! command -v git >/dev/null 2>&1 ||
            ! revision="$(git -C "$REPO_ROOT" rev-parse --short=12 --verify HEAD 2>/dev/null)"; then
            printf 'Error: a Git checkout is required for a commit-named build. Use -release MAJOR.MINOR.PATCH or an output path.\n' >&2
            exit 1
        fi
        changes="$(git -C "$REPO_ROOT" status --porcelain --untracked-files=normal -- . ':(exclude)dist' ':(exclude)build')"
        if [[ -n "$changes" ]]; then
            revision+="-dirty"
        fi
    elif [[ $# -eq 2 && ( "$1" == -release || "$1" == --release ) && "$2" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
        revision="$2"
    else
        usage >&2
        exit 2
    fi
    OUTPUT="$REPO_ROOT/dist/$PLUGIN_SLUG-$revision.zip"
fi

if [[ "$OUTPUT" = /* ]]; then
    OUTPUT_PATH="$OUTPUT"
else
    OUTPUT_PATH="$REPO_ROOT/$OUTPUT"
fi

TEMP_ROOT="$(mktemp -d "${TMPDIR:-/tmp}/swimlog-release.XXXXXXXX")"
STAGE_DIR="$TEMP_ROOT/$PLUGIN_SLUG"

cleanup() {
    rm -rf -- "$TEMP_ROOT"
}
trap cleanup EXIT

# Packages are built from the current working tree.
# Development/repository files that must not ship in the WordPress release package.
EXCLUDE_TOP_LEVEL=(
    ".git"
    ".gitignore"
    ".github"
    "tests"
    "phpunit.xml.dist"
    "composer.json"
    "composer.lock"
    "build-release.ps1"
    "build-release.sh"
    "PLUGIN-CHECK.md"
    "wordpress-org-assets"
    "build"
    "dist"
    "scripts"
    "docs"
    "REST-API.md"
)

mkdir -p -- "$STAGE_DIR"

shopt -s dotglob nullglob
for item in "$REPO_ROOT"/*; do
    name="$(basename -- "$item")"
    exclude=false

    for excluded in "${EXCLUDE_TOP_LEVEL[@]}"; do
        if [[ "$name" == "$excluded" ]]; then
            exclude=true
            break
        fi
    done

    if [[ "$exclude" == false && "$name" != *.zip ]]; then
        cp -a -- "$item" "$STAGE_DIR/"
    fi
done
shopt -u dotglob nullglob

# WordPress.org artwork is maintained in Git but never shipped inside the plugin.
rm -rf -- "$STAGE_DIR/assets/wordpress-org-assets"

# Vendor runtime PDF parser in the staged package, never require Composer on
# the WordPress production server. Keep development packages out of the ZIP.
if ! command -v composer >/dev/null 2>&1; then
    echo "Error: Composer is required to bundle the pure-PHP PDF parser." >&2
    exit 1
fi
cp -- "$REPO_ROOT/composer.json" "$STAGE_DIR/composer.json"
if [[ -f "$REPO_ROOT/composer.lock" ]]; then
    cp -- "$REPO_ROOT/composer.lock" "$STAGE_DIR/composer.lock"
fi
rm -rf -- "$STAGE_DIR/vendor"
(
    cd -- "$STAGE_DIR"
    composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts --no-plugins
)
test -f "$STAGE_DIR/vendor/autoload.php" || { echo "Missing runtime PDF parser." >&2; exit 1; }
rm -f -- "$STAGE_DIR/composer.lock"

# Refuse symlinks so files outside the staging directory cannot enter the ZIP.
if [[ -n "$(find "$STAGE_DIR" -type l -print -quit)" ]]; then
    echo "Error: symbolic links must not be included in the plugin." >&2
    exit 1
fi

# Never package private PDF files or nested archives.
if [[ -n "$(find "$STAGE_DIR" -type f \( -iname '*.pdf' -o -iname '*.zip' \) -print -quit)" ]]; then
    echo "Error: PDFs and ZIP archives must not be included in the plugin." >&2
    exit 1
fi

if [[ "$STAGE_ONLY" == true ]]; then
    [[ ! -e "$OUTPUT_PATH" ]] || { echo "Staging destination already exists." >&2; exit 1; }
    mkdir -p -- "$(dirname -- "$OUTPUT_PATH")"
    cp -a -- "$STAGE_DIR" "$OUTPUT_PATH"
    echo "Production staging complete: $OUTPUT_PATH"
    exit 0
fi

if ! command -v zip >/dev/null 2>&1 || ! command -v unzip >/dev/null 2>&1; then
    echo "Error: zip and unzip are required to build and inspect the plugin package." >&2
    exit 1
fi

TEMP_ZIP="$TEMP_ROOT/$PLUGIN_SLUG.zip"
(
    cd -- "$TEMP_ROOT"
    zip -Xqr "$TEMP_ZIP" "$PLUGIN_SLUG"
)
unzip -tq "$TEMP_ZIP" >/dev/null
mkdir -p -- "$(dirname -- "$OUTPUT_PATH")"
mv -f -- "$TEMP_ZIP" "$OUTPUT_PATH"
echo "Built plugin package: $OUTPUT_PATH"
