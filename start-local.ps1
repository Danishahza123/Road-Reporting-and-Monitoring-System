$ErrorActionPreference = "Stop"
$projectRoot = $PSScriptRoot
$php = "D:\laragon\bin\php\php-8.2.20-Win32-vs16-x64\php.exe"
$aiPython = Join-Path $projectRoot "ai-service\.venv\Scripts\python.exe"
$ollama = Join-Path $env:LOCALAPPDATA "Programs\Ollama\ollama.exe"
$laravelRouter = Join-Path $projectRoot "vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php"

if (-not (Test-Path $php)) { throw "Laragon PHP 8.2.20 was not found at $php" }
if (-not (Test-Path $aiPython)) { throw "AI environment missing. Run ai-service/setup.ps1 first." }
$ollamaProcess = $null
if (Test-Path $ollama) {
    try {
        Invoke-RestMethod -Uri "http://127.0.0.1:11434/api/tags" -TimeoutSec 2 | Out-Null
    } catch {
        $ollamaProcess = Start-Process -FilePath $ollama -ArgumentList "serve" -WindowStyle Hidden -PassThru
    }
} else {
    Write-Warning "Ollama was not found. The AI service will use its built-in fallback recommendations."
}

$aiProcess = $null
$aiHealthUrl = "http://127.0.0.1:8100/health"
try {
    Invoke-RestMethod -Uri $aiHealthUrl -TimeoutSec 2 | Out-Null
} catch {
    $aiProcess = Start-Process `
        -FilePath $aiPython `
        -ArgumentList "-m", "uvicorn", "app:app", "--host", "127.0.0.1", "--port", "8100" `
        -WorkingDirectory (Join-Path $projectRoot "ai-service") `
        -WindowStyle Hidden `
        -PassThru

    $aiReady = $false
    for ($attempt = 0; $attempt -lt 30; $attempt++) {
        Start-Sleep -Seconds 1
        try {
            $health = Invoke-RestMethod -Uri $aiHealthUrl -TimeoutSec 2
            if ($health.status -eq "ready") {
                $aiReady = $true
                break
            }
        } catch {
            if ($aiProcess.HasExited) { break }
        }
    }

    if (-not $aiReady) {
        if ($aiProcess -and -not $aiProcess.HasExited) {
            Stop-Process -Id $aiProcess.Id -Force -ErrorAction SilentlyContinue
        }
        throw "Road Defect AI failed to become ready. Check ai-service/models and ai-service/.venv, then open $aiHealthUrl for details."
    }
}

try {
    Write-Output "Road Defect AI: http://127.0.0.1:8100/health"
    Write-Output "Laravel app:    http://127.0.0.1:8000"
    Write-Output "Press Ctrl+C to stop the local application."
    Push-Location (Join-Path $projectRoot "public")
    try {
        & $php -S 127.0.0.1:8000 $laravelRouter
    } finally {
        Pop-Location
    }
} finally {
    if ($aiProcess) {
        Stop-Process -Id $aiProcess.Id -Force -ErrorAction SilentlyContinue
    }
    if ($ollamaProcess) {
        Stop-Process -Id $ollamaProcess.Id -Force -ErrorAction SilentlyContinue
    }
}
