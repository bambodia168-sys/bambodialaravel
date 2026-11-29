<?php

namespace App\Support\Invoices;

use RuntimeException;

/**
 * Fixed A4 invoice-v1 renderer. No HTML parser, external assets, font loading,
 * shell, network, arbitrary PDF objects or mutable rendering inputs.
 * ASCII only: reject unsupported identities instead of transliterating them.
 */
final class InvoicePdfRenderer
{
    public const MAX_BYTES=131072;

    private function literal(string $value): string
    {
        if (strlen($value)>1024 || !preg_match('/^[\x20-\x7e]*$/D',$value)) {
            throw new RuntimeException('Unsupported invoice PDF text.');
        }
        // Hex strings cannot terminate a PDF text operand or inject operators.
        return '<'.bin2hex($value).'>';
    }

    public function render(array $d): string
    {
        if (($d['template_version']??null)!=='invoice-v1' || ($d['tax_invoice']??null)!==false
            || !preg_match('/^inv-[1-9][0-9]{9}$/D',$d['invoice_number']??'')
            || ($d['currency']??null)!=='USD' || !preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$d['total']??'')
            || ($d['subtotal']??null)!==$d['total'] || count($d['items']??[])!==1
            || ($d['items'][0]['quantity']??null)!==1 || ($d['items'][0]['line_total']??null)!==$d['total']) {
            throw new RuntimeException('Unsupported invoice PDF snapshot.');
        }
        $c='';
        $text=function(float $x,float $y,int $size,string $value,bool $bold=false,string $color='0.12 0.17 0.24')use(&$c):void {
            $font=$bold?'F2':'F1';
            $c.="$color rg BT /$font $size Tf 1 0 0 1 $x $y Tm ".$this->literal($value)." Tj ET\n";
        };
        $rect=function(float $x,float $y,float $w,float $h,string $color)use(&$c):void {
            $c.="$color rg $x $y $w $h re f\n";
        };
        // 52 characters at 10pt fit within a 250pt column in Helvetica only
        // for typical text; use a conservative 23 chars for worst-case glyphs.
        $block=function(float $x,float $y,string $value,int $width,int $max)use($text):int {
            $this->literal($value);
            $lines=explode("\n",wordwrap($value,$width,"\n",true));
            if(count($lines)>$max) throw new RuntimeException('Invoice PDF field exceeds layout.');
            foreach($lines as $i=>$line) $text($x,$y-14*$i,10,$line);
            return count($lines);
        };
        $rect(0,0,595.28,841.89,'1 1 1');
        $rect(36,790,523,4,'0.12 0.23 0.42');
        $text(36,758,22,'Bambodia',true,'0.12 0.23 0.42');
        $text(36,742,10,'Digital marketplace');
        $text(390,758,22,'INVOICE',true);
        $text(390,740,12,$d['invoice_number'],true);
        $text(36,709,10,'SEALED DOCUMENT | NOT A TAX INVOICE',true);
        $rect(36,490,523,199,'0.95 0.96 0.98');
        $text(48,672,10,'ISSUED BY (DISPLAY NAME)',true);
        $text(310,672,10,'BILL TO (DISPLAY NAME)',true);
        $block(48,655,$d['issuer']['display_name'],23,12);
        $block(310,655,$d['recipient']['display_name'],23,12);
        $text(36,476,10,'ORDER REFERENCE',true);
        $text(36,459,10,$d['order_reference']);
        $text(230,476,10,'ISSUED AT (UTC)',true);
        $text(230,459,10,$d['issued_at']);
        $text(445,476,10,'DUE DATE',true);
        $text(445,459,10,$d['due_on']??'Not set');
        $rect(36,418,523,28,'0.12 0.23 0.42');
        $text(48,428,10,'DESCRIPTION',true,'1 1 1');
        $text(420,428,10,'QTY',true,'1 1 1');
        $text(476,428,10,'AMOUNT',true,'1 1 1');
        $block(48,402,$d['items'][0]['description'],35,7);
        $text(425,402,10,'1');
        $text(448,402,10,$d['total']);
        $rect(36,303,523,1,'0.82 0.85 0.89');
        $text(310,280,10,'Subtotal');
        $text(430,280,10,'USD '.$d['subtotal']);
        $rect(295,231,264,34,'0.91 0.94 0.99');
        $text(307,244,12,'TOTAL',true);
        $text(414,244,12,'USD '.$d['total'],true);
        $text(36,180,10,'This document is not proof of payment.');
        $text(36,165,10,'Payment is managed separately through the linked marketplace order.');
        $text(36,150,10,'Original document information is frozen at issuance.');
        $rect(36,72,523,1,'0.82 0.85 0.89');
        $text(36,53,9,'bambodia.com');
        $text(500,53,9,'1 / 1');
        $objects=[
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            "<< /Length ".strlen($c)." >>\nstream\n".$c."endstream",
        ];
        $pdf="%PDF-1.4\n%\xe2\xe3\xcf\xd3\n";$offsets=[0];
        foreach($objects as $i=>$object){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n".$object."\nendobj\n";}
        $xref=strlen($pdf);$pdf.="xref\n0 7\n0000000000 65535 f \n";
        foreach(array_slice($offsets,1) as $offset) $pdf.=sprintf("%010d 00000 n \n",$offset);
        $pdf.="trailer\n<< /Size 7 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
        if(strlen($pdf)>self::MAX_BYTES) throw new RuntimeException('Invoice PDF exceeds limit.');
        return $pdf;
    }
}
