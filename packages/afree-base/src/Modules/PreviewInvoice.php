<?php
declare(strict_types=1);
namespace Afree\Base\Modules;

use Afree\Base\Documents\MonochromePdf;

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
    public static function pdf(?string $logo = null, ?string $mime = null): string
    {
        return (new MonochromePdf)->render([
            'Exemple de facture '.self::NUMBER,
            'Document fictif, sans valeur comptable.',
            'Client : '.self::CUSTOMER,
        ], $logo, $mime, null, [
            'Montant de la facture : '.self::amount(self::TOTAL),
            'Montant encaissé : '.self::amount(self::PAID),
            'Reste à recevoir : '.self::amount(self::TOTAL-self::PAID),
        ]);
    }
}
