param(
    [Parameter(Mandatory)][string]$Checkout,
    [Parameter(Mandatory)][ValidateSet('pr', 'release')][string]$Profile,
    [Parameter(Mandatory)][ValidatePattern('^[a-f0-9]{40}$')][string]$BaseSha,
    [Parameter(Mandatory)][ValidatePattern('^[a-f0-9]{40}$')][string]$CandidateSha
)

$ErrorActionPreference = 'Stop'
$root = (Resolve-Path -LiteralPath $Checkout).Path
Push-Location $root
try {
    $head = & git rev-parse HEAD
    if ($LASTEXITCODE -ne 0 -or $head -cne $CandidateSha) { throw 'Checkout does not match the CI candidate SHA.' }
    & git merge-base --is-ancestor $BaseSha $CandidateSha
    if ($LASTEXITCODE -ne 0) { throw 'CI candidate does not include the trusted base.' }
    $dirty = & git status --porcelain=v1 --untracked-files=normal
    if ($LASTEXITCODE -ne 0 -or $dirty) { throw 'CI requires a clean checkout.' }

    # Read policy from the trusted base before running any candidate PHP or npm code.
    $basePolicy = & git show "${BaseSha}:harness/policy.json"
    if ($LASTEXITCODE -ne 0) { throw 'The protected base has no Harness policy.' }
    $paths = ($basePolicy | Out-String | ConvertFrom-Json).protectedPaths
    if (!$paths) { throw 'The protected base has no protected paths.' }
    $pathspecs = $paths | ForEach-Object { ':(top,glob)' + $_ }
    $protected = & git diff --no-renames --name-only $BaseSha $CandidateSha -- @pathspecs
    if ($LASTEXITCODE -ne 0 -or $protected) { throw ('Protected changes require maintainer integration. ' + ($protected -join ', ')) }

    $verifyOutput = [System.Collections.Generic.List[string]]::new()
    & php harness/bin/harness verify "--profile=$Profile" | ForEach-Object {
        [void]$verifyOutput.Add($_)
        Write-Host $_
    }
    $verifyExit = $LASTEXITCODE
    $runPath = $verifyOutput | Select-Object -First 1
    if (!$runPath -or $runPath -notmatch '[\\/]\.harness-artifacts[\\/]([a-z0-9-]+)$') {
        throw 'Verification did not publish a run directory.'
    }
    $report = ".harness-artifacts/$($Matches[1])/report.json"
    $env:HARNESS_BASE_SHA = $BaseSha
    $env:HARNESS_EXPECTED_SHA = $CandidateSha
    $env:HARNESS_REPORT_SHA256 = (Get-FileHash -Algorithm SHA256 -LiteralPath $report).Hash.ToLowerInvariant()
    & php harness/bin/harness gate "--profile=$Profile" "--report=$report"
    exit ([Math]::Max($verifyExit, $LASTEXITCODE))
} finally {
    Pop-Location
}
