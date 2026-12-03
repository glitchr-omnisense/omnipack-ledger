<?php

namespace Base\Ledger\Tax\France;

use Base\Ledger\Tax\FormEdition as F;

/**
 * The corporate tax instalment, relevé d'acompte 2571-SD (cerfa 12403*24), « ACOMPTE 2026 », as pure data: the back's
 * « aide au calcul d'acompte » (A01-A18: the instalment at 25 % - 6,25 % of the base - and at the reduced 15 % -
 * 3,75 % -, the regularisation of the first one, the credits imputed) and the front's boxes 01, 03, 10, 12, 13
 * [2571-sd_5288 p.1-2; 2571-sd_5289 p.1-2]. The company's contributions (B01-B11: CSB above 763 000 € of tax, CRL,
 * CES, CTM) are left out: a small company owes none of them.
 */
final class Form2571 extends F
{
    /** Instalment rates: a quarter of the normal (25 %) and of the reduced (15 %) rate. */
    public const NORMAL_RATE = 0.0625;
    public const REDUCED_RATE = 0.0375;

    /** The reduced rate's profit ceiling for twelve months, in cents. */
    public const REDUCED_CEILING = 4250000;

    /** No instalment when the tax of the reference year does not exceed 3 000 €, in cents. */
    public const DISPENSE = 300000;

    public function labels(): string
    {
        return 'tax.fr.2571';
    }

    protected static function editions(): array
    {
        $typed = ['kind' => F::TYPED];

        return [
            2026 => [
                'code' => '2571-SD', 'registration' => '12403*24', 'filing' => 'tax.fr.filing.payment',
                'tables' => [
                    'help' => [
                        'A01' => ['columns' => 'base,amount', 'kind' => F::CARRIED, 'formulas' => ['amount' => ['A01.base' => self::NORMAL_RATE]]],
                        'A02' => ['columns' => 'base,amount', 'kind' => F::CARRIED, 'formulas' => ['amount' => ['A02.base' => self::REDUCED_RATE]]],
                        'A03' => $typed,
                        'A04' => ['formula' => ['A01' => 1, 'A02' => 1, 'A03' => 1]],
                        'A05' => ['kind' => F::CARRIED],
                        'A06' => ['formula' => ['A04' => 1, 'A05' => 1]],
                        'A07' => $typed, 'A08' => $typed, 'A09' => $typed, 'A10' => $typed, 'A11' => $typed,
                        'A12' => $typed, 'A13' => $typed, 'A14' => $typed, 'A15' => $typed, 'A16' => $typed,
                        'A17' => ['formula' => ['A07' => 1, 'A08' => 1, 'A09' => 1, 'A10' => 1, 'A11' => 1, 'A12' => 1, 'A13' => 1, 'A14' => 1, 'A15' => 1, 'A16' => 1]],
                        'A18' => ['formula' => ['A06' => 1, 'A17' => -1], 'floor' => 0],
                    ],
                    'front' => [
                        '01' => ['formula' => ['A17' => 1]],
                        '03' => ['formula' => ['A18' => 1]],
                        '10' => ['formula' => ['03' => 1]],
                        '13' => $typed,
                        '12' => ['formula' => ['10' => 1, '13' => 1]],
                    ],
                ],
            ],
        ];
    }

    /**
     * The instalments' days of a fiscal year (CGI, ann. III, art. 360 bis), the 15th of March, June, September and
     * December the closing day names for the last one [2571-sd_5289 p.1] - « Du 20 août au 19 novembre N : 15
     * décembre N-1, 15 mars N, 15 juin N, 15 septembre N » -, as many as the year holds quarterly days (the rule of
     * omnistate/france's register, which numbers the obligations fr.is.instalment.1..4 the same way).
     *
     * @return list<\DateTimeImmutable>
     */
    public static function dates(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $day = (int) $end->format('nd');
        $lastMonth = match (true) {
            $day >= 1120 || $day <= 219 => 12,
            $day <= 519 => 3,
            $day <= 819 => 6,
            default => 9,
        };
        $last = new \DateTimeImmutable(sprintf('%04d-%02d-15', (int) $end->format('Y'), $lastMonth));
        if ($last > $end->modify('+26 days')) {
            $last = $last->modify('-1 year');
        }
        $count = 0;
        for ($date = new \DateTimeImmutable(sprintf('%04d-03-15', (int) $start->format('Y'))); $date <= $end; $date = $date->modify('+3 months')) {
            $count += $date >= $start ? 1 : 0;
        }
        $dates = [];
        for ($n = max(1, $count) - 1; $n >= 0; --$n) {
            $dates[] = $last->modify(sprintf('-%d months', 3 * $n));
        }

        return $dates;
    }

    /**
     * The bases of the instalments from a reference year's taxable result (2033-B line 370, in cents) brought to
     * twelve months: the reduced rate's part (up to 42 500 €, when the company qualifies) and the normal rate's.
     *
     * @return array{normal: int, reduced: int, tax: int} the bases, and the year's corporate tax they stand for
     */
    public static function bases(int $result, int $months, bool $reduced = true): array
    {
        $result = $months > 0 && 12 !== $months ? intdiv($result * 12, $months) : $result;
        $result = max(0, $result);
        $low = $reduced ? min($result, self::REDUCED_CEILING) : 0;

        return ['normal' => $result - $low, 'reduced' => $low, 'tax' => (int) round(($result - $low) * 0.25 + $low * 0.15)];
    }
}
