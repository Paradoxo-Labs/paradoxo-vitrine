#!/usr/bin/env python3
"""Verify adopted brand assets against the central provenance manifest."""
from hashlib import sha256
from pathlib import Path
import json
import re
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[1]
manifest = json.loads((ROOT / 'assets/brand/manifest.json').read_text(encoding='utf-8'))
assert re.fullmatch('[a-f0-9]{40}',manifest['source_commit'])
assert manifest['brand_version'] == '1.0.0'
paths=set()
for entry in manifest['files']:
    p=(ROOT/entry['path']).resolve()
    assert p.is_relative_to(ROOT/'assets/brand') and p not in paths
    paths.add(p)
    data=p.read_bytes()
    assert len(data)==entry['bytes'] and sha256(data).hexdigest()==entry['sha256'],entry['path']
    if p.suffix=='.svg':
        tree=ET.fromstring(data)
        assert not tree.findall('.//{http://www.w3.org/2000/svg}text'),entry['path']
        assert not tree.findall('.//{http://www.w3.org/2000/svg}script'),entry['path']
        for el in tree.iter():
            for key,value in el.attrib.items():
                assert not key.lower().startswith('on'),entry['path']
                if key.endswith('href'):
                    assert not value.startswith(('http:','https:','//')),entry['path']
for p in (ROOT/'assets/brand').rglob('*'):
    if p.suffix in {'.svg','.png'}:
        assert p.resolve() in paths,'Untracked brand asset: '+str(p)
print(f'OK: {len(paths)} adopted assets match central SHA-256; SVGs contain no text/scripts/remote resources.')
