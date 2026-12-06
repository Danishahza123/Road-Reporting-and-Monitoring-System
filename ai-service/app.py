from __future__ import annotations

import json
import logging
import os
import tempfile
import threading
from pathlib import Path
from typing import Annotated, Literal

BASE_DIR = Path(__file__).resolve().parent
RUNTIME_DIR = BASE_DIR / ".runtime"
RUNTIME_DIR.mkdir(exist_ok=True)
(RUNTIME_DIR / "ultralytics").mkdir(exist_ok=True)
os.environ["YOLO_CONFIG_DIR"] = str(RUNTIME_DIR / "ultralytics")
os.environ["MPLCONFIGDIR"] = str(RUNTIME_DIR / "matplotlib")

import httpx
from fastapi import FastAPI, File, Form, HTTPException, UploadFile
from fastapi.concurrency import run_in_threadpool
from pydantic import BaseModel, Field
from ultralytics import YOLO


MODEL_PATH = Path(os.getenv("YOLO_MODEL_PATH", BASE_DIR / "models" / "road-defects-yolov8.pt"))
YOLO_CONFIDENCE = float(os.getenv("YOLO_CONFIDENCE", "0.20"))
YOLO_IMAGE_SIZE = int(os.getenv("YOLO_IMAGE_SIZE", "640"))
YOLO_DEVICE = os.getenv("YOLO_DEVICE", "cpu")
OLLAMA_URL = os.getenv("OLLAMA_URL", "http://127.0.0.1:11434").rstrip("/")
OLLAMA_MODEL = os.getenv("OLLAMA_MODEL", "llama3.2:3b")
OLLAMA_TIMEOUT = float(os.getenv("OLLAMA_TIMEOUT", "15"))
OLLAMA_REQUIRED = os.getenv("OLLAMA_REQUIRED", "false").lower() in {"1", "true", "yes"}
MAX_UPLOAD_BYTES = int(os.getenv("MAX_UPLOAD_BYTES", str(8 * 1024 * 1024)))

CLASS_DETAILS = {
    "d00": ("D00", "Longitudinal Crack"),
    "longitudinal crack": ("D00", "Longitudinal Crack"),
    "d10": ("D10", "Transverse Crack"),
    "transverse crack": ("D10", "Transverse Crack"),
    "d20": ("D20", "Alligator Crack"),
    "alligator crack": ("D20", "Alligator Crack"),
    "alligator / fatigue crack": ("D20", "Alligator Crack"),
    "fatigue crack": ("D20", "Alligator Crack"),
    "d40": ("D40", "Pothole"),
    "pothole": ("D40", "Pothole"),
    "other": ("OTHER", "Other Road Distress"),
}

TREATMENT_GUIDANCE = {
    "D00": "D00 longitudinal crack: inspect width and movement, clean/dry, seal sound cracks, and patch spalled failed edges.",
    "D10": "D10 transverse crack: inspect width and movement, clean/dry, seal sound cracks, and patch spalled failed edges.",
    "D20": "D20 alligator/fatigue crack: investigate base failure and use localized full-depth repair for advanced areas.",
    "D40": "D40 pothole: remove loose material, square the failed area, restore/compact the base, and place a permanent hot-mix patch.",
    "OTHER": "OTHER road distress: require manual classification before selecting treatment.",
}


class Detection(BaseModel):
    class_id: int
    class_code: str
    defect_type: str
    confidence: float = Field(ge=0, le=1)
    box: list[float] = Field(description="Normalized [x1, y1, x2, y2] coordinates")


AdviceText = Annotated[str, Field(min_length=20, max_length=500)]


class MaintenanceRecommendation(BaseModel):
    report_description: AdviceText
    maintenance_priority: Literal["routine", "scheduled", "urgent", "immediate"]
    maintenance_actions: list[AdviceText] = Field(min_length=2, max_length=5)
    safety_actions: list[AdviceText] = Field(min_length=1, max_length=3)
    rationale: AdviceText


class AnalysisResponse(BaseModel):
    detected: bool
    primary_class_code: str | None
    primary_defect_type: str | None
    confidence: float | None
    suggested_severity: Literal["low", "medium", "high", "critical"]
    detections: list[Detection]
    recommendation: MaintenanceRecommendation
    yolo_model: str
    ollama_model: str | None
    recommendation_source: Literal["ollama", "fallback"]
    warnings: list[str]


app = FastAPI(title="Road Defect AI Service", version="1.0.0")
_model: YOLO | None = None
_model_lock = threading.Lock()


def get_model() -> YOLO:
    global _model
    if _model is not None:
        return _model

    with _model_lock:
        if _model is None:
            if not MODEL_PATH.is_file():
                raise RuntimeError(
                    f"YOLO weights were not found at {MODEL_PATH}. "
                    "Run download-model.ps1 or set YOLO_MODEL_PATH."
                )
            _model = YOLO(str(MODEL_PATH))
    return _model


def normalize_class(raw_name: str) -> tuple[str, str]:
    key = raw_name.strip().lower().replace("_", " ").replace("-", " ")
    key = " ".join(key.split())
    return CLASS_DETAILS.get(key, (raw_name.upper(), raw_name.replace("_", " ").title()))


