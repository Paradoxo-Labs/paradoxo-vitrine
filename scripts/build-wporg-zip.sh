#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
VERSION="$(sed -n "s/^define( 'PXV_VERSION', '\\([^']*\\)' );/\\1/p" "$ROOT_DIR/paradoxo-vitrine.php" | head -n 1)"
if [[ -z "$VERSION" ]]; then
	echo "Erro: não foi possível detectar PXV_VERSION." >&2
	exit 1
fi

OUT_DIR="$ROOT_DIR/dist"
STAGE_DIR="$(mktemp -d)"
trap 'rm -rf "$STAGE_DIR"' EXIT

mkdir -p "$OUT_DIR" "$STAGE_DIR/paradoxo-vitrine"

cp -a "$ROOT_DIR/paradoxo-vitrine.php" "$STAGE_DIR/paradoxo-vitrine/"
cp -a "$ROOT_DIR/uninstall.php" "$STAGE_DIR/paradoxo-vitrine/"
cp -a "$ROOT_DIR/readme.txt" "$STAGE_DIR/paradoxo-vitrine/"
cp -a "$ROOT_DIR/LICENSE" "$STAGE_DIR/paradoxo-vitrine/"
cp -a "$ROOT_DIR/includes" "$STAGE_DIR/paradoxo-vitrine/"
cp -a "$ROOT_DIR/assets" "$STAGE_DIR/paradoxo-vitrine/"

ZIP_PATH="$OUT_DIR/paradoxo-vitrine-${VERSION}.zip"
rm -f "$ZIP_PATH"

python3 - "$STAGE_DIR" "$ZIP_PATH" <<'PY'
import pathlib, sys, zipfile

stage = pathlib.Path(sys.argv[1])
zip_path = pathlib.Path(sys.argv[2])

with zipfile.ZipFile(zip_path, 'w', compression=zipfile.ZIP_DEFLATED) as zf:
    for p in sorted(stage.rglob('*')):
        if p.is_file():
            zf.write(p, p.relative_to(stage).as_posix())
print(f"OK: {zip_path} ({zip_path.stat().st_size} bytes)")
PY
