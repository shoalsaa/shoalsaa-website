#Requires -Version 7
# Packages site-report-plugin/ as a WordPress plugin ZIP:
#   build/shoalsaa-site-report.zip
#     shoalsaa-site-report/
#       shoalsaa-site-report.php, uninstall.php, readme.txt, includes/...
# Install it with WP Admin > Plugins > Add Plugin > Upload Plugin.
# CI runs this same script (.github/workflows/ci.yml). See docs/deploy.md.
# Needs PowerShell 7: Windows PowerShell 5.1's Compress-Archive can write
# backslashes into ZIP paths, which breaks installs on Linux hosts.

$ErrorActionPreference = "Stop"

Write-Host ""
Write-Host "Shoals AA Site Report Plugin Packager"
Write-Host "======================================"
Write-Host ""

$ProjectRoot = $PSScriptRoot
$SourceFolderName = "site-report-plugin"
# The folder name inside the ZIP becomes wp-content/plugins/<name>/ and the
# plugin's identity in WordPress. Never change it: a different name installs
# a second copy instead of replacing the first.
$PackageFolderName = "shoalsaa-site-report"
$MainPluginFile = "shoalsaa-site-report.php"
$ZipName = "shoalsaa-site-report.zip"

$PluginSource = Join-Path $ProjectRoot $SourceFolderName
$MainPluginPath = Join-Path $PluginSource $MainPluginFile

$BuildRoot = Join-Path $ProjectRoot "build"
$StageRoot = Join-Path $BuildRoot "stage"
$StagePlugin = Join-Path $StageRoot $PackageFolderName
$ZipFile = Join-Path $BuildRoot $ZipName

# Validate source folder and main plugin file.

if (-not (Test-Path -LiteralPath $PluginSource -PathType Container)) {
    throw "Plugin source folder not found: $PluginSource"
}

if (-not (Test-Path -LiteralPath $MainPluginPath -PathType Leaf)) {
    throw "Main plugin file not found: $MainPluginPath"
}

if (-not (Select-String -LiteralPath $MainPluginPath -Pattern "Plugin Name:" -Quiet)) {
    throw "WordPress Plugin Name header not found in $MainPluginFile"
}

Write-Host "Plugin source:"
Write-Host "  $PluginSource"
Write-Host ""

# Read the Version header and check it matches SHOALSAA_SITE_REPORT_VERSION.

$VersionMatch = Select-String -LiteralPath $MainPluginPath `
    -Pattern '^\s*\*?\s*Version:\s*(.+?)\s*$' | Select-Object -First 1
if (-not $VersionMatch) {
    throw "No Version header found in $MainPluginFile"
}
$Version = $VersionMatch.Matches[0].Groups[1].Value.Trim()

$ConstantMatch = Select-String -LiteralPath $MainPluginPath `
    -Pattern "define\(\s*'SHOALSAA_SITE_REPORT_VERSION',\s*'([^']+)'" | Select-Object -First 1
if ($ConstantMatch -and $ConstantMatch.Matches[0].Groups[1].Value -ne $Version) {
    throw "Version header ($Version) and SHOALSAA_SITE_REPORT_VERSION ($($ConstantMatch.Matches[0].Groups[1].Value)) differ."
}

Write-Host "Plugin version:"
Write-Host "  $Version"
Write-Host ""

# Remove the previous build.

if (Test-Path -LiteralPath $BuildRoot) {
    Write-Host "Removing previous build..."
    Remove-Item -LiteralPath $BuildRoot -Recurse -Force
}

New-Item -ItemType Directory -Path $StagePlugin -Force | Out-Null

# Copy the plugin's contents into the staging plugin folder.

Write-Host "Copying plugin files..."

Get-ChildItem -LiteralPath $PluginSource -Force |
    Copy-Item -Destination $StagePlugin -Recurse -Force

# Remove files that do not belong on a site. README.md is the developer
# note for this repository; readme.txt is the WordPress readme and ships.

$ExcludeNames = @(
    "README.md"
    ".git"
    ".github"
    ".vscode"
    "node_modules"
    "tests"
    "coverage"
    ".env"
    ".env.local"
    ".DS_Store"
    "Thumbs.db"
    "phpunit.xml"
    "phpunit.xml.dist"
    "phpcs.xml"
    "phpcs.xml.dist"
)

$ItemsToRemove = Get-ChildItem -LiteralPath $StagePlugin -Recurse -Force |
    Where-Object { $ExcludeNames -ccontains $_.Name } |
    Sort-Object { $_.FullName.Length } -Descending

foreach ($Item in $ItemsToRemove) {
    if (Test-Path -LiteralPath $Item.FullName) {
        Write-Host "Removing: $($Item.FullName)"
        Remove-Item -LiteralPath $Item.FullName -Recurse -Force
    }
}

# Confirm the staged copy contains the main plugin file.

if (-not (Test-Path -LiteralPath (Join-Path $StagePlugin $MainPluginFile) -PathType Leaf)) {
    throw "Main plugin file is missing from the staging directory."
}

# Create the ZIP. Compressing $StagePlugin preserves the top-level folder.

Write-Host ""
Write-Host "Creating WordPress plugin ZIP..."

Compress-Archive -LiteralPath $StagePlugin -DestinationPath $ZipFile `
    -CompressionLevel Optimal -Force

if (-not (Test-Path -LiteralPath $ZipFile -PathType Leaf)) {
    throw "ZIP creation failed."
}

# Check the archive: every entry under shoalsaa-site-report/, forward
# slashes only, main plugin file at the top of that folder.

Add-Type -AssemblyName System.IO.Compression.FileSystem
$Archive = [System.IO.Compression.ZipFile]::OpenRead($ZipFile)
try {
    $Entries = @($Archive.Entries | ForEach-Object { $_.FullName })
}
finally {
    $Archive.Dispose()
}

$BadEntries = @($Entries | Where-Object { $_ -match '\\' -or -not $_.StartsWith("$PackageFolderName/") })
if ($BadEntries.Count -gt 0) {
    throw "ZIP has entries outside $PackageFolderName/ or with backslashes: $($BadEntries -join ', ')"
}
if ($Entries -notcontains "$PackageFolderName/$MainPluginFile") {
    throw "ZIP does not contain $PackageFolderName/$MainPluginFile"
}

$ZipSizeKB = [math]::Round((Get-Item -LiteralPath $ZipFile).Length / 1KB, 1)

Write-Host ""
Write-Host "SUCCESS"
Write-Host "======="
Write-Host ""
Write-Host "Plugin version: $Version"
Write-Host "Created: $ZipFile"
Write-Host "ZIP size: $ZipSizeKB KB"
Write-Host ""
Write-Host "Archive contents:"
$Entries | Sort-Object | ForEach-Object { Write-Host "  $_" }
Write-Host ""
Write-Host "Ready for WordPress Admin > Plugins > Add Plugin > Upload Plugin"

if ($env:GITHUB_OUTPUT) {
    "version=$Version" | Out-File -FilePath $env:GITHUB_OUTPUT -Append -Encoding utf8
}
