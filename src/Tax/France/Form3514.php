<?php

namespace Base\Ledger\Tax\France;

use Base\Ledger\Tax\FormEdition as F;

/**
 * The VAT instalment of the simplified regime, avis d'acompte 3514-SD (cerfa 11744*10, « Juin 2015 », the latest
 * edition published), as pure data: cadre 1 (01 the instalment expected or modulated, 02 the credit of the last
 * CA12/CA12E deducted, 03 what is paid, 04 the suspension asked) and cadre 2 (05-08, the refund of the VAT on
 * investments) [3514-sd_741 p.2]. The instalment expected is 55 % (July) or 40 % (December) of line 57 of the last
 * CA12/CA12E, none under 1 000 € [3517-s-sd_5424 p.10; 3514-sd_741 p.1]. Whether today's online screen still has
 * these lines is not verified.
 */
final class Form3514 extends F
{
    /** The share of line 57 each instalment is: July 55 %, December 40 %. */
    public const SHARES = ['07' => 0.55, '12' => 0.40];

    /** No instalment when line 57 of the last CA12/CA12E is under 1 000 €, in cents. */
    public const DISPENSE = 100000;

    public function labels(): string
    {
        return 'tax.fr.3514';
    }

    protected static function editions(): array
    {
        return [
            2015 => [
                'code' => '3514-SD', 'registration' => '11744*10', 'filing' => 'tax.fr.filing.vat',
                'tables' => [
                    'instalment' => [
                        '01' => ['kind' => F::CARRIED],
                        '02' => ['kind' => F::CARRIED],
                        '03' => ['formula' => ['01' => 1, '02' => -1], 'floor' => 0],
                        '04' => ['kind' => F::TYPED, 'unit' => 'count'],
                    ],
                    'refund' => [
                        '05' => ['kind' => F::TYPED], '06' => ['kind' => F::TYPED],
                        '07' => ['formula' => ['06' => 1, '05' => -1], 'floor' => 0],
                        '08' => ['kind' => F::TYPED],
                    ],
                ],
            ],
        ];
    }
}