def run_detection(image_path: str) -> list[Detection]:
    model = get_model()
    results = model.predict(
        source=image_path,
        conf=YOLO_CONFIDENCE,
        imgsz=YOLO_IMAGE_SIZE,
        device=YOLO_DEVICE,
        verbose=False,
    )
    detections: list[Detection] = []

    for result in results:
        if result.boxes is None:
            continue
        height, width = result.orig_shape
        for box, confidence, class_id in zip(
            result.boxes.xyxy.tolist(),
            result.boxes.conf.tolist(),
            result.boxes.cls.int().tolist(),
        ):
            raw_name = str(result.names[class_id])
            class_code, defect_type = normalize_class(raw_name)
            detections.append(
                Detection(
                    class_id=class_id,
                    class_code=class_code,
                    defect_type=defect_type,
                    confidence=round(float(confidence), 4),
                    box=[
                        round(max(0.0, min(1.0, box[0] / width)), 5),
                        round(max(0.0, min(1.0, box[1] / height)), 5),
                        round(max(0.0, min(1.0, box[2] / width)), 5),
                        round(max(0.0, min(1.0, box[3] / height)), 5),
                    ],
                )
            )

    return sorted(detections, key=lambda item: item.confidence, reverse=True)


def suggested_severity(detections: list[Detection]) -> Literal["low", "medium", "high", "critical"]:
    if not detections:
        return "low"
    primary = detections[0]
    count = len(detections)
    if primary.class_code == "D40" and primary.confidence >= 0.70:
        return "critical"
    if primary.class_code in {"D20", "D40"} or count >= 4 or primary.confidence >= 0.80:
        return "high"
    if count >= 2 or primary.confidence >= 0.55:
        return "medium"
    return "low"


def fallback_recommendation(
    detections: list[Detection], severity: str
) -> MaintenanceRecommendation:
    if not detections:
        return MaintenanceRecommendation(
            report_description="No supported road-defect class was detected with sufficient confidence.",
            maintenance_priority="routine",
            maintenance_actions=[
                "Arrange a manual visual inspection if the reported hazard remains visible.",
                "Retake and reanalyse a clear close-range road-surface photo before selecting a repair method.",
            ],
            safety_actions=["Retake the photo in daylight with the damaged surface centered and unobstructed."],
            rationale="The detector did not return a reliable bounding box, so no automated repair decision should be made.",
        )

    primary = detections[0]
    actions = {
        "D00": ["Survey crack length and width.", "Clean and seal the longitudinal crack; patch failed edges if present."],
        "D10": ["Survey crack width and check for movement.", "Clean and seal the transverse crack; schedule localized patching if spalling is present."],
        "D20": ["Mark the affected fatigue area and inspect pavement base failure.", "Use full-depth patching where the base has failed; avoid surface-only sealing for advanced damage."],
        "D40": ["Measure pothole area and depth and inspect for water ingress.", "Square the failed area, remove loose material, restore the base, compact, and apply a permanent hot-mix patch."],
        "OTHER": [
            "Inspect the detected irregularity and classify it manually before choosing a treatment.",
            "Record its dimensions and surrounding pavement condition during the site inspection.",
        ],
    }.get(primary.class_code, [
        "Perform a qualified on-site pavement inspection before selecting treatment.",
        "Record defect dimensions and surrounding pavement condition during inspection.",
    ])
    priority = {"low": "routine", "medium": "scheduled", "high": "urgent", "critical": "immediate"}[severity]
    return MaintenanceRecommendation(
        report_description=f"Possible {primary.defect_type.lower()} detected with {primary.confidence:.0%} confidence.",
        maintenance_priority=priority,
        maintenance_actions=actions,
        safety_actions=["Use temporary warning signs or cones if the defect presents an immediate traffic hazard."],
        rationale="This fallback is based on the primary YOLO class and must be confirmed by a qualified road inspector.",
    )


