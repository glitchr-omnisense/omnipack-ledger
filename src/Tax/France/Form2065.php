<?php

namespace Base\Ledger\Tax\France;

use Base\Ledger\Tax\FormEdition as F;

/**
 * The corporate tax return 2065-SD (cerfa 11084*28) with its 2065 bis and the liasse 2033-A to G (Form2033) of the
 * simplified regime, millésime 2026, as one form's data: the 2065's cadre C (the fiscal result: taxable at the normal
 * rate, at 15 %, or the deficit), the 2065 bis's cadre G (the distributions) and J (the gross salaries and the fees
 * paid back, for the simplified regime) [2065-sd_5381 p.1-2], then the liasse's tables. The 2065 prints no code for
 * these: their boxes are named "2065-..." here. Its identification (cadre A), activity (B), the other cadres of
 * the 2065 (capital gains, exemptions, contributions, credits) and the 2065 bis's H (each associate's pay) are
 * filled in on the form.
 */
final class Form2065 extends F
{
    public function labels(): string
    {
        return 'tax.fr.2065';
    }

    protected static function editions(): array
    {
        $editions = [];
        $none = ['codes' => [F::AMOUNT => '']]; // no code printed
        foreach (Form2033::known() as $edition) {
            $liasse = Form2033::liasse($edition);
            $tables = [
                '2065-C' => [
                    '2065-reduced' => $none,
                    '2065-normal' => ['formula' => ['B370' => 1, '2065-reduced' => -1], 'floor' => 0] + $none,
                    '2065-deficit' => ['formula' => ['B372' => 1]] + $none,
                ],
                '2065-bis' => [
                    '2065-G' => $none,
                    '2065-J-a' => $none,
                    '2065-J-b' => $none,
                ],
            ];
            foreach ($liasse['tables'] as $table => $lines) {
                foreach ($lines as $box => $line) {
                    $tables[$table][(string) $box] = $line + ['key' => 'tax.fr.2033.'.$box];
                }
            }
            $editions[$edition] = ['code' => '2065-SD', 'registration' => '11084*28', 'filing' => 'tax.fr.filing.results', 'tables' => $tables, 'accounts' => $liasse['accounts']];
        }

        return $editions;
    }
}
