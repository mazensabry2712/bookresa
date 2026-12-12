[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$RepoRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$Php = Join-Path $env:USERPROFILE '.config\herd\bin\php.bat'
$Pest = Join-Path $RepoRoot 'vendor\pestphp\pest\bin\pest'

$EnvironmentNames = @(
    'BOOKRESA_TEST_DB_DRIVER',
    'BOOKRESA_MARIADB_EXPECTED_VERSION',
    'BOOKRESA_MARIADB_TEST_HOST',
    'BOOKRESA_MARIADB_TEST_PORT',
    'BOOKRESA_MARIADB_TEST_DATABASE',
    'BOOKRESA_MARIADB_TEST_USERNAME',
    'BOOKRESA_MARIADB_TEST_PASSWORD'
)

$OriginalEnvironment = @{}
foreach ($Name in $EnvironmentNames) {
    $Current = Get-Item -Path "Env:$Name" -ErrorAction SilentlyContinue
    $OriginalEnvironment[$Name] = if ($null -eq $Current) { $null } else { $Current.Value }
}

$ExitCode = 0
Push-Location $RepoRoot

try {
    if (-not (Test-Path -LiteralPath '.git') -or -not (Test-Path -LiteralPath 'artisan')) {
        throw 'The resolved folder is not the BookResa Laravel repository.'
    }

    if (-not (Test-Path -LiteralPath $Php)) {
        throw "Laravel Herd PHP CLI was not found: $Php"
    }

    if (-not (Test-Path -LiteralPath $Pest)) {
        throw "Pest executable was not found. Run composer install first: $Pest"
    }

    if (-not (Test-Path -LiteralPath 'phpunit.mariadb.xml')) {
        throw 'The dedicated phpunit.mariadb.xml configuration is missing.'
    }

    if (-not (Test-Path -LiteralPath 'scripts/testing/run-mariadb-concurrency.php')) {
        throw 'The multi-process MariaDB concurrency harness is missing.'
    }

    $HostName = ([string]$env:BOOKRESA_MARIADB_TEST_HOST).Trim()
    $Database = ([string]$env:BOOKRESA_MARIADB_TEST_DATABASE).Trim()
    $Username = ([string]$env:BOOKRESA_MARIADB_TEST_USERNAME).Trim()
    $Port = ([string]$env:BOOKRESA_MARIADB_TEST_PORT).Trim()

    if ([string]::IsNullOrWhiteSpace($Port)) {
        $Port = '3307'
    }

    if (@('127.0.0.1', '::1') -notcontains $HostName) {
        throw 'MariaDB tests allow only loopback IPs 127.0.0.1 and ::1. Remote database hosts are blocked.'
    }

    if ($Database -notmatch '^bookresa_test_[a-z0-9_]+$') {
        throw 'Use a dedicated disposable database named bookresa_test_*; all other database names are blocked.'
    }

    if ($Username -notmatch '^bookresa_test_[a-z0-9_]+$') {
        throw 'Use a dedicated local test user named bookresa_test_*; root and application users are blocked.'
    }

    if ([string]::IsNullOrWhiteSpace($env:BOOKRESA_MARIADB_TEST_PASSWORD)) {
        throw 'Set BOOKRESA_MARIADB_TEST_PASSWORD to a unique local test-user password.'
    }

    $PortNumber = 0
    if (-not [int]::TryParse($Port, [ref]$PortNumber) -or $PortNumber -lt 1 -or $PortNumber -gt 65535) {
        throw 'BOOKRESA_MARIADB_TEST_PORT must be a valid TCP port.'
    }

    & $Php -r "exit(extension_loaded('pdo_mysql') ? 0 : 1);"
    if ($LASTEXITCODE -ne 0) {
        throw 'The selected Herd PHP CLI does not have pdo_mysql enabled.'
    }

    $env:BOOKRESA_TEST_DB_DRIVER = 'mariadb'
    $env:BOOKRESA_MARIADB_EXPECTED_VERSION = '12.3.4'
    $env:BOOKRESA_MARIADB_TEST_HOST = $HostName
    $env:BOOKRESA_MARIADB_TEST_PORT = $Port
    $env:BOOKRESA_MARIADB_TEST_DATABASE = $Database
    $env:BOOKRESA_MARIADB_TEST_USERNAME = $Username

    Write-Host ''
    Write-Host 'BookResa MariaDB 12.3.4 integration suite'
    Write-Host ('Host: ' + $HostName + ':' + $Port)
    Write-Host ('Database: ' + $Database)
    Write-Host 'Password: [not displayed]'
    Write-Host ''
    Write-Host 'Laravel RefreshDatabase migrations will run against this dedicated disposable local database.'
    Write-Host 'Never use an existing application database or any production connection.'
    Write-Host ''

    & $Php $Pest --configuration=phpunit.mariadb.xml
    if ($LASTEXITCODE -ne 0) {
        throw "MariaDB integration tests failed with exit code $LASTEXITCODE."
    }

    Write-Host ''
    Write-Host 'MariaDB Unit/Feature suite passed.'
    Write-Host ''
    Write-Host 'Running real multi-process booking, invoice, Outbox and InnoDB deadlock checks...'

    & $Php 'scripts/testing/run-mariadb-concurrency.php'
    if ($LASTEXITCODE -ne 0) {
        throw "MariaDB concurrency checks failed with exit code $LASTEXITCODE."
    }

    Write-Host ''
    Write-Host 'All MariaDB 12.3.4 integration and concurrency checks passed.'
}
catch {
    Write-Error $_
    $ExitCode = 1
}
finally {
    foreach ($Name in $EnvironmentNames) {
        $OriginalValue = $OriginalEnvironment[$Name]
        if ($null -eq $OriginalValue) {
            Remove-Item -Path "Env:$Name" -ErrorAction SilentlyContinue
        } else {
            Set-Item -Path "Env:$Name" -Value $OriginalValue
        }
    }

    Pop-Location
}

if ($ExitCode -ne 0) {
    exit $ExitCode
}
