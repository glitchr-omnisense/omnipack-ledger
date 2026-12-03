<?php

namespace Base\Ledger\Tax\France;

use Base\Ledger\Tax\FormEdition as F;

/**
 * The return of the withholding on income from movable capital, 2777-SD (cerfa 10024*35), 2026, for the dividends
 * paid in a month to individuals, as pure data: EA the prélèvement on the income distributed (12,8 %) [2777-sd_5335
 * p.1-2], and the social levies of cadre 10 on the same base - QI the CSG at the rate applying since 1 January 2026
 * (10,6 %), QH the prélèvement de solidarité (7,5 %), AAC the CRDS on income distributed (its 0,5 % is not printed:
 * not verified) [p.4]. Which total rate of the social levies applies to dividends (17,2 % or 18,6 %, both printed for
 * the instalments) is not verified. The other lines of the form are left to the online form.
 */
final class Form2777 extends F
{
    public const RATES = ['EA' => 0.128, 'QI' => 0.106, 'QH' => 0.075, 'AAC' => 0.005];

    public function labels(): string
    {
        return 'tax.fr.2777';
    }

    protected static function editions(): array
    {
        $tables = [];
        foreach (self::RATES as $box => $rate) {
            $tables[$box] = ['columns' => 'base,tax', 'formulas' => ['tax' => [$box.'.base' => $rate]]];
        }
        $tables['total'] = ['formula' => ['EA.tax' => 1, 'QI.tax' => 1, 'QH.tax' => 1, 'AAC.tax' => 1], 'codes' => [F::AMOUNT => '']];

        return [
            2026 => [
                'code' => '2777-SD', 'registration' => '10024*35', 'filing' => 'tax.fr.filing.levy',
                'tables' => ['levies' => $tables],
            ],
        ];
    }
}
