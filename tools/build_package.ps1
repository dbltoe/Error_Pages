<#
    Rebuild dist/ and the release zip from the source tree.

    dist/ is a copy, so it goes stale the moment a source file is edited and the
    package is not rebuilt; tests\readme_check.php catches that. This script is
    the answer: one command, no hand-copying, and it verifies what it produced.

    Output: dist\error_pages_vX.Y.Z\ and, in the repository root (gitignored),
    error_pages_vX.Y.Z.zip. Inside the zip everything sits under
    error_pages_vX.Y.Z/: README.md, LICENSE and zc_plugins/ErrorPages/vX.Y.Z/.

    It refuses to build from a tree that would ship something wrong: CRLF line
    endings, a README.md that differs between its two places, a version that
    disagrees between the folder, the manifest and the class, or a stray file
    (a generated 404.shtml, an editor backup) inside the plugin folder.

    -SkipTests builds without running tests\run_all.ps1 first. The default is
    to run it and stop on any failure.
#>

[CmdletBinding()]
param(
    [switch] $SkipTests
)

$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent

$pluginDir = @(Get-ChildItem (Join-Path $root 'zc_plugins\ErrorPages\v*') -Directory |
               Where-Object { Test-Path (Join-Path $_.FullName 'manifest.php') })
if ($pluginDir.Count -ne 1) {
    throw "expected one plugin version directory under $root\zc_plugins\ErrorPages, found $($pluginDir.Count)"
}

$version = $pluginDir[0].Name
$source  = $pluginDir[0].FullName
$name    = "error_pages_$version"
"building : $name"
"from     : $root"
$dist    = Join-Path $root "dist\$name"
$zip     = Join-Path $root "$name.zip"

# --- the source tree must be fit to ship -----------------------------------
$manifestText = [System.IO.File]::ReadAllText((Join-Path $source 'manifest.php'))
if ($manifestText -notmatch "'pluginVersion' => '$([regex]::Escape($version))'") {
    throw "manifest.php does not say pluginVersion $version"
}
$classText = [System.IO.File]::ReadAllText((Join-Path $source 'shared\ErrorPagesCore.php'))
if ($classText -notmatch "const VERSION = '$([regex]::Escape($version.TrimStart('v')))';") {
    throw "ErrorPagesCore::VERSION does not say $($version.TrimStart('v'))"
}
if ((Get-FileHash (Join-Path $root 'README.md')).Hash -ne (Get-FileHash (Join-Path $source 'README.md')).Hash) {
    throw 'README.md at the root and in the plugin differ'
}

$sourceFiles = @(Get-ChildItem $source -Recurse -File)
$allowed = '\.(php|md|txt)$'
$stray = @($sourceFiles | Where-Object { $_.Name -notmatch $allowed -or $_.Name -match '\.(bak|orig|tmp)\.|~$|errpg-' })
if ($stray.Count -gt 0) {
    throw "files that do not belong in the plugin folder: $(($stray | ForEach-Object { $_.FullName.Substring($source.Length + 1) }) -join ', ')"
}
$crlf = @()
foreach ($f in @($sourceFiles) + @(Get-Item (Join-Path $root 'README.md'))) {
    if ([System.IO.File]::ReadAllText($f.FullName).Contains("`r")) { $crlf += $f.FullName.Substring($root.Length + 1) }
}
if ($crlf.Count -gt 0) {
    throw "CRLF line endings (a store would get files that differ from the ones tested): $($crlf -join ', ')"
}

# The old package goes first. It is stale the moment a source file changes, and
# tests\readme_check.php fails on a stale dist/, which would otherwise stop the
# very build that refreshes it. Without a dist/ that check skips with a note.
if (Test-Path $dist) { Remove-Item $dist -Recurse -Force }
if (Test-Path $zip) { Remove-Item $zip -Force }

if (-not $SkipTests) {
    'tests    : running tests\run_all.ps1'
    & powershell -NoProfile -ExecutionPolicy Bypass -File (Join-Path $root 'tests\run_all.ps1') | ForEach-Object { "           $_" }
    if ($LASTEXITCODE -ne 0) { throw 'the tests failed; nothing was built (use -SkipTests to build anyway)' }
}

