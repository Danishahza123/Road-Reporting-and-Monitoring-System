from __future__ import annotations

import json
import sys
from pathlib import Path

from fastapi.testclient import TestClient

from app import app


def main() -> int:
    if len(sys.argv) != 2:
        print("Usage: python smoke_test.py path/to/road-photo.jpg", file=sys.stderr)
        return 2

    image_path = Path(sys.argv[1]).resolve()
    if not image_path.is_file():
        print(f"Image not found: {image_path}", file=sys.stderr)
        return 2

    with TestClient(app) as client:
        health = client.get("/health")
        health.raise_for_status()
        print(json.dumps(health.json(), indent=2))

        with image_path.open("rb") as image:
            response = client.post(
                "/analyze",
                files={"file": (image_path.name, image, "image/jpeg")},
                data={"location": "Smoke-test location"},
            )
        response.raise_for_status()
        print(json.dumps(response.json(), indent=2))

    return 0


if __name__ == "__main__":
    raise SystemExit(main())

