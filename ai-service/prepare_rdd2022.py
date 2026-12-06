"""Convert the official nested RDD2022 ZIP to a separate four-class YOLO dataset."""
from __future__ import annotations

import argparse
import hashlib
import json
import re
import shutil
import tempfile
import xml.etree.ElementTree as ET
import zipfile
from collections import Counter
from pathlib import Path, PurePosixPath

from PIL import Image

CODES = ["D00", "D10", "D20", "D40"]
NAMES = ["Longitudinal Crack", "Transverse Crack", "Alligator Crack", "Pothole"]


def convert(archive: zipfile.ZipFile, country: str, output: Path, seen: set, stats: dict) -> None:
    entries = {name.replace('\\', '/'): name for name in archive.namelist()}
    images = {
        PurePosixPath(name).stem: original for name, original in entries.items()
        if '/train/' in '/' + name and PurePosixPath(name).suffix.lower() in {'.jpg', '.jpeg', '.png'}
    }
    for name, original in sorted(entries.items()):
        if '/train/' not in '/' + name or not name.lower().endswith('.xml'):
            continue
        root = ET.fromstring(archive.read(original))
        stem = PurePosixPath(name).stem
        extra_codes = {obj.findtext('name', '').strip().upper() for obj in root.findall('object')} - set(CODES)
        if extra_codes:
            # Do not silently turn annotated unsupported damage into background.
            stats['excluded_images_with_extra_classes'] += 1
            stats['extra_classes'].update(extra_codes)
            continue
        if stem not in images:
            raise ValueError(f'Missing training image: {country}/{stem}')
        content = archive.read(images[stem])
        digest = hashlib.sha256(content).hexdigest()
        if digest in seen:
            stats['duplicates_removed'] += 1
            continue
        seen.add(digest)
        import io
        with Image.open(io.BytesIO(content)) as image:
            width, height = image.size
            image.verify()
        if (int(root.findtext('size/width', '0')), int(root.findtext('size/height', '0'))) != (width, height):
            raise ValueError(f'Image/annotation size mismatch: {country}/{stem}')
        # Keep nearby sequence numbers together, rather than randomly splitting adjacent frames.
        match = re.search(r'(\d+)$', stem)
        group = f'{country}:{int(match[1]) // 100}' if match else f'{country}:{stem}'
        bucket = int(hashlib.sha256(group.encode()).hexdigest()[:8], 16) % 100
        split = 'train' if bucket < 80 else 'val' if bucket < 90 else 'test'
        labels = []
        image_counts = Counter()
        for obj in root.findall('object'):
            code = obj.findtext('name', '').strip().upper()
            if code not in CODES:
                raise ValueError(f'Unexpected class {code!r}: {country}/{stem}')
            box = obj.find('bndbox')
            if box is None:
                raise ValueError(f'Missing box: {country}/{stem}')
            x1, y1, x2, y2 = [float(box.findtext(key, 'nan')) for key in ('xmin', 'ymin', 'xmax', 'ymax')]
            x1, x2 = max(0, x1), min(width, x2)
            y1, y2 = max(0, y1), min(height, y2)
            if not (0 <= x1 < x2 <= width and 0 <= y1 < y2 <= height):
                stats['invalid_box_images'].append(f'{country}/{stem}')
                break
            labels.append(f'{CODES.index(code)} {(x1+x2)/2/width:.8f} {(y1+y2)/2/height:.8f} {(x2-x1)/width:.8f} {(y2-y1)/height:.8f}')
            image_counts[code] += 1
        else:
            stats['boxes'][split].update(image_counts)
            safe_stem = country + '_' + stem
            suffix = PurePosixPath(images[stem]).suffix.lower()
            (output / 'images' / split / (safe_stem + suffix)).write_bytes(content)
            (output / 'labels' / split / (safe_stem + '.txt')).write_text('\n'.join(labels), encoding='utf-8')
            stats['images'][split] += 1
            if not labels:
                stats['negative_images'][split] += 1


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('archive', type=Path, help='RDD2022_released_through_CRDDC2022.zip')
    parser.add_argument('--output', type=Path, required=True)
    args = parser.parse_args()
    output = args.output.resolve()
    output.mkdir(parents=True, exist_ok=False)
    for kind in ('images', 'labels'):
        for split in ('train', 'val', 'test'):
            (output / kind / split).mkdir(parents=True)
    stats = {'images': Counter(), 'negative_images': Counter(), 'boxes': {s: Counter() for s in ('train','val','test')}, 'duplicates_removed': 0, 'excluded_images_with_extra_classes': 0, 'extra_classes': Counter(), 'invalid_box_images': []}
    seen = set()
    with zipfile.ZipFile(args.archive) as outer:
        for entry in outer.infolist():
            if not entry.filename.lower().endswith('.zip'):
                continue
            country = PurePosixPath(entry.filename).stem
            print(f'Converting {country}...', flush=True)
            with tempfile.TemporaryFile(dir=output.parent) as stage:
                with outer.open(entry) as source:
                    shutil.copyfileobj(source, stage, 8 * 1024**2)
                stage.seek(0)
                with zipfile.ZipFile(stage) as inner:
                    convert(inner, country, output, seen, stats)
            print(json.dumps(stats), flush=True)
    for split in ('train','val','test'):
        if not stats['images'][split] or any(not stats['boxes'][split][code] for code in CODES):
            raise ValueError(f'Split {split} is empty or missing a class; review grouping before training.')
    import yaml
    (output / 'data.yaml').write_text(yaml.safe_dump({
        'path': output.as_posix(), 'train': 'images/train', 'val': 'images/val', 'test': 'images/test',
        'names': dict(enumerate(NAMES)),
    }, sort_keys=False), encoding='utf-8')
    stats['split_note'] = 'Grouped by country and blocks of 100 sequence IDs; exact image duplicates removed. Review near-duplicates and capture locations before claiming independent performance. Existing model may have trained on RDD; use fresh local photos for final evaluation.'
    (output / 'summary.json').write_text(json.dumps(stats, indent=2), encoding='utf-8')
    print(f'Ready: {output / "data.yaml"}', flush=True)


if __name__ == '__main__':
    main()