async def ollama_recommendation(
    detections: list[Detection], severity: str, location: str | None
) -> MaintenanceRecommendation:
    schema = MaintenanceRecommendation.model_json_schema()
    # Recommendations need defect types and counts, not every box coordinate.
    summary: dict[str, dict] = {}
    for item in detections:
        group = summary.setdefault(item.class_code, {
            "class_code": item.class_code, "defect_type": item.defect_type,
            "count": 0, "highest_confidence": 0.0,
        })
        group["count"] += 1
        group["highest_confidence"] = max(group["highest_confidence"], item.confidence)
    detection_json = json.dumps([summary[code] for code in sorted(summary)], separators=(",", ":"))
    detected_codes = {item.class_code for item in detections}
    relevant_guidance = "\n".join(
        f"- {TREATMENT_GUIDANCE[code]}" for code in sorted(detected_codes) if code in TREATMENT_GUIDANCE
    ) or "- No supported class was detected; recommend manual inspection and a clearer photo only."
    prompt = f"""
You are a municipal pavement-maintenance planning assistant. YOLOv8 produced the detections below.
Use only these detections; do not invent measurements, causes, materials, traffic volume, or site conditions.
Give concise preliminary advice that a qualified inspector must verify. Prefer permanent repair methods and include
temporary traffic-safety actions when severity warrants them.

The only permitted defect class codes are: {', '.join(sorted(detected_codes)) or 'none'}.
Do not mention, imply, or recommend treatment for any defect class not in that list.
Treatment guidance for the detected classes only:
{relevant_guidance}
Return exactly two concise, specific maintenance steps, one traffic-safety step,
and a short rationale. Each text must be 20-180 characters. Include permanent repair.

Location supplied by reporter: {(location or 'not supplied')[:255]}
Suggested severity: {severity}
YOLO detection summary (counts are model detections, not verified defect counts):
{detection_json}

Return JSON with report_description, maintenance_priority (routine/scheduled/urgent/immediate),
maintenance_actions (list), safety_actions (list), rationale. Follow the supplied JSON format.
""".strip()

    payload = {
        "model": OLLAMA_MODEL,
        "prompt": prompt,
        "stream": False,
        "keep_alive": -1,
        "format": schema,
        "options": {"temperature": 0},
    }
    async with httpx.AsyncClient(timeout=OLLAMA_TIMEOUT) as client:
        response = await client.post(f"{OLLAMA_URL}/api/generate", json=payload)
        response.raise_for_status()
        content = response.json().get("response", "")
    recommendation = MaintenanceRecommendation.model_validate_json(content)

    recommendation_text = " ".join([
        recommendation.report_description,
        *recommendation.maintenance_actions,
        *recommendation.safety_actions,
        recommendation.rationale,
    ]).lower()
    forbidden_terms = {
        "D00": ["longitudinal crack"],
        "D10": ["transverse crack"],
        "D20": ["alligator crack", "fatigue crack"],
        "D40": ["pothole"],
    }
    for code, terms in forbidden_terms.items():
        if code not in detected_codes and any(term in recommendation_text for term in terms):
            raise ValueError(f"Ollama mentioned absent YOLO class {code}.")

    return recommendation


@app.get("/health")
async def health() -> dict:
    ollama_available = False
    try:
        async with httpx.AsyncClient(timeout=2) as client:
            response = await client.get(f"{OLLAMA_URL}/api/tags")
            ollama_available = response.is_success
    except httpx.HTTPError:
        pass

    return {
        "status": "ready" if MODEL_PATH.is_file() else "configuration_required",
        "yolo_model_path": str(MODEL_PATH),
        "yolo_model_exists": MODEL_PATH.is_file(),
        "ollama_available": ollama_available,
        "ollama_model": OLLAMA_MODEL,
    }


@app.post("/analyze", response_model=AnalysisResponse)
async def analyze(
    file: UploadFile = File(...),
    location: str | None = Form(default=None),
) -> AnalysisResponse:
    if file.content_type not in {"image/jpeg", "image/png", "image/webp"}:
        raise HTTPException(status_code=422, detail="Upload a JPG, PNG, or WebP image.")

    content = await file.read(MAX_UPLOAD_BYTES + 1)
    if len(content) > MAX_UPLOAD_BYTES:
        raise HTTPException(status_code=413, detail="Image exceeds the configured upload limit.")

    suffix = Path(file.filename or "image.jpg").suffix or ".jpg"
    temp_path = ""
    try:
        with tempfile.NamedTemporaryFile(delete=False, suffix=suffix) as temp:
            temp.write(content)
            temp_path = temp.name
        detections = await run_in_threadpool(run_detection, temp_path)
    except RuntimeError as error:
        raise HTTPException(status_code=503, detail=str(error)) from error
    finally:
        if temp_path:
            Path(temp_path).unlink(missing_ok=True)

    severity = suggested_severity(detections)
    warnings = ["Automated results require confirmation by a qualified road inspector."]
    recommendation_source: Literal["ollama", "fallback"] = "ollama"

    try:
        recommendation = await ollama_recommendation(detections, severity, location)
    except (httpx.HTTPError, ValueError) as error:
        logging.getLogger(__name__).warning("Ollama recommendation fell back: %s: %s", type(error).__name__, error)
        if OLLAMA_REQUIRED:
            raise HTTPException(status_code=503, detail=f"Ollama recommendation failed: {error}") from error
        recommendation = fallback_recommendation(detections, severity)
        recommendation_source = "fallback"
        warnings.append("Ollama was unavailable; deterministic fallback guidance was returned.")

    primary = detections[0] if detections else None
    return AnalysisResponse(
        detected=bool(detections),
        primary_class_code=primary.class_code if primary else None,
        primary_defect_type=primary.defect_type if primary else None,
        confidence=primary.confidence if primary else None,
        suggested_severity=severity,
        detections=detections,
        recommendation=recommendation,
        yolo_model=MODEL_PATH.name,
        ollama_model=OLLAMA_MODEL if recommendation_source == "ollama" else None,
        recommendation_source=recommendation_source,
        warnings=warnings,
    )
