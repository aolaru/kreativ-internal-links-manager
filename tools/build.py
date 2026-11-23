#!/usr/bin/env python3
"""Build a reproducible WordPress plugin ZIP, excluding development artifacts."""
from pathlib import Path
import hashlib
import re
import zipfile

root = Path(__file__).resolve().parent.parent
slug = "kreativ-link-audit-suggestions"
header = (root / f"{slug}.php").read_text()
version = re.search(r"^\s*\* Version:\s*(\d+\.\d+\.\d+)\s*$", header, re.MULTILINE).group(1)
files = [root / name for name in (f"{slug}.php", "uninstall.php", "readme.txt", "LICENSE")]
for folder in ("includes", "admin", "languages"):
    files += sorted(p for p in (root / folder).rglob("*") if p.is_file() and not p.name.startswith("."))
out = root / "dist" / f"{slug}-{version}.zip"
out.parent.mkdir(exist_ok=True)
with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
    for path in sorted(files):
        info = zipfile.ZipInfo(f"{slug}/{path.relative_to(root).as_posix()}", (2026, 10, 30, 0, 0, 0))
        info.external_attr = 0o100644 << 16
        info.compress_type = zipfile.ZIP_DEFLATED
        archive.writestr(info, path.read_bytes())
digest = hashlib.sha256(out.read_bytes()).hexdigest()
out.with_suffix(".zip.sha256").write_text(f"{digest}  {out.name}\n")
print(f"{out}\nSHA256 {digest}\n{len(files)} files; {out.stat().st_size:,} bytes")
