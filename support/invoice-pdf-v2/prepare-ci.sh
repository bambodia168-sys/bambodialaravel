#!/bin/bash
# GitHub-hosted disposable CI only; not a production provisioning script.
set -Eeuo pipefail
test "$GITHUB_ACTIONS" = true
test "$APP_ENV" = testing
test "$(lsb_release -cs)" = noble
sudo apt-get update -qq
sudo apt-get install -y --no-install-recommends python3-gi python3-gi-cairo python3-cairo python3-pikepdf=8.7.1+dfsg-2build2 gir1.2-pango-1.0 fontconfig poppler-utils fonts-noto-core=20201225-2 fonts-noto-cjk=1:20230817+repack1-3
root=/opt/bambodia-invoice-pdf-v2
sudo install -d -m 0755 "$root" "$root/fonts" "$root/cache"
for f in NotoSans-Regular.ttf NotoSans-Bold.ttf NotoSansKhmer-Regular.ttf NotoSansThai-Regular.ttf; do
  sudo install -m 0644 "/usr/share/fonts/truetype/noto/$f" "$root/fonts/$f"
done
sudo install -m 0644 /usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc "$root/fonts/"
sudo tee "$root/fonts.conf" >/dev/null <<'XML'
<?xml version="1.0"?>
<!DOCTYPE fontconfig SYSTEM "urn:fontconfig:fonts.dtd">
<fontconfig>
  <dir>/opt/bambodia-invoice-pdf-v2/fonts</dir>
  <cachedir>/opt/bambodia-invoice-pdf-v2/cache</cachedir>
</fontconfig>
XML
sudo /usr/bin/python3 - <<'PY'
import hashlib,json
from pathlib import Path
root=Path("/opt/bambodia-invoice-pdf-v2")
(root/"manifest.json").write_text(json.dumps({p.name:hashlib.sha256(p.read_bytes()).hexdigest() for p in sorted((root/"fonts").iterdir())}))
PY
sudo chmod 0644 "$root/manifest.json" "$root/fonts.conf"
sudo env FONTCONFIG_FILE="$root/fonts.conf" FONTCONFIG_PATH="$root" fc-cache -f
/usr/bin/python3 - <<'PY'
import cairo,gi,pikepdf
assert pikepdf.__version__=='8.7.1'
gi.require_version("Pango","1.0")
from gi.repository import Pango
assert (Pango.version_string(),cairo.cairo_version_string(),cairo.version,gi.__version__)==("1.52.1","1.18.0","1.25.1","3.48.2")
PY
echo MULTILINGUAL_PINNED_RUNTIME=PASS
