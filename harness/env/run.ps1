param(
    [Parameter(Mandatory)][ValidateSet('up', 'down', 'engine', 'probe', 'laws', 'browser', 'tenant', 'concurrency', 'migration', 'queue')][string]$Action,
    [ValidatePattern('^[a-z0-9][a-z0-9-]{5,31}$')][string]$RunId,
    [ValidatePattern('^test[A-Za-z0-9]+$')][string]$LawTest
)

$ErrorActionPreference = 'Stop'
if ($Action -ne 'engine' -and !$RunId) {
    throw 'RunId is required for this action.'
}
$compose = Join-Path $PSScriptRoot 'compose.yaml'
$project = 'waimao-harness-' + $RunId

$context = & docker context show
if ($LASTEXITCODE -ne 0) {
    exit $LASTEXITCODE
}
$endpoint = $env:DOCKER_HOST
if (!$endpoint -or $env:DOCKER_CONTEXT) {
    $endpoint = & docker context inspect $context --format '{{.Endpoints.docker.Host}}'
    if ($LASTEXITCODE -ne 0) {
        exit $LASTEXITCODE
    }
}
if ($endpoint -notmatch '^(unix:///|npipe:////\./pipe/)') {
    throw 'Harness requires a local Docker engine socket.'
}
# Pin the checked endpoint so a context switch cannot redirect this run.
$arguments = @('--host', $endpoint, 'compose', '-f', $compose, '-p', $project)
$env:DOCKER_CONTEXT = $null

if ($Action -eq 'engine') {
    & docker --host $endpoint info --format '{{.OSType}}'
    exit $LASTEXITCODE
}

$env:HARNESS_RUN_ID = $RunId
if ($Action -eq 'browser') {
    & docker @arguments exec -T webman php /harness/probe.php http $RunId
    if ($LASTEXITCODE -ne 0) {
        exit $LASTEXITCODE
    }
    $env:HARNESS_DOCKER_ENDPOINT = $endpoint
    Push-Location (Join-Path $PSScriptRoot '../../web/art-design-pro')
    try {
        & pnpm exec playwright test --config playwright.harness.config.ts
        exit $LASTEXITCODE
    } finally {
        Pop-Location
    }
}

if ($Action -eq 'probe') {
    & docker @arguments exec -T webman php /harness/probe.php http $RunId
    exit $LASTEXITCODE
}

if ($Action -in @('migration', 'queue')) {
    & docker @arguments exec -T webman php tests/Harness/profile-fixture.php $Action
    exit $LASTEXITCODE
}

if ($Action -in @('laws', 'tenant', 'concurrency')) {
    & docker @arguments exec -T webman php /harness/probe.php http $RunId
    if ($LASTEXITCODE -ne 0) {
        exit $LASTEXITCODE
    }
    $evidence = Join-Path $PSScriptRoot "../../.harness-artifacts/$RunId"
    $null = New-Item -ItemType Directory -Path $evidence -Force
    $junit = if ($LawTest) { "$LawTest.xml" } else { "$Action.xml" }
    $testArguments = @('--log-junit', "/tmp/$junit")
    switch ($Action) {
        'tenant' {
            & docker @arguments exec -T webman php tests/Harness/profile-fixture.php tenant
            if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
            $testArguments += 'tests/Http/TenantIsolationHttpTest.php'
        }
        'concurrency' {
            $testArguments += @('tests/Integration/WarehouseStockConcurrencyTest.php', 'tests/Integration/ReportExportTaskConcurrencyTest.php')
        }
        'laws' {
            if ($LawTest) { $testArguments += @('--filter', "::$LawTest$") }
            $testArguments += @('tests/Harness', 'tests/Integration/WarehouseStockConcurrencyTest.php')
        }
    }
    # Keep the existing PHPUnit bootstrap pointed at the endpoints verified above.
    & docker @arguments exec -T -e RUN_HTTP_TESTS=1 -e RUN_DB_TESTS=1 webman sh -ec '
        export TEST_DB_HOST="$DB_HOST" TEST_DB_DATABASE="$DB_DATABASE" TEST_DB_USERNAME="$DB_USERNAME" TEST_DB_PASSWORD="$DB_PASSWORD"
        exec php vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php --fail-on-skipped "$@"
    ' phpunit @testArguments
    $testResult = $LASTEXITCODE
    & docker @arguments cp "webman:/tmp/$junit" (Join-Path $evidence $junit)
    $testResult = [Math]::Max($testResult, $LASTEXITCODE)
    if ($Action -eq 'tenant') {
        & docker @arguments exec -T webman php tests/Harness/profile-fixture.php tenant-cleanup
        $testResult = [Math]::Max($testResult, $LASTEXITCODE)
    }
    exit $testResult
}

if ($Action -eq 'down') {
    & docker @arguments down --volumes
    exit $LASTEXITCODE
}

& docker @arguments up --build --wait --wait-timeout 180 --detach
$result = $LASTEXITCODE
if ($result -ne 0) {
    & docker @arguments logs --no-color --tail 100
    & docker @arguments down --volumes
}
exit $result
