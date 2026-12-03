<?php

namespace Base\Ledger\Tax\France;

use Base\Ledger\Tax\FormEdition as F;

/**
 * The corporate tax balance, relevé de solde 2572-SD (cerfa 12404*23), « RELEVE DE SOLDE 2026 », as pure data: I-A the
 * tax of the year (I-A01 at 25 %, I-A02 at 15 %, I-A05 the gross tax), II-A to II-C the credits imputed (the
 * non-carryable ones line by line; the carryable ones and the refundable ones as their sub-totals II-B22 and II-C24,
 * itemised on the form), II-D the instalments paid and the balance (case 01) or the excess (case 06), and the
 * summary 05, 10, 11-14 [2572-sd_5285 p.1-2; 2572-sd_5286]. The company's contributions (CSB 3,3 % above 763 000 €
 * of tax, CRL, CES, CTM: cadres III-VI) are left out: a small company owes none.
 */
final class Form2572 extends F
{
    public const NORMAL_RATE = 0.25;
    public const REDUCED_RATE = 0.15;

    public function labels(): string
    {
        return 'tax.fr.2572';
    }

    protected static function editions(): array
    {
        $typed = ['kind' => F::TYPED];

        return [
            2026 => [
                'code' => '2572-SD', 'registration' => '12404*23', 'filing' => 'tax.fr.filing.payment',
                'tables' => [
                    'I-A' => [
                        'I-A01' => ['columns' => 'base,amount', 'kind' => F::CARRIED, 'formulas' => ['amount' => ['I-A01.base' => self::NORMAL_RATE]]],
                        'I-A02' => ['columns' => 'base,amount', 'kind' => F::CARRIED, 'formulas' => ['amount' => ['I-A02.base' => self::REDUCED_RATE]]],
                        'I-A03' => $typed, 'I-A04' => $typed,
                        'I-A05' => ['formula' => ['I-A01' => 1, 'I-A02' => 1, 'I-A03' => 1, 'I-A04' => 1]],
                    ],
                    'II' => [
                        'II-A01' => $typed, 'II-A02' => $typed, 'II-A03' => $typed, 'II-A04' => $typed,
                        'II-A05' => ['formula' => ['II-A01' => 1, 'II-A02' => 1, 'II-A03' => 1, 'II-A04' => 1]],
                        'II-A06' => ['formula' => ['I-A05' => 1, 'II-A05' => -1], 'floor' => 0],
                        'II-B22' => $typed,
                        'II-B23' => ['formula' => ['II-A06' => 1, 'II-B22' => -1], 'floor' => 0],
                        'II-C24' => $typed,
                        'II-C25' => ['formula' => ['II-B23' => 1, 'II-C24' => -1], 'floor' => 0],
                        'II-D01' => [],
                        'II-E01' => $typed,
                    ],
                    'summary' => [
                        '01' => ['formula' => ['II-C25' => 1, 'II-D01' => -1], 'floor' => 0],
                        '06' => ['formula' => ['II-D01' => 1, 'II-C25' => -1], 'floor' => 0],
                        '05' => ['formula' => ['01' => 1]],
                        '10' => ['formula' => ['06' => 1]],
                        '11' => ['formula' => ['05' => 1, '10' => -1], 'floor' => 0],
                        '12' => ['formula' => ['10' => 1, '05' => -1], 'floor' => 0],
                        '13' => $typed,
                        '14' => ['formula' => ['12' => 1, '13' => -1], 'floor' => 0],
                    ],
                ],
            ],
        ];
    }
}
