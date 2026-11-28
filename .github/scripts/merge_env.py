#!/usr/bin/env python3
"""Update selected keys of a dotenv file, leaving every other line untouched.

Usage: merge_env.py <input .env> <output .env>

Keys to set are listed (comma separated) in SYNC_KEYS; each value is read from
the environment variable of the same name. Empty values are skipped, so a
missing GitHub secret never wipes what is already on the server. Values are
never printed.
"""
import os
import re
import sys


def quote(value: str) -> str:
    # Single quotes are fully literal in phpdotenv (no ${VAR} interpolation).
    if "'" not in value and "\n" not in value:
        return f"'{value}'"
    escaped = value.replace("\\", "\\\\").replace('"', '\\"').replace("$", "\\$")
    return f'"{escaped}"'


def main() -> int:
    src, dst = sys.argv[1], sys.argv[2]
    keys = [k.strip() for k in os.environ.get("SYNC_KEYS", "").split(",") if k.strip()]
    wanted = {k: os.environ[k] for k in keys if os.environ.get(k)}

    with open(src, encoding="utf-8") as f:
        lines = f.read().splitlines()

    seen = set()
    changed = []
    out = []
    for line in lines:
        match = re.match(r"^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=", line)
        key = match.group(1) if match else None
        if key in wanted and key not in seen:
            new_line = f"{key}={quote(wanted[key])}"
            if new_line != line:
                changed.append(key)
            out.append(new_line)
            seen.add(key)
        elif key in wanted:
            changed.append(key)  # drop duplicate definitions of a managed key
        else:
            out.append(line)

    missing = [k for k in wanted if k not in seen]
    if missing:
        out.append("")
        out.append("# Managed by GitHub Actions (backend-subtree.yml)")
        for key in missing:
            out.append(f"{key}={quote(wanted[key])}")
            changed.append(key)

    with open(dst, "w", encoding="utf-8") as f:
        f.write("\n".join(out) + "\n")

    skipped = [k for k in keys if k not in wanted]
    print("Updated keys: " + (", ".join(sorted(set(changed))) or "none"))
    if skipped:
        print("Skipped (secret not set): " + ", ".join(skipped))
    return 0


if __name__ == "__main__":
    sys.exit(main())
