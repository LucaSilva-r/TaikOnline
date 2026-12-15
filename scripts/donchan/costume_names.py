#!/usr/bin/env python3
"""Writes database/data/costume-names.json: the official Japanese name of every costume id, by sheet slot
(kigurumi, head, body, face = make, puchi), from Nijiiro's wordlist (costume_<slot>_<id>). Every arcade
version shares these ids. Older builds ship the table as plain gzip, newer ones AES-256-CBC encrypted
(16-byte IV first, PKCS#7, then gzip): give the datatable key in NIJIIRO_DATATABLE_KEY (hex).

Usage:
    NIJIIRO_DATATABLE_KEY=... python3 scripts/donchan/costume_names.py <Data/x64/datatable> [...]
Later folders win (list them oldest first).
"""

import gzip
import json
import os
import re
import sys
from pathlib import Path

OUT = Path(__file__).resolve().parents[2] / 'database' / 'data' / 'costume-names.json'


def load(path: Path) -> dict:
    data = path.read_bytes()
    if data[:2] != b'\x1f\x8b':
        from cryptography.hazmat.primitives.ciphers import Cipher, algorithms, modes

        key = bytes.fromhex(os.environ['NIJIIRO_DATATABLE_KEY'])
        decryptor = Cipher(algorithms.AES(key), modes.CBC(data[:16])).decryptor()
        data = decryptor.update(data[16:]) + decryptor.finalize()
        data = data[: -data[-1]]
    return json.loads(gzip.decompress(data))


names: dict[str, dict[str, str]] = {}
for folder in sys.argv[1:]:
    for item in load(Path(folder) / 'wordlist.bin')['items']:
        match = re.fullmatch(r'costume_(kigurumi|head|body|face|puchi)_(\d+)', item['key'])
        if match and item['japaneseText']:
            names.setdefault(match[1], {})[str(int(match[2]))] = item['japaneseText'].replace('　', ' ')

names = {slot: dict(sorted(ids.items(), key=lambda pair: int(pair[0]))) for slot, ids in sorted(names.items())}
OUT.write_text(json.dumps(names, ensure_ascii=False, indent=1) + '\n')
print({slot: len(ids) for slot, ids in names.items()})
