#!/usr/bin/env python3
"""Inspect the distributable ZIP without extracting it."""

import json
import pathlib
import re
import sys
import zipfile

archive = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else "dist/mainwp-mcp-bridge-0.2.0.zip")
forbidden_re = re.compile(
    r"(^|/)(node_modules|tests|tools|\.github|upstream)(/|$)"
    r"|composer\.(json|lock)$|package(-lock)?\.json$|\.zip$"
)

with zipfile.ZipFile(archive) as package:
    names = package.namelist()

bad_separators = [name for name in names if "\\" in name]
bad_roots = [name for name in names if not name.startswith("mainwp-mcp-bridge/")]
forbidden = [name for name in names if forbidden_re.search(name)]
vendor_entries = [name for name in names if "/vendor/" in name]
allowed_vendor_directories = {
    "mainwp-mcp-bridge/vendor/",
    "mainwp-mcp-bridge/vendor/yahnis-elsts/",
}
invalid_vendor_entries = [
    name
    for name in vendor_entries
    if name not in allowed_vendor_directories
    and "/vendor/yahnis-elsts/plugin-update-checker/" not in name
]
required_entries = [
    "mainwp-mcp-bridge/vendor/yahnis-elsts/plugin-update-checker/plugin-update-checker.php",
    "mainwp-mcp-bridge/vendor/yahnis-elsts/plugin-update-checker/license.txt",
    "mainwp-mcp-bridge/THIRD-PARTY-NOTICES.md",
]
missing_required_entries = [name for name in required_entries if name not in names]

report = {
    "archive": str(archive.resolve()),
    "entries": len(names),
    "backslash_entries": bad_separators,
    "invalid_roots": bad_roots,
    "forbidden_entries": forbidden,
    "invalid_vendor_entries": invalid_vendor_entries,
    "missing_required_entries": missing_required_entries,
}
print(json.dumps(report, indent=2))
if bad_separators or bad_roots or forbidden or invalid_vendor_entries or missing_required_entries:
    raise SystemExit(1)
