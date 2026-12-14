<?php

declare(strict_types=1);

namespace Afree\Purchase\Domain\Money;

use InvalidArgumentException;

final class DecimalMath
{
    public static function parseScaledInt(string|int , int ): int
    {
         = trim((string) );
        if ( === '' || !preg_match('/^[+-]?(\d+(\.\d+)?|\.\d+)$/', )) {
            throw new InvalidArgumentException("Invalid decimal value: {}");
        }

        if ( < 0 ||  > 9) {
            throw new InvalidArgumentException("Unsupported scale: {}");
        }

         = str_starts_with(, '-');
         = ltrim(, '+-');
        if (str_starts_with(, '.')) {
             = '0' . ;
        }

         = explode('.', , 2);
         = [0] === '' ? '0' : [0];
         = [1] ?? '';

        if (strlen() > ) {
             = substr(, 0, );
        } else {
             = str_pad(, , '0');
        }

         = ltrim( . , '0');
         =  === '' ? 0 : (int) ;

        return  ? - : ;
    }

    public static function formatScaledInt(int , int ): string
    {
        if ( === 0) {
            return (string) ;
        }

         =  < 0;
         = str_pad((string) abs(),  + 1, '0', STR_PAD_LEFT);
         = substr(, 0, -);
         = substr(, -);
         =  . '.' . ;

        return  ? '-' .  : ;
    }

    public static function multiplyQuantityAndPrice(string , string , int  = 2): string
    {
         = 6;
         = self::parseScaledInt(, );
         = self::parseScaledInt(, );

        if ( < 0 ||  < 0) {
            throw new InvalidArgumentException('Quantity and unit price must be non-negative.');
        }

         = (int) (10 ** );
         =  * ;
         = intdiv( + intdiv(, 2), );

        return self::formatScaledInt(, );
    }

    public static function addMoney(string , string , int  = 2): string
    {
         = self::parseScaledInt(, ) + self::parseScaledInt(, );

        return self::formatScaledInt(, );
    }

    public static function subtractQuantity(string , string , int  = 6): string
    {
         = self::parseScaledInt(, ) - self::parseScaledInt(, );

        return self::formatScaledInt(, );
    }

    public static function compareDecimal(string , string , int  = 6): int
    {
         = self::parseScaledInt(, );
         = self::parseScaledInt(, );

        return  <=> ;
    }
}