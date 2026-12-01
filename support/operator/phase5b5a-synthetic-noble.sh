#!/bin/bash
# Run only on a disposable GitHub-hosted Ubuntu 24.04 CI runner.
set -Eeuo pipefail
set +x
umask 077
[[ $# == 1 && "$1" == "phase5b5a-pdf-evidence" ]]
[[ "$GITHUB_ACTIONS" == true && "$RUNNER_ENVIRONMENT" == github-hosted && "$APP_ENV" == testing && "$(lsb_release -cs)" == noble ]]
test "$(git hash-object --no-filters support/invoice-pdf-v2/render.py)" = e6587b17190c1387185d4b8d20189d0352394612
test "$(git hash-object --no-filters support/invoice-pdf-v2/prepare-ci.sh)" = db147e465264a1c4d6b90c2a602d4899dba4853e
bash support/invoice-pdf-v2/prepare-ci.sh
mkdir -m 700 "$1"
d=$(mktemp -d); trap 'rm -rf -- "$d"' EXIT
cat >"$d/original.json" <<'JSON'
{"template_version":"invoice-v1","tax_invoice":false,"invoice_number":"inv-8361925047","currency":"USD","subtotal":"45.00","total":"45.00","issuer":{"display_name":"សាកល្បង 示例客户"},"recipient":{"display_name":"Nguyễn Văn An ลูกค้าตัวอย่าง"},"order_reference":"1000000001","issued_at":"2026-11-29T05:00:00+00:00","due_on":null,"items":[{"quantity":1,"line_total":"45.00","description":"Synthetic sealed invoice item សេវាកម្ម 服务 บริการ Dịch vụ"}]}
JSON
/usr/bin/python3 - "$d" <<'PY'
import json,pathlib,sys
p=pathlib.Path(sys.argv[1])
s=json.loads((p/"original.json").read_text())
s["void"]={"reason":"Synthetic cancellation សេវាកម្ម 示例","voided_at":"2026-11-29T06:00:00+00:00"}
(p/"void.json").write_text(json.dumps(s,ensure_ascii=False))
PY
for kind in original void; do
  env -i LANG=C.UTF-8 LC_ALL=C.UTF-8 TZ=UTC /usr/bin/python3 -I support/invoice-pdf-v2/render.py <"$d/$kind.json" >"$1/$kind.pdf"
  env -i LANG=C.UTF-8 LC_ALL=C.UTF-8 TZ=UTC /usr/bin/python3 -I support/invoice-pdf-v2/render.py <"$d/$kind.json" >"$d/$kind-replay.pdf"
  cmp "$1/$kind.pdf" "$d/$kind-replay.pdf"
  pdfinfo "$1/$kind.pdf" >"$1/$kind-info.txt"
  grep -E '^Pages: +1$' "$1/$kind-info.txt"
  grep -E '^Page size: +595.28 x 841.89 pts' "$1/$kind-info.txt"
  pdffonts "$1/$kind.pdf" >"$1/$kind-fonts.txt"
  for font in NotoSansKhmer NotoSansThai NotoSansCJK NotoSans; do grep -F "$font" "$1/$kind-fonts.txt" >/dev/null; done
  awk 'NR>2 {if($(NF-4)!="yes" || $(NF-2)!="yes")exit 1; n++} END {if(n<4)exit 1}' "$1/$kind-fonts.txt"
  pdftotext -layout "$1/$kind.pdf" "$1/$kind-layout.txt"
  pdftotext -raw "$1/$kind.pdf" "$1/$kind-raw.txt"
  pdftoppm -r 150 -png -singlefile "$1/$kind.pdf" "$1/$kind"
done
/usr/bin/python3 - "$1" <<'PY'
import pathlib,sys,unicodedata
p=pathlib.Path(sys.argv[1])
def norm(s):return "".join(unicodedata.normalize("NFC",s).split())
for kind in ("original","void"):
    texts=[norm((p/(kind+"-"+m+".txt")).read_text()) for m in ("layout","raw")]
    required=["inv-8361925047","USD45.00","សាកល្បង","示例客户","Nguyễn Văn An","ลูกค้าตัวอย่าง","សេវាកម្ម","บริการ","Dịch vụ","NOT A TAX INVOICE"]
    if kind=="void":required+=["VOID INVOICE","NOT PAYABLE","Synthetic cancellation សេវាកម្ម 示例"]
    assert all(any(norm(v) in t for t in texts) for v in required),kind
    assert (p/(kind+".pdf")).stat().st_size<=2097152
    print("SYNTHETIC_"+kind.upper()+"_PDF=PASS")
PY
dpkg-query -W -f='${Package}\t${Version}\n' python3-gi python3-gi-cairo python3-cairo python3-pikepdf gir1.2-pango-1.0 fonts-noto-core fonts-noto-cjk >"$1/packages.tsv"
cp /opt/bambodia-invoice-pdf-v2/manifest.json "$1/font-manifest.json"
(cd "$1"; sha256sum -- *.pdf *.png *.txt packages.tsv font-manifest.json >manifest.sha256)
echo SYNTHETIC_MULTILINGUAL_ORIGINAL_AND_VOID=PASS
