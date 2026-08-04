#!/usr/bin/env python3
"""Inspect the distributable ZIP without extracting it."""

import json
import pathlib
import re
import sys
import zipfile

archive = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else "dist/mainwp-mcp-bridge-0.1.0.zip")
forbidden_re = re.compile(
    r"(^|/)(node_modules|tests|tools|\.github|upstream|vendor)(/|$)"
    r"|composer\.(json|lock)$|package(-lock)?\.json$|\.zip$"
)

with zipfile.ZipFile(archive) as package:
    names = package.namelist()

bad_separators = [name for name in names if "\\" in name]
bad_roots = [name for name in names if not name.startswith("mainwp-mcp-bridge/")]
forbidden = [name for name in names if forbidden_re.search(name)]

report = {
    "archive": str(archive.resolve()),
    "entries": len(names),
    "backslash_entries": bad_separators,
    "invalid_roots": bad_roots,
    "forbidden_entries": forbidden,
}
print(json.dumps(report, indent=2))
if bad_separators or bad_roots or forbidden:
    raise SystemExit(1)
