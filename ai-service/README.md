# Road Defect AI Service

This local FastAPI service runs custom YOLOv8 road-distress detection and uses Ollama to turn the detections into structured report text and preliminary maintenance recommendations.

## Detection classes

- `D00` — Longitudinal Crack
- `D10` — Transverse Crack
- `D20` — Alligator/Fatigue Crack
- `D40` — Pothole
- `OTHER` — Other Road Distress

The default checkpoint is the Apache-2.0 `vinothvikas1987/pothole-detection-yolov8` YOLOv8s model. It is intended for advisory screening, performs best on well-lit drone/dashcam images, and must not replace an on-site pavement inspection.

## Setup

1. Install Python 3.11 or 3.12 and Ollama for Windows.
2. From this directory, run `./setup.ps1`.
3. Pull the local language model with `ollama pull llama3.2:3b`.
4. Start Ollama, then run `./start.ps1` in a separate terminal.
5. Check `http://127.0.0.1:8100/health`.

Set `YOLO_DEVICE=0` for the first CUDA GPU after installing a compatible PyTorch/CUDA build. CPU is the safe default.

The service returns deterministic fallback recommendations if Ollama is unavailable unless `OLLAMA_REQUIRED=true` is set.

## Improving classification with verified data

The current checkpoint records original validation precision 0.662, recall 0.583,
and mAP50-95 0.345. These are its publisher's embedded metrics, not measurements
on this website's photos. Confidence scores are not measured accuracy.
Increasing resolution alone did not fix the missed pothole in the local sample.

Prepare a YOLO detection dataset using `dataset.example.yaml`. Annotate each
visible defect with a bounding box and the correct class ID. Include local phone
photos, different distances and lighting, and intact roads with empty label files.
Do not use Other as a label for a known pothole or crack. Review labels manually.
Put images in `images/train`, `images/val`, `images/test` and matching `.txt` labels
in `labels/train`, `labels/val`, `labels/test`. Each annotation line is
`class_id center_x center_y width height`, with coordinates normalized to 0-1.
Keep photos of the same location or video sequence together in one split to avoid
leaking near-duplicates into validation/test. Reserve test data for final comparison.

From `ai-service`, train a separate candidate:

```powershell
./.venv/Scripts/python.exe train_model.py --data D:/road-defect-dataset/data.yaml
```

The script automatically selects CUDA when PyTorch supports it and otherwise
uses CPU. An NVIDIA GPU alone is insufficient if the installed PyTorch build is
CPU-only. You can explicitly select `--device cpu` or `--device 0`.
CPU training on the full dataset can take substantially longer than GPU training.
Close Ollama first if GPU memory is insufficient, or use
`--device cpu` (slower). The command compares the original and candidate weights
on the same held-out test split and writes confusion matrices and
`.runtime/training/comparison.json`. To compare already trained weights:

```powershell
./.venv/Scripts/python.exe train_model.py --data D:/road-defect-dataset/data.yaml --candidate D:/models/best.pt
```

Review per-class results, missed defects, false positives on intact roads, and
response time before deployment. The script never replaces the live model.
Only after evaluation, set `YOLO_MODEL_PATH` to the chosen candidate and restart
the Python service. Existing website reports are unaffected.

Reference: https://docs.ultralytics.com/modes/val/

## CUDA training environment on this Windows laptop

Use `.venv-training` for NVIDIA GPU training; `.venv` is the separate live AI
service environment. The training environment uses CUDA-enabled torch and
torchvision wheels from `https://download.pytorch.org/whl/cu128`. Verify it with:

```powershell
./.venv-training/Scripts/python.exe -c "import torch; print(torch.__version__, torch.cuda.is_available()); print(torch.cuda.get_device_name(0))"
./.venv-training/Scripts/python.exe train_model.py --data .runtime/rdd2022-ready/data.yaml --device 0 --batch 2
```

Keep the laptop plugged in and awake during training. Ollama's loaded model uses
much of the 4 GB GPU memory; run `ollama stop llama3.2:3b` before training. The
website will use fallback recommendations while Ollama's model is unloaded.
If it loads again during training, stop Ollama for the training session. Restart
Ollama afterwards to restore generated recommendations. Do not run the CPU and
GPU training jobs simultaneously. Use `--batch 1` if GPU training runs out of memory.

## Official RDD2022 archive

### Stopping and continuing training

Wait until a complete epoch, including validation, has saved `weights/last.pt`
inside the active `.runtime/training/candidate*` directory. Press Ctrl+C once in
the training terminal and wait for the process to exit before shutting down.
Progress since the last completed epoch is lost. If no checkpoint exists yet,
stopping means restarting the first epoch. Resume from the project root with:

```powershell
& ai-service/.venv-training/Scripts/python.exe ai-service/train_model.py --data ai-service/.runtime/rdd2022-ready/data.yaml --device 0 --batch 2 --resume
```

This selects the most recently saved `last.pt`; use `--resume PATH/TO/last.pt` to
select a specific run. It restores the saved optimizer and completed epoch count
and continues toward the original total epochs.

`prepare_rdd2022.py` accepts the inner `RDD2022_released_through_CRDDC2022.zip`
from the Figshare download (containing seven country ZIPs):

```powershell
./.venv/Scripts/python.exe prepare_rdd2022.py .runtime/rdd2022-source.zip --output .runtime/rdd2022-ready
./.venv/Scripts/python.exe train_model.py --data .runtime/rdd2022-ready/data.yaml
```

Use a new output directory for each conversion. Conversion verifies image sizes,
maps D00/D10/D20/D40 to IDs 0/1/2/3, preserves negative examples, removes exact
duplicates, excludes whole images containing unsupported classes, and excludes
invalid boxes. The exclusion counts appear in `summary.json`. It ignores the
official unlabelled challenge test images and splits annotated training images
by country and blocks of 100 sequence IDs. This reduces adjacent-frame leakage
but still requires review for shared locations and near-duplicates.

The training tool supports this four-class dataset as well as the original
five-class dataset. In a four-class comparison, the baseline's Other predictions
are excluded from scored predictions; they are not remapped to a specific class.
The existing checkpoint may already have seen RDD2022 images: these splits are
not proof of generalization for that pretrained model. Evaluate fresh labelled
local road photos before publishing an accuracy claim or deploying a candidate.

