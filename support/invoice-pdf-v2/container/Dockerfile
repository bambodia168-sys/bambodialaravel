# Synthetic development image only. BASE must be an approved Noble image digest.
ARG BASE
FROM ${BASE}
RUN set -eu; . /etc/os-release; test "$VERSION_CODENAME" = noble; \
    apt-get update -qq; DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
      python3-gi python3-gi-cairo python3-cairo python3-pikepdf=8.7.1+dfsg-2build2 \
      gir1.2-pango-1.0 fontconfig poppler-utils fonts-noto-core=20201225-2 fonts-noto-cjk=1:20230817+repack1-3; \
    rm -rf /var/lib/apt/lists/*; \
    root=/opt/bambodia-invoice-pdf-v2; install -d -m 0755 "$root" "$root/fonts" "$root/cache"; \
    for f in NotoSans-Regular.ttf NotoSans-Bold.ttf NotoSansKhmer-Regular.ttf NotoSansThai-Regular.ttf; do \
      install -m 0644 "/usr/share/fonts/truetype/noto/$f" "$root/fonts/$f"; done; \
    install -m 0644 /usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc "$root/fonts/"; \
    printf '%s\n' '<?xml version="1.0"?>' '<!DOCTYPE fontconfig SYSTEM "urn:fontconfig:fonts.dtd">' '<fontconfig><dir>/opt/bambodia-invoice-pdf-v2/fonts</dir><cachedir>/opt/bambodia-invoice-pdf-v2/cache</cachedir></fontconfig>' > "$root/fonts.conf"; \
    /usr/bin/python3 -c 'import hashlib,json,pathlib; p=pathlib.Path("/opt/bambodia-invoice-pdf-v2"); (p/"manifest.json").write_text(json.dumps({f.name:hashlib.sha256(f.read_bytes()).hexdigest() for f in sorted((p/"fonts").iterdir())}))'; \
    chmod 0644 "$root/manifest.json" "$root/fonts.conf"; \
    FONTCONFIG_FILE="$root/fonts.conf" FONTCONFIG_PATH="$root" fc-cache -f; \
    /usr/bin/python3 -c 'import cairo,gi,pikepdf; gi.require_version("Pango","1.0"); from gi.repository import Pango; assert (Pango.version_string(),cairo.cairo_version_string(),cairo.version,gi.__version__,pikepdf.__version__)==("1.52.1","1.18.0","1.25.1","3.48.2","8.7.1")'; \
    dpkg-query -W > "$root/packages.tsv"
COPY --chown=0:0 --chmod=0555 render.py /opt/bambodia-invoice-pdf-v2/render.py
ENV HOME=/tmp PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1
USER 65532:65532
ENTRYPOINT ["/usr/bin/python3","-I","/opt/bambodia-invoice-pdf-v2/render.py"]
