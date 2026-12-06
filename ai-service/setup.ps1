$ErrorActionPreference = "Stop"

Push-Location $PSScriptRoot
try {
    $pythonCandidates = @(
        (Get-Command python -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source -ErrorAction SilentlyContinue),
        "$env:LOCALAPPDATA\Programs\Python\Python312\python.exe",
        "$env:LOCALAPPDATA\Programs\Python\Python311\python.exe"
    ) | Where-Object { $_ -and (Test-Path $_) -and $_ -notmatch 'WindowsApps' }

    $python = $pythonCandidates | Select-Object -First 1
    if (-not $python) {
        throw "Python 3.11 or 3.12 was not found. Install Python and rerun setup.ps1."
    }

    & $python -m venv .venv
    & .\.venv\Scripts\python.exe -m pip install --upgrade pip
    & .\.venv\Scripts\python.exe -m pip install -r requirements.txt
    & .\download-model.ps1
} finally {
    Pop-Location
}
