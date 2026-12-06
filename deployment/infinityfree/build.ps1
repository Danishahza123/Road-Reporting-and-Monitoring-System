param(
    [string]$Php = 'D:/laragon/bin/php/php-8.3.36-Win32-vs16-x64/php.exe',
    [string]$Composer = 'C:/ProgramData/ComposerSetup/bin/composer.phar'
)
$ErrorActionPreference = 'Stop'
$repo = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$output = Join-Path $PSScriptRoot ('builds/' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
$stage = Join-Path $output 'htdocs'
New-Item -ItemType Directory -Path $stage -Force | Out-Null

foreach ($directory in @('app', 'config', 'resources', 'routes', 'vendor')) {
    Copy-Item -LiteralPath (Join-Path $repo $directory) -Destination $stage -Recurse
}
foreach ($file in @('artisan', 'composer.json', 'composer.lock')) {
    Copy-Item -LiteralPath (Join-Path $repo $file) -Destination $stage
}
New-Item -ItemType Directory -Path (Join-Path $stage 'bootstrap') | Out-Null
Copy-Item -LiteralPath (Join-Path $repo 'bootstrap/app.php') -Destination (Join-Path $stage 'bootstrap/app.php')
New-Item -ItemType Directory -Path (Join-Path $stage 'database') | Out-Null
Copy-Item -LiteralPath (Join-Path $repo 'database/migrations') -Destination (Join-Path $stage 'database') -Recurse
# Enumerate public explicitly so Windows storage junctions are never followed.
New-Item -ItemType Directory -Path (Join-Path $stage 'public') | Out-Null
Get-ChildItem -LiteralPath (Join-Path $repo 'public') -Force | Where-Object {
    $_.Name -notin @('storage', 'hot', 'index.html', 'settings.json') -and
    -not ($_.Attributes -band [IO.FileAttributes]::ReparsePoint)
} | ForEach-Object { Copy-Item -LiteralPath $_.FullName -Destination (Join-Path $stage 'public') -Recurse -Force }

foreach ($directory in @('bootstrap/cache', 'storage/app/public/report-proofs', 'storage/app/public/report-resolutions','storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs')) {
    New-Item -ItemType Directory -Path (Join-Path $stage $directory) -Force | Out-Null
    # Some upload/unzip tools discard empty directories. Keep them nonempty.
    [IO.File]::WriteAllText((Join-Path $stage "$directory/keep.txt"), 'This file preserves a required Laravel directory during upload.')
}
Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'root.htaccess') -Destination (Join-Path $stage '.htaccess')
Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'production.env.example') -Destination (Join-Path $stage '.env')

Push-Location $stage
try {
    & $Php $Composer install --no-dev --prefer-dist --no-interaction --no-scripts
    if ($LASTEXITCODE -ne 0) { throw 'Production dependency installation failed.' }
    & $Php artisan key:generate --force
    if ($LASTEXITCODE -ne 0) { throw 'Key generation failed.' }
    & $Php $Composer check-platform-reqs --no-dev
    if ($LASTEXITCODE -ne 0) { throw 'Platform check failed.' }
    & $Php artisan route:list --except-vendor
    if ($LASTEXITCODE -ne 0) { throw 'Application boot failed.' }
} finally { Pop-Location }

$largePhp = Get-ChildItem -LiteralPath $stage -Recurse -File -Filter '*.php' | Where-Object Length -gt 1MB
if ($largePhp) { throw ('PHP files exceed the host limit: ' + ($largePhp.FullName -join ', ')) }
$archive = Join-Path $output 'roadreportuitm-upload.zip'
# ZipArchive includes dotfiles and empty directories, with portable slash paths.
$zipScript = @'
<?php
[$script, $source, $destination] = $argv;
$zip = new ZipArchive();
if ($zip->open($destination, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    throw new RuntimeException('Cannot create upload ZIP');
}
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
foreach ($iterator as $item) {
    $name = str_replace('\\', '/', substr($item->getPathname(), strlen($source) + 1));
    if ($item->isLink()) throw new RuntimeException('Unexpected symlink');
    if ($item->isDir()) $zip->addEmptyDir($name);
    else $zip->addFile($item->getPathname(), $name);
}
$zip->close();
echo 'Upload ZIP created.', PHP_EOL;
'@
$zipHelper = Join-Path $output 'zip.php'
[IO.File]::WriteAllText($zipHelper, $zipScript)
& $Php $zipHelper $stage $archive
if ($LASTEXITCODE -ne 0) { throw 'Packaging failed.' }
Get-Item -LiteralPath $archive | Select-Object FullName, Length
