<?php

namespace Base\Ledger\Tax\France;

use Base\Ledger\Tax\FormEdition as F;

/**
 * The yearly summary of the income from movable capital paid, IFU 2561 (cerfa 11428*28), 2026, as pure data: per
 * beneficiary, AY the income distributed eligible to the 40 % allowance (the beneficiary's 2DC), BN the base of the
 * prélèvement (2EE) and BP its amount [2561_5575 p.1]; the boxes here are the totals of the beneficiaries' list,
 * which the worksheet draws. Each beneficiary's identity (birth date and place, address) is the associates' records',
 * not the books': it is filled in on the form. Its deadline and channel are not verified.
 */
final class Form2561 extends F
{
    public function labels(): string
    {
        return 'tax.fr.2561';
    }

    protected static function editions(): array
    {
        return [
            2026 => [
                'code' => '2561', 'registration' => '11428*28', 'filing' => 'tax.fr.filing.list',
                'tables' => [
                    'totals' => [
                        'AY' => [], 'BN' => [],
                        'BP' => ['formula' => ['BN' => Form2777::RATES['EA']]],
                    ],
                ],
            ],
        ];
    }
}
