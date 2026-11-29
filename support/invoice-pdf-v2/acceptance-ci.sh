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
render > "$1/multilingual.pdf"
render > "$d/replay.pdf"
cmp "$1/multilingual.pdf" "$d/replay.pdf"
pdfinfo "$1/multilingual.pdf" | tee "$1/multilingual-info.txt"
grep -E '^Pages: +1$' "$1/multilingual-info.txt"
grep -E '^Page size: +595.28 x 841.89 pts' "$1/multilingual-info.txt"
pdffonts "$1/multilingual.pdf" | tee "$1/multilingual-fonts.txt"
for font in NotoSansKhmer NotoSansThai NotoSansCJK NotoSans; do grep -F "$font" "$1/multilingual-fonts.txt"; done
awk 'NR>2 {if($(NF-4)!="yes" || $(NF-2)!="yes")exit 1; n++} END {if(n<4)exit 1}' "$1/multilingual-fonts.txt"
pdftotext -layout "$1/multilingual.pdf" "$1/multilingual-text.txt"
python3 - "$1/multilingual-text.txt" <<'PY'
import sys,unicodedata
s=unicodedata.normalize("NFC",open(sys.argv[1]).read())
s="".join(s.split())
for v in ["inv-8361925047","USD45.00","សាកល្បង","示例客户","NguyễnVănAn","ลูกค้าตัวอย่าง","សេវាកម្ម","บริการ","Dịchvụ"]:
    assert unicodedata.normalize("NFC",v) in s, "missing extracted Unicode text"
PY
pdftoppm -r 150 -png -singlefile "$1/multilingual.pdf" "$1/multilingual"
echo MULTILINGUAL_PDF_PARSER_AND_EMBEDDING=PASS
