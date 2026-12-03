<?php

namespace Base\Ledger\Tax\France;

use Base\Ledger\Tax\FormEdition as F;

/**
 * The French VAT return of the normal regime, 3310-CA3-SD (cerfa 10963*31), millésime 2026, as pure data: cadre A
 * (the operations, A1-F9), cadre B (the gross VAT by rate, 08-5B, 16-18; the deductible VAT 19-2E; 25 credit or TD
 * due; 26-32). The numbering is the 2026 form's [3310-ca3-sd_5377 p.1-2]: the operations are A1 (sales), B2
 * (intra-EU acquisitions), E2 (other non-taxable operations), the 10 % rate 9B, the 5,5 % rate 09, the 2,1 % rate
 * of mainland France T6. The rate lines of the overseas departments, Corsica, petroleum products and imports are
 * left to the online form (none of the books' codes give them).
 */
final class Form3310CA3 extends F
{
    /** Rate (basis points) => the line of the gross VAT. */
    public const RATES = [2000 => '08', 550 => '09', 1000 => '9B', 850 => '10', 210 => 'T6'];

    public function labels(): string
    {
        return 'tax.fr.3310ca3';
    }

    protected static function editions(): array
    {
        $bt = 'base,tax';

        return [
            2026 => [
                'code' => '3310-CA3-SD', 'registration' => '10963*31', 'filing' => 'tax.fr.filing.vat',
                'tables' => [
                    'A' => [
                        'A1' => [], 'A2' => ['kind' => F::TYPED], 'A3' => [], 'A4' => ['kind' => F::TYPED], 'A5' => ['kind' => F::TYPED],
                        'B1' => ['kind' => F::TYPED], 'B2' => [], 'B3' => ['kind' => F::TYPED], 'B4' => ['kind' => F::TYPED], 'B5' => ['kind' => F::TYPED],
                        'E1' => ['kind' => F::TYPED], 'E2' => [], 'E3' => ['kind' => F::TYPED], 'E4' => ['kind' => F::TYPED], 'E5' => ['kind' => F::TYPED], 'E6' => ['kind' => F::TYPED],
                        'F1' => ['kind' => F::TYPED], 'F2' => ['kind' => F::TYPED], 'F3' => ['kind' => F::TYPED], 'F4' => ['kind' => F::TYPED], 'F5' => ['kind' => F::TYPED],
                        'F6' => ['kind' => F::TYPED], 'F7' => ['kind' => F::TYPED], 'F8' => ['kind' => F::TYPED], 'F9' => ['kind' => F::TYPED],
                    ],
                    'B' => [
                        '08' => ['columns' => $bt], '09' => ['columns' => $bt], '9B' => ['columns' => $bt],
                        '10' => ['columns' => $bt], '11' => ['columns' => $bt, 'kind' => F::TYPED], 'T6' => ['columns' => $bt],
                        '13' => ['columns' => $bt],
                        '15' => ['kind' => F::TYPED], '5B' => ['kind' => F::TYPED],
                        '16' => ['formula' => ['08.tax' => 1, '09.tax' => 1, '9B.tax' => 1, '10.tax' => 1, '11.tax' => 1, 'T6.tax' => 1, '13.tax' => 1, '15' => 1, '5B' => 1]],
                        '17' => [], '18' => ['kind' => F::TYPED],
                    ],
                    'C' => [
                        '19' => [], '20' => [], '21' => ['kind' => F::TYPED], '22' => ['kind' => F::CARRIED], '2C' => ['kind' => F::TYPED],
                        '23' => ['formula' => ['19' => 1, '20' => 1, '21' => 1, '22' => 1, '2C' => 1]],
                        '24' => ['kind' => F::TYPED], '2E' => ['kind' => F::TYPED],
                    ],
                    'D' => [
                        '25' => ['formula' => ['23' => 1, '16' => -1], 'floor' => 0],
                        'TD' => ['formula' => ['16' => 1, '23' => -1], 'floor' => 0],
                        '26' => ['kind' => F::TYPED], 'AA' => ['kind' => F::TYPED],
                        '27' => ['formula' => ['25' => 1, '26' => -1, 'AA' => -1], 'floor' => 0],
                        'X5' => ['kind' => F::TYPED],
                        '28' => ['formula' => ['TD' => 1, 'X5' => -1], 'floor' => 0],
                        '29' => ['kind' => F::TYPED], 'Z5' => ['kind' => F::TYPED], 'AB' => ['kind' => F::TYPED],
                        '32' => ['formula' => ['28' => 1, '29' => 1, 'Z5' => 1, 'AB' => -1]],
                    ],
                ],
            ],
        ];
    }

    /**
     * The boxes of Report\VatReturn's deprecated `boxes` key, numbered as this form: A1, B2, E2, the rates, 16, 17,
     * 19, 20, 23, 25 or TD, 28.
     *
     * @param array{operations: array{sales: int, acquisitions: int, exempt: int}, rates: list<array{rate: int, base: int, vat: int}>, gross: int, reverse_charge: array{base: int, vat: int}, deductible: array{fixed_assets: int, goods_services: int, total: int}, net_due: int, credit: int} $report
     *
     * @return list<array{box: string, label: string, base: ?int, amount: ?int}>
     */
    public static function legacyBoxes(array $report): array
    {
        $boxes = [
            ['box' => 'A1', 'label' => 'Ventes, prestations de services', 'base' => $report['operations']['sales'], 'amount' => null],
            ['box' => 'B2', 'label' => 'Acquisitions intracommunautaires', 'base' => $report['operations']['acquisitions'], 'amount' => null],
            ['box' => 'E2', 'label' => 'Autres opérations non imposables', 'base' => $report['operations']['exempt'], 'amount' => null],
        ];
        $labels = ['08' => 'Taux normal 20 %', '09' => 'Taux réduit 5,5 %', '9B' => 'Taux réduit 10 %', '10' => 'Taux normal 8,5 % (DOM)', 'T6' => 'Taux de 2,1 % (France continentale)'];
        foreach ($report['rates'] as $line) {
            $box = self::RATES[$line['rate']] ?? '';
            $boxes[] = ['box' => $box, 'label' => $labels[$box] ?? sprintf('Taux %s %%', rtrim(rtrim(number_format($line['rate'] / 100, 2, ',', ''), '0'), ',')), 'base' => $line['base'], 'amount' => $line['vat']];
        }
        array_push($boxes,
            ['box' => '16', 'label' => 'Total de la TVA brute due', 'base' => null, 'amount' => $report['gross']],
            ['box' => '17', 'label' => 'Dont TVA sur acquisitions intracommunautaires', 'base' => null, 'amount' => $report['reverse_charge']['vat']],
            ['box' => '19', 'label' => 'TVA déductible : biens constituant des immobilisations', 'base' => null, 'amount' => $report['deductible']['fixed_assets']],
            ['box' => '20', 'label' => 'TVA déductible : autres biens et services', 'base' => null, 'amount' => $report['deductible']['goods_services']],
            ['box' => '23', 'label' => 'Total TVA déductible', 'base' => null, 'amount' => $report['deductible']['total']],
            ['box' => '25', 'label' => 'Crédit de TVA', 'base' => null, 'amount' => $report['credit']],
            ['box' => 'TD', 'label' => 'TVA due', 'base' => null, 'amount' => $report['net_due']],
            ['box' => '28', 'label' => 'TVA nette due', 'base' => null, 'amount' => $report['net_due']],
        );

        return $boxes;
    }
}
