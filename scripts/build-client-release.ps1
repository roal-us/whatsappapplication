param(
    [Parameter(Mandatory = $true)][string]$Destination,
    [string]$EncodedSource,
    [switch]$IncludeVendor
)

$ErrorActionPreference = 'Stop'
$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$destinationPath = [System.IO.Path]::GetFullPath($Destination)
if ($destinationPath -eq $projectRoot -or $destinationPath.StartsWith($projectRoot + [System.IO.Path]::DirectorySeparatorChar)) {
    throw 'Destination must be outside the project directory.'
}
if (Test-Path -LiteralPath $destinationPath) {
    throw "Destination already exists: $destinationPath"
}

$excludedDirectories = @('.git', '.github', '.idea', '.vscode', 'node_modules', 'tests', 'docs', 'scripts')
$excludedFiles = @('.env', '.env.testing', 'phpunit.xml', 'pint.json', 'README.md')
$null = New-Item -ItemType Directory -Path $destinationPath

Get-ChildItem -LiteralPath $projectRoot -Force | Where-Object {
    $excludedDirectories -notcontains $_.Name -and $excludedFiles -notcontains $_.Name -and ($IncludeVendor -or $_.Name -ne 'vendor')
} | ForEach-Object {
    Copy-Item -LiteralPath $_.FullName -Destination $destinationPath -Recurse
}

if ($EncodedSource) {
    $encodedPath = (Resolve-Path $EncodedSource).Path
    foreach ($folder in @('app', 'bootstrap', 'config', 'routes')) {
        $source = Join-Path $encodedPath $folder
        if (-not (Test-Path -LiteralPath $source)) { throw "Encoded source is missing: $source" }
        $target = Join-Path $destinationPath $folder
        if (Test-Path -LiteralPath $target) { Remove-Item -LiteralPath $target -Recurse -Force }
        Copy-Item -LiteralPath $source -Destination $target -Recurse
    }
} else {
    Write-Warning 'This release contains readable PHP. Supply -EncodedSource from ionCube or SourceGuardian for source protection.'
}

$clientLicensePath = Join-Path $destinationPath 'storage\app\license'
$issuerPath = Join-Path $destinationPath 'storage\app\license-issuer'
if (Test-Path -LiteralPath $clientLicensePath) { Remove-Item -LiteralPath $clientLicensePath -Recurse -Force }
if (Test-Path -LiteralPath $issuerPath) { Remove-Item -LiteralPath $issuerPath -Recurse -Force }
Write-Host "Client release created at $destinationPath"
