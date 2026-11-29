#!/bin/bash
set -Eeuo pipefail
test "$GITHUB_ACTIONS" = true
test "$APP_ENV" = testing
test "$#" = 1
test "$1" = invoice-pdf-evidence
mkdir -p "$1"
d=$(mktemp -d);trap 'rm -rf "$d"' EXIT
cat > "$d/input.json" <<'JSON'
{"template_version":"invoice-v1","tax_invoice":false,"invoice_number":"inv-8361925047","currency":"USD","subtotal":"45.00","total":"45.00","issuer":{"display_name":"សាកល្បង 示例客户"},"recipient":{"display_name":"Nguyễn Văn An ลูกค้าตัวอย่าง"},"order_reference":"1000000001","issued_at":"2026-11-29T05:00:00+00:00","due_on":null,"items":[{"quantity":1,"line_total":"45.00","description":"Synthetic sealed invoice item សេវាកម្ម 服务 บริการ Dịch vụ"}]}
JSON
render(){ env -i LANG=C.UTF-8 LC_ALL=C.UTF-8 TZ=UTC /usr/bin/python3 -I support/invoice-pdf-v2/render.py < "$d/input.json"; }
# Tracebacks only for the fixed synthetic CI fixture; production wrapper remains generic.
if ! render > "$1/multilingual.pdf"; then
  env -i LANG=C.UTF-8 LC_ALL=C.UTF-8 TZ=UTC /usr/bin/python3 -I -c 'import runpy; runpy.run_path("support/invoice-pdf-v2/render.py")["main"]()' < "$d/input.json" > /dev/null
  exit 1
fi
render > "$d/replay.pdf"
cmp "$1/multilingual.pdf" "$d/replay.pdf"
pdfinfo "$1/multilingual.pdf" | tee "$1/multilingual-info.txt"
grep -E '^Pages: +1$' "$1/multilingual-info.txt"
grep -E '^Page size: +595.28 x 841.89 pts' "$1/multilingual-info.txt"
pdffonts "$1/multilingual.pdf" | tee "$1/multilingual-fonts.txt"
for font in NotoSansKhmer NotoSansThai NotoSansCJK NotoSans; do grep -F "$font" "$1/multilingual-fonts.txt"; done
awk 'NR>2 {if($(NF-4)!="yes" || $(NF-2)!="yes")exit 1; n++} END {if(n<4)exit 1}' "$1/multilingual-fonts.txt"
pdftotext -layout "$1/multilingual.pdf" "$1/multilingual-text.txt"
pdftotext -raw "$1/multilingual.pdf" "$1/multilingual-raw.txt"
pdftoppm -r 150 -png -singlefile "$1/multilingual.pdf" "$1/multilingual"
python3 - "$1/multilingual-text.txt" "$1/multilingual-raw.txt" <<'PY'
import sys,unicodedata
texts=["".join(unicodedata.normalize("NFC",open(p).read()).split()) for p in sys.argv[1:]]
missing=[]
for v in ["inv-8361925047","USD45.00","សាកល្បង","示例客户","NguyễnVănAn","ลูกค้าตัวอย่าง","សេវាកម្ម","บริการ","Dịchvụ"]:
    n=unicodedata.normalize("NFC",v)
    found=[mode for mode,s in zip(["layout","raw"],texts) if n in s]
    print("SYNTHETIC_EXTRACT",repr(v),found)
    if not found: missing.append(v)
if missing:
    print("SYNTHETIC_LAYOUT",repr(texts[0]))
    print("SYNTHETIC_RAW",repr(texts[1]))
    raise SystemExit("missing exact Unicode text: "+repr(missing))
PY
echo MULTILINGUAL_PDF_PARSER_AND_EMBEDDING=PASS
