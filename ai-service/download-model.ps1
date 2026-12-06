$ErrorActionPreference = "Stop"
$modelDirectory = Join-Path $PSScriptRoot "models"
$modelPath = Join-Path $modelDirectory "road-defects-yolov8.pt"
$modelUrl = "https://huggingface.co/vinothvikas1987/pothole-detection-yolov8/resolve/main/best.pt"

New-Item -ItemType Directory -Force -Path $modelDirectory | Out-Null
Invoke-WebRequest -Uri $modelUrl -OutFile $modelPath
Write-Output "Downloaded YOLOv8 road-defect weights to $modelPath"

