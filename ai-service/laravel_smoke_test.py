from __future__ import annotations

import json
import sys
from pathlib import Path

import httpx


def main() -> int:
    if len(sys.argv) != 4:
        print("Usage: python laravel_smoke_test.py IMAGE EMAIL PASSWORD", file=sys.stderr)
        return 2

    image_path = Path(sys.argv[1]).resolve()
    if not image_path.is_file():
        print(f"Image not found: {image_path}", file=sys.stderr)
        return 2

    base_url = "http://127.0.0.1:8765/api"
    with httpx.Client(timeout=240) as client:
        login = client.post(
            f"{base_url}/login",
            json={"email": sys.argv[2], "password": sys.argv[3]},
            headers={"Accept": "application/json"},
        )
        login.raise_for_status()
        token = login.json()["token"]

        with image_path.open("rb") as image:
            analysis = client.post(
                f"{base_url}/road-defects/analyze",
                headers={"Accept": "application/json", "Authorization": f"Bearer {token}"},
                files={"proof_photo": (image_path.name, image, "image/jpeg")},
                data={"location": "End-to-end test"},
            )
        analysis.raise_for_status()
        result = analysis.json()

    summary = {
        "detected": result["detected"],
        "primary_class_code": result["primary_class_code"],
        "primary_defect_type": result["primary_defect_type"],
        "recommendation_source": result["recommendation_source"],
        "maintenance_action_count": len(result["recommendation"]["maintenance_actions"]),
    }
    print(json.dumps(summary, indent=2))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

