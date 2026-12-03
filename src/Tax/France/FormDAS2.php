<?php

namespace Base\Ledger\Tax\France;

use Base\Ledger\Tax\FormEdition as F;

/**
 * The yearly return of the fees, commissions and brokerage paid to third parties, DAS2 (DAS2-T-SD; notice 2025), as
 * pure data: a list of beneficiaries - each with its identity and the sums by nature (H fees, C commissions, CO
 * brokerage, R rebates, JP directors' fees, DA/DI authors' and inventors' rights, AR other) - of those above 2 400 €
 * a year [das2_5236 p.1, BOI-BIC-DECLA-30-70-20 § 140]. Its boxes here are the list's totals; the list itself is
 * the worksheet's.
 */
final class FormDAS2 extends F
{
    /** The sums of a beneficiary below this a year (cents) are not declared. */
    public const THRESHOLD = 240000;

    /** Account prefix => the nature of the sums (the form's code). */
    public const NATURES = ['6226' => 'H', '6222' => 'H', '6221' => 'C', '6224' => 'CO'];

    public function labels(): string
    {
        return 'tax.fr.das2';
    }

    protected static function editions(): array
    {
        return [
            2026 => [
                'code' => 'DAS2-T-SD', 'registration' => null, 'filing' => 'tax.fr.filing.list',
                'tables' => [
                    'summary' => [
                        'beneficiaries' => ['unit' => 'count', 'codes' => [F::AMOUNT => '']],
                        'total' => ['codes' => [F::AMOUNT => '']],
                    ],
                ],
            ],
        ];
    }
}
