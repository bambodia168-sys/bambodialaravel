#!/usr/bin/python3
"""Fixed Pango/Cairo A4 renderer. JSON stdin, PDF stdout, no markup or external inputs."""
import hashlib
import io
import json
import os
import re
import resource
import sys
import unicodedata
from pathlib import Path

ROOT = Path("/opt/bambodia-invoice-pdf-v2")
FONTS = ("NotoSans-Regular.ttf", "NotoSans-Bold.ttf", "NotoSansKhmer-Regular.ttf",
         "NotoSansThai-Regular.ttf", "NotoSansCJK-Regular.ttc")
MAX = 2 * 1024 * 1024

def approved(p):
    if p.is_symlink() or p.stat().st_uid != 0 or p.stat().st_mode & 0o022:
        raise ValueError("unapproved runtime")
    return p

def main():
    resource.setrlimit(resource.RLIMIT_CPU, (10, 10))
    resource.setrlimit(resource.RLIMIT_AS, (768*1024*1024, 768*1024*1024))
    resource.setrlimit(resource.RLIMIT_CORE, (0, 0))
    approved(ROOT)
    approved(ROOT / "fonts")
    manifest = json.loads(approved(ROOT / "manifest.json").read_text())
    if set(manifest) != set(FONTS) or set(p.name for p in (ROOT / "fonts").iterdir()) != set(FONTS):
        raise ValueError("unapproved font set")
    for name in FONTS:
        if hashlib.sha256(approved(ROOT / "fonts" / name).read_bytes()).hexdigest() != manifest[name]:
            raise ValueError("unapproved font bytes")
    approved(ROOT / "fonts.conf")
    os.environ["FONTCONFIG_FILE"] = str(ROOT / "fonts.conf")
    os.environ["FONTCONFIG_PATH"] = str(ROOT)
    import cairo
    import gi
    import pikepdf
    if pikepdf.__version__ != '8.7.1':
        raise ValueError('unapproved PDF metadata runtime')
    gi.require_version("Pango", "1.0")
    gi.require_version("PangoCairo", "1.0")
    from gi.repository import Pango, PangoCairo
    if (Pango.version_string(), cairo.cairo_version_string(), cairo.version, gi.__version__) != ("1.52.1", "1.18.0", "1.25.1", "3.48.2"):
        raise ValueError("unapproved rendering runtime")
    raw = sys.stdin.buffer.read(16385)
    if len(raw) > 16384:
        raise ValueError("oversize input")
    d = json.loads(raw)
    if (d["template_version"] != "invoice-v1" or d["tax_invoice"] is not False
        or not re.fullmatch(r"inv-[1-9][0-9]{9}", d["invoice_number"])
        or d["currency"] != "USD" or not re.fullmatch(r"[0-9]{1,10}\.[0-9]{2}", d["total"])
        or d["subtotal"] != d["total"] or len(d["items"]) != 1
        or d["items"][0]["quantity"] != 1 or d["items"][0]["line_total"] != d["total"]):
        raise ValueError("invalid snapshot")
    void = d.get("void")
    if void is not None and (not isinstance(void,dict) or set(void)!={"reason","voided_at"} or not re.fullmatch(r"\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00",void["voided_at"])):
        raise ValueError("invalid void metadata")
    def checked(value, limit=255):
        if not isinstance(value, str) or not value or len(value) > limit:
            raise ValueError("invalid text")
        # Reject controls, bidi overrides and unsupported glyphs, never normalize identities.
        if any(unicodedata.category(ch) in ("Cc", "Cs", "Co", "Cn") or
               (unicodedata.category(ch) == "Cf" and ch not in "\u200b\u200c\u200d") for ch in value):
            raise ValueError("unsupported text")
        return value
    out = io.BytesIO()
    surface = cairo.PDFSurface(out, 595.28, 841.89)
    surface.restrict_to_version(cairo.PDFVersion.VERSION_1_4)
    surface.set_metadata(cairo.PDFMetadata.CREATE_DATE, d["issued_at"])
    surface.set_metadata(cairo.PDFMetadata.MOD_DATE, d["issued_at"])
    surface.set_metadata(cairo.PDFMetadata.TITLE, ("Bambodia VOID invoice " if void else "Bambodia invoice ") + d["invoice_number"])
    cr = cairo.Context(surface)
    # Cairo shapes visual glyphs correctly, but some Khmer pre-base vowels
    # are extracted in visual rather than logical order. Delimit each
    # non-ASCII field for a safe, exact ActualText mapping below.
    logical_fields=[]
    cr.tag_begin('Document', '')
    navy=(.12,.23,.42); ink=(.12,.17,.24); muted=(.35,.42,.50); pale=(.94,.96,.98)
    def rect(x,y,w,h,color):
        cr.set_source_rgb(*color); cr.rectangle(x,y,w,h); cr.fill()
    def layout(value,width,size=11,bold=False,right=False):
        l=PangoCairo.create_layout(cr)
        PangoCairo.context_set_resolution(l.get_context(),72)
        l.context_changed()
        fd=Pango.FontDescription()
        fd.set_family("Noto Sans,Noto Sans Khmer,Noto Sans Thai,Noto Sans CJK SC")
        fd.set_absolute_size(size*Pango.SCALE)
        if bold: fd.set_weight(Pango.Weight.BOLD)
        l.set_font_description(fd)
        l.set_width(int(width*Pango.SCALE))
        l.set_wrap(Pango.WrapMode.WORD_CHAR)
        l.set_alignment(Pango.Alignment.RIGHT if right else Pango.Alignment.LEFT)
        l.set_text(checked(value),-1)
        if l.get_unknown_glyphs_count():
            raise ValueError("unsupported glyph")
        _,logical=l.get_extents()
        return l,logical.height/Pango.SCALE
    def draw(l,x,y,color=ink):
        value=l.get_text()
        marked=not value.isascii()
        if marked:
            logical_fields.append(value)
            cr.tag_begin("Span", "")
        cr.move_to(x,y);cr.set_source_rgb(*color);PangoCairo.show_layout(cr,l)
        if marked: cr.tag_end("Span")
    def text(value,x,y,w,size=11,bold=False,right=False,color=ink):
        l,h=layout(value,w,size,bold,right);draw(l,x,y,color);return h
    rect(0,0,595.28,841.89,(1,1,1));rect(36,38,523,4,navy)
    text("Bambodia",36,55,250,24,True,color=navy)
    text("Digital marketplace",36,88,250,10,color=muted)
    text("VOID INVOICE" if void else "INVOICE",330,55,229,24,True,True,color=(.65,.12,.12) if void else ink)
    text(d["invoice_number"],330,88,229,12,True,True)
    text("VOID | NOT PAYABLE | NOT A TAX INVOICE" if void else "SEALED DOCUMENT | NOT A TAX INVOICE",36,120,523,10,True,color=(.65,.12,.12) if void else muted)
    a,ah=layout(d["issuer"]["display_name"],232,12)
    b,bh=layout(d["recipient"]["display_name"],232,12)
    h=max(ah,bh)
    y=145;rect(36,y,523,h+57,pale)
    text("ISSUED BY (DISPLAY NAME)",48,y+10,232,10,True,color=muted)
    text("BILL TO (DISPLAY NAME)",310,y+10,232,10,True,color=muted)
    draw(a,48,y+30);draw(b,310,y+30)
    y+=h+73
    fields=[("ORDER REFERENCE",d["order_reference"],36,178),("ISSUED AT (UTC)",d["issued_at"],230,200),("DUE DATE",d["due_on"] or "Not set",445,114)]
    heights=[]
    for label,value,x,w in fields:
        text(label,x,y,w,9,True,color=muted);heights.append(text(value,x,y+16,w,10))
    y+=max(heights)+36
    rect(36,y,523,30,navy)
    text("DESCRIPTION",48,y+7,340,10,True,color=(1,1,1))
    text("QTY",390,y+7,42,10,True,True,(1,1,1))
    text("AMOUNT",442,y+7,105,10,True,True,(1,1,1))
    y+=42
    item,ih=layout(d["items"][0]["description"],330,11)
    draw(item,48,y)
    text("1",390,y,42,11,right=True)
    text(d["total"],442,y,105,11,right=True)
    y+=ih+20
    rect(36,y,523,1,(.82,.85,.89));y+=12
    text("Subtotal",310,y,100,11);text("USD "+d["subtotal"],416,y,143,11,right=True);y+=27
    rect(295,y,264,38,(.91,.94,.99))
    text("TOTAL",307,y+10,100,12,True);text("USD "+d["total"],416,y+10,131,12,True,True)
    y+=55
    if void:
        reason=checked(void["reason"],180)
        l,rh=layout(reason,499,11)
        rect(36,y,523,rh+55,(.99,.92,.92))
        text("VOIDED AT (UTC): "+void["voided_at"],48,y+8,499,10,True,color=(.65,.12,.12))
        text("Void reason",48,y+25,499,10,True)
        draw(l,48,y+42)
        y+=rh+68
    # Fail closed rather than clip or truncate an identity or line item.
    if y>730: raise ValueError("layout overflow")
    text("This document is not proof of payment.",36,y,523,10,color=muted)
    text("Payment is managed separately through the linked marketplace order.",36,y+16,523,10,color=muted)
    text("Original document information is frozen at issuance.",36,y+32,523,10,color=muted)
    rect(36,780,523,1,(.82,.85,.89));text("bambodia.com",36,792,250,9,color=muted);text("1 / 1",450,792,109,9,right=True,color=muted)
    cr.tag_end("Document")
    cr.show_page();surface.finish()
    # Only parse the bounded PDF we just generated, never an uploaded PDF.
    # Use the structured QPDF writer; no string interpolation into PDF syntax.
    if logical_fields:
        with pikepdf.Pdf.open(io.BytesIO(out.getvalue())) as pdf:
            if len(pdf.pages)!=1: raise ValueError("unexpected page count")
            page=pdf.pages[0]
            instructions=[]
            stack=[]
            seen=[]
            for operands,operator in pikepdf.parse_content_stream(page):
                op=str(operator)
                if op=="BDC":
                    props=operands[1]
                    if (str(operands[0])=="/Span" and isinstance(props,pikepdf.Dictionary)
                            and "/MCID" in props):
                        if len(seen)>=len(logical_fields) or any(stack):
                            raise ValueError("unexpected logical text tag")
                        value=logical_fields[len(seen)]
                        seen.append(int(props["/MCID"]))
                        props["/ActualText"]=pikepdf.String(value)
                        stack.append(True)
                    else:
                        # Avoid a nested Cairo cluster-level ActualText
                        # overriding our exact field-level logical text.
                        if any(stack) and isinstance(props,pikepdf.Dictionary) and "/ActualText" in props:
                            del props["/ActualText"]
                        stack.append(False)
                elif op=="BMC":
                    stack.append(False)
                elif op=="EMC":
                    if not stack: raise ValueError("invalid marked content")
                    stack.pop()
                instructions.append((operands,operator))
            if stack or len(seen)!=len(logical_fields) or len(set(seen))!=len(seen):
                raise ValueError("incomplete logical text mapping")
            page.Contents=pdf.make_stream(pikepdf.unparse_content_stream(instructions))
            final=io.BytesIO()
            pdf.save(final,deterministic_id=True,force_version="1.4")
            data=final.getvalue()
    else:
        data=out.getvalue()
    if not data.startswith(b"%PDF-1.4") or len(data)>MAX: raise ValueError("invalid artifact")
    sys.stdout.buffer.write(data)

if __name__ == "__main__":
    try: main()
    except Exception:
        # Never emit invoice text or exception details.
        sys.stderr.write("multilingual PDF rendering rejected\n")
        sys.exit(1)
