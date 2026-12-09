$ErrorActionPreference = 'Stop'

$phpCommand = Get-Command php -ErrorAction SilentlyContinue
if ($phpCommand) {
    $php = $phpCommand.Source
} else {
    $php = 'C:\xampp\php\php.exe'
}

if (-not (Test-Path -LiteralPath $php)) {
    throw 'PHP CLI was not found. Add php.exe to PATH or install it at C:\xampp\php\php.exe.'
}

$testFiles = Get-ChildItem -LiteralPath $PSScriptRoot -Filter '*_test.php' -File | Sort-Object Name
$failed = 0
foreach ($testFile in $testFiles) {
    Write-Output ('--- ' + $testFile.Name + ' ---')
    & $php $testFile.FullName
    if ($LASTEXITCODE -ne 0) {
        $failed++
    }
}

Write-Output ('Test scripts=' + $testFiles.Count)
Write-Output ('Failed scripts=' + $failed)
if ($failed -gt 0) {
    exit 1
}
