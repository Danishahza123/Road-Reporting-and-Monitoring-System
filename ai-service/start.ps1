$ErrorActionPreference = "Stop"
$venvPython = Join-Path $PSScriptRoot ".venv\Scripts\python.exe"

if (-not (Test-Path $venvPython)) {
    throw "Python environment not found. Run setup.ps1 first."
}

Push-Location $PSScriptRoot
try {
    & $venvPython -m uvicorn app:app --host 127.0.0.1 --port 8100
} finally {
    Pop-Location
}

