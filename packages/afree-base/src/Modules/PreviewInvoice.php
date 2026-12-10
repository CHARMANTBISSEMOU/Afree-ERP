<?php
declare(strict_types=1);
namespace Afree\Base\Modules;

final class PreviewInvoice
{
    public const NUMBER='EX-001';
    public const CUSTOMER='École Les Acacias';
    public const TOTAL=50000;
    public const PAID=20000;
    public static function amount(int $value): string
    {
        return number_format($value,0,',',' ').' FCFA';
    }
    public static function pdf(): string
    {
        $lines=[
            'AFREE-ERP', 'Exemple de facture '.self::NUMBER, 'Document fictif, sans valeur comptable.',
            'Client : Ecole Les Acacias',
            'Montant facture : '.self::amount(self::TOTAL),
            'Montant encaisse : '.self::amount(self::PAID),
            'Reste a recevoir : '.self::amount(self::TOTAL-self::PAID),
        ];
        $stream="BT /F1 19 Tf 54 780 Td ";
        foreach ($lines as $i=>$line) {
            if ($i>0) { $stream.=$i===1?"/F1 13 Tf 0 -42 Td ":"0 -25 Td "; }
            $escaped=str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$line);
            $stream.="(".$escaped.") Tj ";
        }
        $stream.="ET\n";
        $objects=[
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream',
        ];
        $pdf="%PDF-1.4\n"; $offsets=[];
        foreach ($objects as $i=>$data) { $offsets[]=strlen($pdf); $pdf.=($i+1)." 0 obj\n".$data."\nendobj\n"; }
        $xref=strlen($pdf);
        $pdf.="xref\n0 6\n0000000000 65535 f \n";
        foreach ($offsets as $offset) { $pdf.=sprintf("%010d 00000 n \n",$offset); }
        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
