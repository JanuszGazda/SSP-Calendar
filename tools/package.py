"""Build the WordPress ZIP using only the Python standard library."""
from pathlib import Path
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED
import json
import re

root = Path(__file__).resolve().parents[1]
plugin = root / 'slackline-events'
version = re.search(r'Version: ([0-9.]+)', (plugin / 'slackline-events.php').read_text(encoding='utf-8')).group(1)
files = [
    'slackline-events.php', 'isa.php', 'isa-2027.json', 'app.js', 'style.css',
    'calendar.js', 'pl.js', 'FullCalendar-LICENSE.md', 'Sora-LICENSE.txt',
    'sora-latin-wght-normal.woff2', 'sora-latin-ext-wght-normal.woff2',
]
rows = json.loads((plugin / 'isa-2027.json').read_bytes())
assert len({r['id'] for r in rows}) == len(rows)
out = root / 'dist' / f'slackline-events-{version}.zip'
out.parent.mkdir(exist_ok=True)
with ZipFile(out, 'w') as archive:
    for name in files:
        entry = ZipInfo(f'{plugin.name}/{name}')
        entry.external_attr = 0o100644 << 16
        archive.writestr(entry, (plugin / name).read_bytes(), compress_type=ZIP_DEFLATED)
with ZipFile(out) as archive:
    assert archive.testzip() is None
print(out)
