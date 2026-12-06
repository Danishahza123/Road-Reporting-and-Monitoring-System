"""Fine-tune a candidate without replacing the live model; compare on held-out data."""
from __future__ import annotations

import argparse
import json
from pathlib import Path

import torch

from app import BASE_DIR, MODEL_PATH, YOLO

EXPECTED_NAMES = [
    "Longitudinal Crack", "Transverse Crack", "Alligator Crack", "Pothole", "Other",
]


def resolve_device(requested: str) -> str:
    if requested == "auto":
        return "0" if torch.cuda.is_available() else "cpu"
    if requested != "cpu" and not torch.cuda.is_available():
        raise ValueError(
            "This PyTorch environment cannot use CUDA. Use --device cpu or install "
            "a CUDA-enabled PyTorch build before selecting a GPU."
        )
    return requested


def check_classes(model: YOLO, names: list[str]) -> None:
    actual = list(model.names.values())
    if actual != names and not (names == EXPECTED_NAMES[:4] and actual == EXPECTED_NAMES):
        raise ValueError(f"Incompatible class order: expected {names}; got {model.names}")


def evaluate(model_path: Path, data: Path, device: str, output: Path, name: str, names: list[str]) -> dict:
    model = YOLO(str(model_path))
    check_classes(model, names)
    metrics = model.val(
        data=str(data), split="test", imgsz=640, batch=1, device=device,
        project=str(output), name=name, plots=True, classes=list(range(len(names))),
    )
    return {
        "model": str(model_path),
        "precision": float(metrics.box.mp),
        "recall": float(metrics.box.mr),
        "mAP50": float(metrics.box.map50),
        "mAP50_95": float(metrics.box.map),
        "per_class_mAP50_95": {
            model.names[int(index)]: float(score)
            for index, score in zip(metrics.box.ap_class_index, metrics.box.ap)
        },
    }


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--data", type=Path, required=True, help="YOLO dataset YAML with train, val, test splits")
    parser.add_argument("--device", default="auto", help="auto (default), GPU index, or cpu")
    parser.add_argument("--epochs", type=int, default=50)
    parser.add_argument("--batch", type=int, default=2, help="Conservative default for a laptop GPU")
    mode = parser.add_mutually_exclusive_group()
    mode.add_argument("--candidate", type=Path, help="Compare existing weights instead of training")
    mode.add_argument("--resume", nargs="?", const="latest", help="Resume a last.pt checkpoint; omit path to use the latest saved run")
    args = parser.parse_args()
    try:
        args.device = resolve_device(args.device)
    except ValueError as error:
        parser.error(str(error))
    print(f"Training/evaluation device: {args.device}", flush=True)
    if args.device == "cpu":
        print("CPU training on the full dataset will be slow. CUDA-enabled PyTorch is needed for NVIDIA GPU training.", flush=True)
    data = args.data.resolve(strict=True)

    import yaml
    config = yaml.safe_load(data.read_text(encoding="utf-8"))
    names = config.get("names")
    ordered_names = [names[index] for index in range(len(names))] if isinstance(names, dict) else names
    if ordered_names not in (EXPECTED_NAMES, EXPECTED_NAMES[:4]) or not all(config.get(split) for split in ("train", "val", "test")):
        parser.error("Dataset must use the documented class order and include train, val, and test splits.")

    output = BASE_DIR / ".runtime" / "training"
    baseline = YOLO(str(MODEL_PATH))
    check_classes(baseline, ordered_names)
    if args.candidate:
        candidate = args.candidate.resolve(strict=True)
    elif args.resume:
        if args.resume == "latest":
            checkpoints = list(output.glob("*/weights/last.pt"))
            if not checkpoints:
                parser.error("No saved last.pt checkpoint yet. Let one full epoch and its validation finish before stopping.")
            checkpoint = max(checkpoints, key=lambda path: path.stat().st_mtime)
        else:
            checkpoint = Path(args.resume).resolve(strict=True)
        resumed = YOLO(str(checkpoint))
        check_classes(resumed, ordered_names)
        print(f"Resuming checkpoint: {checkpoint}", flush=True)
        resumed.train(resume=True, device=args.device, batch=args.batch, workers=0)
        candidate = Path(resumed.trainer.best)
    else:
        baseline.train(
            data=str(data), epochs=args.epochs, imgsz=640, batch=args.batch,
            device=args.device, workers=0, patience=15, seed=42,
            project=str(output), name="candidate", exist_ok=False,
        )
        candidate = Path(baseline.trainer.best)

    comparison = {
        "baseline": evaluate(MODEL_PATH, data, args.device, output, "baseline-test", ordered_names),
        "candidate": evaluate(candidate, data, args.device, output, "candidate-test", ordered_names),
    }
    output.mkdir(parents=True, exist_ok=True)
    report = output / "comparison.json"
    report.write_text(json.dumps(comparison, indent=2), encoding="utf-8")
    print(json.dumps(comparison, indent=2))
    print(f"Comparison saved to {report}. Live weights were not replaced.")


if __name__ == "__main__":
    main()
