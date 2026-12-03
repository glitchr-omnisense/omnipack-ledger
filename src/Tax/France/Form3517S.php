<?php

namespace Base\Ledger\Tax\France;

use Base\Ledger\Tax\FormEdition as F;

/**
 * The annual VAT return of the simplified regime, 3517-S-SD (CA12 / CA12E; cerfa 11417*27), millésime 2026, as pure
 * data: cadre I (the operations not taxed 01-4D, the taxed ones by rate 5A-13 with their base and tax, 16 the tax
 * due, 17-19 the gross VAT), cadre II (the deductible VAT 20-26), cadre III (28 due or 29 credit, 30 the instalments,
 * 33-35), cadre IV's taxes on company cars (70B, 70C) and their total 55, cadre VI (49-57: 51 the credit carried to
 * the next return's line 24, 57 the base of the next year's instalments) [3517-s-sd_5291 p.2-6; 3517-s-sd_5424].
 * The sector taxes of cadre IV, the energy excise (cadre V) and the refund request (cadre VII) are left to the online
 * form. A company closing its year during the year files the CA12E [3517-s-sd_5291 p.1].
 */
final class Form3517S extends F
{
    /** Rate (basis points) => the line of the taxed operations (2,1 % on line 09: not verified). */
    public const RATES = [2000 => '5A', 550 => '06', 1000 => '6C', 850 => '07', 210 => '09'];

    public function labels(): string
    {
        return 'tax.fr.3517s';
    }

    protected static function editions(): array
    {
        $typed = ['kind' => F::TYPED];
        $bt = ['columns' => 'base,tax'];
        $btTyped = ['columns' => 'base,tax', 'kind' => F::TYPED];

        return [
            2026 => [
                'code' => '3517-S-SD', 'registration' => '11417*27', 'filing' => 'tax.fr.filing.vat',
                'tables' => [
                    'I' => [
                        '01' => $typed, '02' => $typed, '03' => [], '3A' => $typed, '3B' => $typed, '04' => $typed, '4B' => $typed, '4D' => $typed,
                        '5A' => $bt, '5B' => $btTyped, '06' => $bt, '6C' => $bt, '07' => $bt, '08' => $btTyped,
                        '09' => $bt, '9A' => $btTyped, '10' => $btTyped,
                        'AA' => $btTyped, 'AB' => $btTyped, 'AC' => $btTyped, '11' => $btTyped, '12' => $btTyped, '13' => $btTyped,
                        '16' => ['formula' => ['5A.tax' => 1, '5B.tax' => 1, '06.tax' => 1, '6C.tax' => 1, '07.tax' => 1, '08.tax' => 1, '09.tax' => 1, '9A.tax' => 1, '10.tax' => 1, 'AA.tax' => 1, 'AB.tax' => 1, 'AC.tax' => 1, '11.tax' => 1, '12.tax' => 1, '13.tax' => 1]],
                        '17' => $typed, '18' => $typed, 'AD' => $typed,
                        '19' => ['formula' => ['16' => 1, '17' => 1, '18' => 1, 'AD' => 1]],
                    ],
                    'II' => [
                        '20' => [], '21' => $typed,
                        '22' => ['formula' => ['20' => 1, '21' => 1]],
                        '23' => [], '24' => ['kind' => F::CARRIED], '25' => $typed, 'AE' => $typed,
                        '26' => ['formula' => ['22' => 1, '23' => 1, '24' => 1, '25' => 1, 'AE' => 1]],
                        '2E' => $typed,
                    ],
                    'III' => [
                        '28' => ['formula' => ['19' => 1, '26' => -1], 'floor' => 0],
                        '29' => ['formula' => ['26' => 1, '19' => -1], 'floor' => 0],
                        '30' => [],
                        '33' => ['formula' => ['28' => 1, '29' => -1, '30' => -1], 'floor' => 0],
                        '34' => ['formula' => ['30' => 1, '28' => -1], 'floor' => 0],
                        '35' => ['formula' => ['29' => 1, '34' => 1]],
                    ],
                    'IV' => [
                        '70B' => $typed, '70C' => $typed,
                        '55' => ['formula' => ['70B' => 1, '70C' => 1]],
                    ],
                    'VI' => [
                        '49' => ['formula' => ['35' => 1]],
                        '50' => $typed, '52' => $typed,
                        '51' => ['formula' => ['49' => 1, '50' => -1, '52' => -1], 'floor' => 0],
                        'X5' => $typed,
                        '54' => ['formula' => ['33' => 1, 'X5' => -1], 'floor' => 0],
                        'Z5' => $typed,
                        '56' => ['formula' => ['54' => 1, '55' => 1, 'Z5' => 1]],
                        '57' => ['formula' => ['16' => 1, '11.tax' => -1, '12.tax' => -1, '22' => -1]],
                    ],
                ],
            ],
        ];
    }
}