# --- dist/ ------------------------------------------------------------------
# What goes in the package, and nothing else: no .git, no tests, no tools, no dist.
$topLevel = @('LICENSE', 'README.md')

if (Test-Path $dist) { Remove-Item $dist -Recurse -Force }
New-Item -ItemType Directory -Path $dist -Force | Out-Null

foreach ($f in $topLevel) { Copy-Item (Join-Path $root $f) (Join-Path $dist $f) }

# The whole plugin, in its zc_plugins path, exactly as it must be uploaded.
$distPlugin = Join-Path $dist "zc_plugins\ErrorPages\$version"
New-Item -ItemType Directory -Path (Split-Path $distPlugin -Parent) -Force | Out-Null
Copy-Item $source $distPlugin -Recurse

# --- the zip ----------------------------------------------------------------
if (Test-Path $zip) { Remove-Item $zip -Force }
Add-Type -AssemblyName System.IO.Compression.FileSystem
Add-Type -AssemblyName System.IO.Compression

# Built entry by entry rather than with Compress-Archive, so every path has
# forward slashes (Compress-Archive on Windows PowerShell 5.1 writes
# backslashes, which unpack as one odd file name on Linux) and the count is
# checked.
$files = @(Get-ChildItem $dist -Recurse -File | Sort-Object FullName)
$archive = [System.IO.Compression.ZipFile]::Open($zip, 'Create')
try {
    foreach ($f in $files) {
        $entryName = "$name/" + $f.FullName.Substring($dist.Length + 1).Replace('\', '/')
        [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
            $archive, $f.FullName, $entryName, [System.IO.Compression.CompressionLevel]::Optimal) | Out-Null
    }
} finally {
    $archive.Dispose()
}

# --- read the zip back and compare it with the source ------------------------
$verify = [System.IO.Compression.ZipFile]::OpenRead($zip)
try {
    $entryCount = $verify.Entries.Count
    $md5 = [System.Security.Cryptography.MD5]::Create()
    $bad = @()
    foreach ($entry in $verify.Entries) {
        if ($entry.FullName.Contains('\') -or -not $entry.FullName.StartsWith("$name/")) { $bad += "$($entry.FullName) (path)"; continue }
        $rel = $entry.FullName.Substring($name.Length + 1)
        $origin = if ($rel.StartsWith("zc_plugins/ErrorPages/$version/")) {
            Join-Path $source $rel.Substring("zc_plugins/ErrorPages/$version/".Length).Replace('/', '\')
        } else {
            Join-Path $root $rel.Replace('/', '\')
        }
        if (-not (Test-Path $origin)) { $bad += "$($entry.FullName) (no source file)"; continue }
        $stream = $entry.Open()
        try { $packed = [System.BitConverter]::ToString($md5.ComputeHash($stream)) } finally { $stream.Dispose() }
        $original = [System.BitConverter]::ToString($md5.ComputeHash([System.IO.File]::ReadAllBytes($origin)))
        if ($packed -ne $original) { $bad += "$($entry.FullName) (differs from the source)" }
    }
} finally {
    $verify.Dispose()
}

"dist files : $($files.Count)"
"zip entries: $entryCount"
if ($entryCount -ne $files.Count) { throw "zip is short $($files.Count - $entryCount) file(s)" }
if ($files.Count -ne $sourceFiles.Count + $topLevel.Count) { throw "dist holds $($files.Count) files, expected $($sourceFiles.Count + $topLevel.Count)" }
if ($bad.Count -gt 0) { throw "zip entries that are wrong: $($bad -join '; ')" }
'verified   : every entry matches its source file, byte for byte'
"zip bytes  : $((Get-Item $zip).Length)"
"sha256     : $((Get-FileHash $zip -Algorithm SHA256).Hash.ToLower())"
"md5        : $((Get-FileHash $zip -Algorithm MD5).Hash.ToLower())"
"zip        : $zip"
