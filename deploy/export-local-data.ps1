<#
  Exports your local MySQL database (dmeas_db) + uploaded avatars & incident evidence
  into deploy/local-data-bundle.tar.gz (gitignored, never pushed to GitHub).
  Excludes ephemeral/session/push-device tables for safety.
#>
$ErrorActionPreference = 'Stop'
$deployDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$rootDir   = Split-Path -Parent $deployDir
$envFile   = Join-Path $rootDir 'web\.env'

if (-not (Test-Path $envFile)) { throw "web\.env not found at $envFile" }

# Read DB credentials from web/.env without printing secrets
$cfg = @{}
Get-Content $envFile | ForEach-Object {
    if ($_ -match '^\s*([A-Z0-9_]+)=(.*)$') {
        $v = $matches[2].Trim()
        if (($v.StartsWith('"') -and $v.EndsWith('"')) -or ($v.StartsWith("'") -and $v.EndsWith("'"))) {
            $v = $v.Substring(1, $v.Length - 2)
        }
        $cfg[$matches[1]] = $v
    }
}

$dbHost = if ($cfg['DB_HOST']) { $cfg['DB_HOST'] } else { '127.0.0.1' }
$dbPort = if ($cfg['DB_PORT']) { $cfg['DB_PORT'] } else { '3306' }
$dbName = if ($cfg['DB_DATABASE']) { $cfg['DB_DATABASE'] } else { 'dmeas_db' }
$dbUser = if ($cfg['DB_USERNAME']) { $cfg['DB_USERNAME'] } else { 'dmeas_app' }
$dbPass = $cfg['DB_PASSWORD']

# Find mysqldump.exe
$dumpCmd = Get-Command mysqldump -ErrorAction SilentlyContinue
$mysqldump = if ($dumpCmd) { $dumpCmd.Source } else {
    @(Get-ChildItem 'C:\Program Files\MySQL','C:\xampp\mysql\bin','C:\laragon\bin\mysql' -Recurse -Filter mysqldump.exe -ErrorAction SilentlyContinue |
      Select-Object -First 1 -ExpandProperty FullName)[0]
}
if (-not $mysqldump) { throw 'mysqldump.exe not found. Install MySQL client tools or add mysqldump to PATH.' }

$stage = Join-Path $deployDir '_bundle_stage'
if (Test-Path $stage) { Remove-Item $stage -Recurse -Force }
New-Item -ItemType Directory (Join-Path $stage 'private') -Force | Out-Null

$sqlPath = Join-Path $stage 'dmeas_db.sql'

# Exclude ephemeral runtime & device-specific tables; keep all users, roles, incidents, resources, teams, etc.
$ignoreTables = @(
    'migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches',
    'password_reset_tokens', 'push_devices', 'push_deliveries'
) | ForEach-Object { "--ignore-table=$dbName.$_" }

Write-Host "Exporting MySQL database '$dbName'..." -ForegroundColor Cyan
$env:MYSQL_PWD = $dbPass
try {
    & $mysqldump --host=$dbHost --port=$dbPort --user=$dbUser `
        --single-transaction --no-tablespaces --hex-blob --default-character-set=utf8mb4 `
        --skip-comments @ignoreTables $dbName --result-file=$sqlPath
    if ($LASTEXITCODE -ne 0) { throw "mysqldump exited with code $LASTEXITCODE" }
} finally {
    Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue
}

# Copy uploaded profile avatars and incident evidence media
$privSrc = Join-Path $rootDir 'web\storage\app\private'
foreach ($folder in 'dmeas-avatars', 'incident-evidence') {
    $src = Join-Path $privSrc $folder
    if (Test-Path $src) {
        Write-Host "Bundling uploaded media: $folder..." -ForegroundColor Cyan
        Copy-Item $src (Join-Path $stage "private\$folder") -Recurse -Force
    }
}

$bundle = Join-Path $deployDir 'local-data-bundle.tar.gz'
if (Test-Path $bundle) { Remove-Item $bundle -Force }
tar -czf $bundle -C $stage .
Remove-Item $stage -Recurse -Force

$sizeMb = [math]::Round((Get-Item $bundle).Length / 1MB, 2)
Write-Host "Done! Created: $bundle ($sizeMb MB)" -ForegroundColor Green
Write-Host "NOTE: This file is gitignored so your accounts/data stay private. Upload it directly to deploy/ on your host."
