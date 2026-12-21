"""Build the WordPress release using the reviewed allowlist."""
from pathlib import Path
from hashlib import sha256
from zipfile import ZipFile, ZipInfo, ZIP_STORED
import re, json

root = Path(__file__).resolve().parents[1]
files = (root / 'tools/files.txt').read_text().splitlines()
slug = 'w9-form-collector'
main = (root / (slug + '.php')).read_text()
version = re.search(r'\* Version: ([0-9.]+)', main)[1]
if ("const VERSION = '" + version + "'") not in main or ('Stable tag: ' + version) not in (root/'readme.txt').read_text().splitlines():
    raise ValueError('Version mismatch')
for form in ['w9', 'w8ben', 'w8bene']:
    path = root / 'templates' / ('f' + form)
    if sha256(path.with_suffix('.pdf').read_bytes()).hexdigest() not in (root/'includes/class-w9fc-w8-pdf.php').read_text():
        raise ValueError(form)
    if sha256(path.with_suffix('.base').read_bytes()).hexdigest() != json.loads(path.with_suffix('.json').read_text())['hash']:
        raise ValueError(form)
out = root / 'dist' / (slug + '.zip')
out.parent.mkdir(exist_ok=True)
with ZipFile(out, 'w', ZIP_STORED) as z:
    for name in files:
        p = root/name
        if not name or '..' in name or p.resolve() != p or root not in p.parents or not p.is_file():
            raise ValueError(name)
        info = ZipInfo(slug + '/' + name)
        info.create_system = 3
        info.external_attr = 0o100644 << 16
        z.writestr(info, p.read_bytes())
line = sha256(out.read_bytes()).hexdigest() + '  ' + out.name
out.with_suffix('.zip.sha256').write_text(line + '\n')
print(version, line)
