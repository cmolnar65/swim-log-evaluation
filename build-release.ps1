param(
    [string]$Output = "",
    [string]$Release = ""
)

$ErrorActionPreference = "Stop"

$PluginSlug = "chriss-swim-training-progress-evaluation"
$RepoRoot = (Resolve-Path $PSScriptRoot).Path
$DistDir = Join-Path $RepoRoot "dist"
if ($Release -and $Release -notmatch '^[0-9]+\.[0-9]+\.[0-9]+$') {
    throw "Release must use MAJOR.MINOR.PATCH."
}
if ([string]::IsNullOrWhiteSpace($Output)) {
    if ($Release) {
        $Revision = $Release
    } else {
        $Revision = git -C $RepoRoot rev-parse --short=12 --verify HEAD
        if ($LASTEXITCODE -ne 0) { throw "A Git checkout or -Release is required." }
        $Changes = git -C $RepoRoot status --porcelain --untracked-files=normal -- . ':(exclude)dist' ':(exclude)build'
        if ($LASTEXITCODE -ne 0) { throw "Unable to inspect Git status." }
        if ($Changes) { $Revision = "$Revision-dirty" }
    }
    $Output = Join-Path $DistDir "$PluginSlug-$Revision.zip"
}
$TempRoot = Join-Path ([System.IO.Path]::GetTempPath()) ("swimlog-release-" + [guid]::NewGuid().ToString("N"))
$StageDir = Join-Path $TempRoot $PluginSlug
$OutputPath = if ([System.IO.Path]::IsPathRooted($Output)) {
    [System.IO.Path]::GetFullPath($Output)
} else {
    [System.IO.Path]::GetFullPath((Join-Path $RepoRoot $Output))
}

# Development/repository files that must not ship in the WordPress release package.
$ExcludeTopLevel = @(
    ".git",
    ".gitignore",
    ".github",
    "tests",
    "phpunit.xml.dist",
    "composer.json",
    "composer.lock",
    "build-release.ps1",
    "build-release.sh",
    "PLUGIN-CHECK.md",
    "wordpress-org-assets",
    "docs",
    "REST-API.md",
    "build",
    "dist",
    "scripts"
)

try {
    New-Item -ItemType Directory -Path $StageDir -Force | Out-Null

    Get-ChildItem -LiteralPath $RepoRoot -Force | ForEach-Object {
        if (($ExcludeTopLevel -contains $_.Name) -or $_.Extension -eq ".zip") {
            return
        }

        Copy-Item -LiteralPath $_.FullName -Destination $StageDir -Recurse -Force
    }

    # Preserve runtime assets, but omit WordPress.org-only banners, icons, and screenshots.
    $OrgAssets = Join-Path $StageDir "assets/wordpress-org-assets"
    if (Test-Path -LiteralPath $OrgAssets) {
        Remove-Item -LiteralPath $OrgAssets -Recurse -Force
    }

    # Bundle the same runtime dependencies as the Bash builder.
    if (-not (Get-Command composer -ErrorAction SilentlyContinue)) {
        throw "Composer is required to bundle the runtime PDF parser."
    }
    Copy-Item -LiteralPath (Join-Path $RepoRoot "composer.json") -Destination $StageDir
    $ComposerLock = Join-Path $RepoRoot "composer.lock"
    if (Test-Path -LiteralPath $ComposerLock) {
        Copy-Item -LiteralPath $ComposerLock -Destination $StageDir
    }
    $Vendor = Join-Path $StageDir "vendor"
    if (Test-Path -LiteralPath $Vendor) {
        Remove-Item -LiteralPath $Vendor -Recurse -Force
    }
    Push-Location $StageDir
    try {
        & composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts --no-plugins
        if ($LASTEXITCODE -ne 0) { throw "Composer failed to install runtime dependencies." }
    }
    finally {
        Pop-Location
    }
    if (-not (Test-Path -LiteralPath (Join-Path $Vendor "autoload.php"))) {
        throw "Missing runtime autoloader."
    }
    $StagedLock = Join-Path $StageDir "composer.lock"
    if (Test-Path -LiteralPath $StagedLock) { Remove-Item -LiteralPath $StagedLock -Force }

    if (Get-ChildItem -LiteralPath $StageDir -Force -Recurse | Where-Object { $_.Attributes -band [System.IO.FileAttributes]::ReparsePoint } | Select-Object -First 1) {
        throw "Symbolic links must not be included in the plugin."
    }
    if (Get-ChildItem -LiteralPath $StageDir -Recurse -File | Where-Object { $_.Extension -in @(".pdf", ".zip") } | Select-Object -First 1) {
        throw "PDFs and ZIP archives must not be included in the plugin."
    }

    if (Test-Path -LiteralPath $OutputPath) {
        Remove-Item -LiteralPath $OutputPath -Force
    }

    $OutputDirectory = Split-Path -Parent $OutputPath
    if ($OutputDirectory -and -not (Test-Path -LiteralPath $OutputDirectory)) {
        New-Item -ItemType Directory -Path $OutputDirectory -Force | Out-Null
    }

    Compress-Archive -Path $StageDir -DestinationPath $OutputPath -CompressionLevel Optimal

    Write-Host "Release package created:"
    Write-Host "  $OutputPath"
    Write-Host ""
    Write-Host "Excluded development files:"
    $ExcludeTopLevel | ForEach-Object { Write-Host "  $_" }
}
finally {
    if (Test-Path -LiteralPath $TempRoot) {
        Remove-Item -LiteralPath $TempRoot -Recurse -Force
    }
}

