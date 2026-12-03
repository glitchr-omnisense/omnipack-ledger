<?php

namespace Base\Ledger\Tax\France;

use Base\Ledger\Tax\FormEdition as F;

/**
 * The liasse of the simplified regime, tableaux 2033-A-SD to 2033-G-SD (cerfa 15948*08), millésime 2026, as pure
 * data [2033-sd_5394; notice 2033-sd_5395]: A the balance sheet (gross, depreciation, net), B the income statement
 * and the fiscal result (310, 312-372), C the fixed assets and their depreciation (I, II; the disposals of III are
 * typed: no asset register), D the provisions (I-A), the non-deductible ones (780, typed), the deficits carried (II)
 * and the VAT (374, 378), E the staff and the value added, F and G the counts of the capital's holders and the
 * subsidiaries (their identities are filled in on the form).
 *
 * Every box is named by its table's letter and its code ("B310", "E310", "A137", "E137": the codes repeat from one
 * table to another); a cell prints its code. The PCG accounts → lines mapping of A and B is ours (the notice maps
 * accounts only for 2033-E): to be reviewed by an accountant. C and D read movements per category of accounts
 * (CATEGORIES, DEPRECIATION, PROVISIONS).
 */
final class Form2033 extends F
{
    /** 2033-C I: the gross fixed assets per category, box => account prefixes. */
    public const CATEGORIES = [
        'C400' => ['207'], 'C410' => ['201', '203', '205', '206', '208'], 'C420' => ['211', '212'], 'C430' => ['213', '214'],
        'C440' => ['215'], 'C450' => ['2181'], 'C460' => ['2182'], 'C470' => ['2183', '2184', '2185', '2186', '2187', '2188', '22', '23'],
        'C480' => ['26', '27'],
    ];

    /** 2033-C II: the depreciation per category, box => account prefixes. */
    public const DEPRECIATION = [
        'C495' => ['2807'], 'C500' => ['2801', '2803', '2805', '2806', '2808'], 'C510' => ['2811', '2812'], 'C520' => ['2813', '2814'],
        'C530' => ['2815'], 'C540' => ['28181'], 'C550' => ['28182'], 'C560' => ['28183', '28184', '28185', '28186', '28187', '28188', '282'],
    ];

    /** 2033-D I-A: the provisions per nature, box => account prefixes. */
    public const PROVISIONS = [
        'D600' => ['145'], 'D610' => ['142', '143', '144', '146', '147', '148'], 'D620' => ['15'], 'D630' => ['29'],
        'D640' => ['39'], 'D650' => ['491'], 'D660' => ['492', '493', '494', '495', '496', '497', '498', '499', '59'],
    ];

    public function labels(): string
    {
        return 'tax.fr.2033';
    }

    /**
     * The liasse's tables and accounts of an edition, for the 2065 that carries them (Form2065).
     *
     * @return array{tables: array<string, array<string, array<string, mixed>>>, accounts: array<string, string>}
     */
    public static function liasse(int $edition): array
    {
        $definition = static::editions()[$edition];

        return ['tables' => $definition['tables'], 'accounts' => $definition['accounts']];
    }

    protected static function editions(): array
    {
        $typed = ['kind' => F::TYPED];
        $count = ['kind' => F::TYPED, 'unit' => 'count'];
        $code = static fn (string $box, array $line = []): array => $line + ['codes' => [F::AMOUNT => substr($box, 1)]];
        $sum = static fn (array $boxes, string $column = F::AMOUNT): array => array_fill_keys(array_map(static fn (string $b) => F::cell($b, $column), $boxes), 1);

        // 2033-A actif: gross and depreciation read from the accounts, net worked out.
        $asset = static fn (string $box, string $gross, string $depreciation): array => [
            'columns' => 'gross,depreciation,net', 'codes' => ['gross' => $gross, 'depreciation' => $depreciation, 'net' => ''],
            'side' => ['gross' => 'debit', 'depreciation' => 'credit'], 'formulas' => ['net' => [$box.'.gross' => 1, $box.'.depreciation' => -1]],
        ];
        $assetTotal = static fn (string $box, array $boxes, string $gross, string $depreciation) => [
            'columns' => 'gross,depreciation,net', 'codes' => ['gross' => $gross, 'depreciation' => $depreciation, 'net' => ''],
            'formulas' => ['gross' => $sum($boxes, 'gross'), 'depreciation' => $sum($boxes, 'depreciation'), 'net' => $sum($boxes, 'net')],
        ];
        $fixed = ['A010', 'A014', 'A028', 'A040'];
        $current = ['A050', 'A060', 'A064', 'A068', 'A072', 'A092', 'A080', 'A084'];
        $liability = static fn (string $box, array $line = []): array => $code($box, $line + ['side' => 'credit']);

        // 2033-C and D: a movement over the year (start, increases, decreases, end = start + increases - decreases).
        $movement = static fn (string $box, array $codes, string $side = 'debit'): array => [
            'columns' => 'start,increase,decrease,end', 'codes' => array_combine(['start', 'increase', 'decrease', 'end'], $codes), 'side' => $side,
            'formulas' => ['end' => [$box.'.start' => 1, $box.'.increase' => 1, $box.'.decrease' => -1]],
        ];
        $movementTotal = static fn (array $boxes, array $codes): array => [
            'columns' => 'start,increase,decrease,end', 'codes' => array_combine(['start', 'increase', 'decrease', 'end'], $codes),
            'formulas' => array_combine(['start', 'increase', 'decrease', 'end'], array_map(static fn (string $c) => $sum($boxes, $c), ['start', 'increase', 'decrease', 'end'])),
        ];
        $codes = static fn (int $first): array => [(string) $first, (string) ($first + 2), (string) ($first + 4), (string) ($first + 6)];

        $products = ['B209', 'B215', 'B217', 'B222', 'B224', 'B226', 'B230'];
        $charges = ['B234', 'B236', 'B238', 'B240', 'B242', 'B244', 'B250', 'B252', 'B254', 'B256', 'B262'];
        $result = ['B312' => 1, 'B314' => -1, 'B316' => 1, 'B318' => 1, 'B322' => 1, 'B324' => 1, 'B330' => 1, 'B251' => 1, 'B342' => -1, 'B350' => -1];

        $c1 = [];
        foreach (array_keys(self::CATEGORIES) as $box) {
            $c1[$box] = $movement($box, $codes((int) substr($box, 1)));
        }
        $c1['C490'] = $movementTotal(array_keys(self::CATEGORIES), $codes(490));
        $c2 = ['C495' => $movement('C495', ['495', '497', '498', '499'], 'credit')];
        foreach (array_slice(array_keys(self::DEPRECIATION), 1) as $box) {
            $c2[$box] = $movement($box, $codes((int) substr($box, 1)), 'credit');
        }
        $c2['C570'] = $movementTotal(array_keys(self::DEPRECIATION), $codes(570));
        $d1 = [];
        foreach (array_keys(self::PROVISIONS) as $box) {
            $d1[$box] = $movement($box, $codes((int) substr($box, 1)), 'credit');
        }
        $d1['D680'] = $movementTotal(array_keys(self::PROVISIONS), $codes(680));

        return [
            2026 => [
                'code' => '2033-SD', 'registration' => '15948*08', 'filing' => 'tax.fr.filing.results',
                'tables' => [
                    'A-assets' => [
                        'A010' => $asset('A010', '010', '012'), 'A014' => $asset('A014', '014', '016'), 'A028' => $asset('A028', '028', '030'), 'A040' => $asset('A040', '040', '042'),
                        'A044' => $assetTotal('A044', $fixed, '044', '048'),
                        'A050' => $asset('A050', '050', '052'), 'A060' => $asset('A060', '060', '062'), 'A064' => $asset('A064', '064', '066'), 'A068' => $asset('A068', '068', '070'),
                        'A072' => $asset('A072', '072', '074'), 'A092' => $asset('A092', '092', '094'), 'A080' => $asset('A080', '080', '082'), 'A084' => $asset('A084', '084', '086'),
                        'A096' => $assetTotal('A096', $current, '096', '098'),
                        'A110' => $assetTotal('A110', ['A044', 'A096'], '110', '112'),
                    ],
                    'A-liabilities' => [
                        'A120' => $liability('A120'), 'A124' => $liability('A124'), 'A126' => $liability('A126'), 'A130' => $liability('A130'),
                        'A132' => $liability('A132'), 'A131' => $code('A131', $typed), 'A134' => $liability('A134'), 'A136' => $liability('A136'),
                        'A137' => $liability('A137'), 'A140' => $liability('A140'),
                        'A142' => $code('A142', ['formula' => $sum(['A120', 'A124', 'A126', 'A130', 'A132', 'A134', 'A136', 'A137', 'A140'])]),
                        'A154' => $liability('A154'),
                        'A156' => $liability('A156'), 'A164' => $liability('A164'), 'A166' => $liability('A166'), 'A172' => $liability('A172'),
                        'A169' => $code('A169', ['side' => 'credit']), 'A173' => $liability('A173'), 'A175' => $liability('A175'), 'A174' => $liability('A174'),
                        'A176' => $code('A176', ['formula' => $sum(['A156', 'A164', 'A166', 'A172', 'A173', 'A175', 'A174'])]),
                        'A180' => $code('A180', ['formula' => $sum(['A142', 'A154', 'A176'])]),
                    ],
                    'A-notes' => [
                        'A193' => $code('A193', $typed), 'A195' => $code('A195', $typed), 'A197' => $code('A197', $typed), 'A199' => $code('A199', $typed),
                        'A182' => $code('A182'), 'A184' => $code('A184'),
                    ],
                    'B-accounting' => [
                        'B209' => $code('B209', ['side' => 'credit']), 'B210' => $code('B210', $typed), 'B215' => $code('B215', ['side' => 'credit']), 'B214' => $code('B214', $typed),
                        'B217' => $code('B217', ['side' => 'credit']), 'B218' => $code('B218', $typed),
                        'B222' => $code('B222', ['side' => 'credit']), 'B224' => $code('B224', ['side' => 'credit']), 'B226' => $code('B226', ['side' => 'credit']), 'B230' => $code('B230', ['side' => 'credit']),
                        'B232' => $code('B232', ['formula' => $sum($products)]),
                        'B234' => $code('B234'), 'B236' => $code('B236'), 'B238' => $code('B238'), 'B240' => $code('B240'), 'B242' => $code('B242'),
                        'B244' => $code('B244'), 'B243' => $code('B243'), 'B250' => $code('B250'), 'B252' => $code('B252'), 'B380' => $code('B380', $typed),
                        'B254' => $code('B254'), 'B255' => $code('B255', $typed), 'B256' => $code('B256'), 'B262' => $code('B262'), 'B259' => $code('B259', $typed), 'B260' => $code('B260', $typed),
                        'B264' => $code('B264', ['formula' => $sum($charges)]),
                        'B270' => $code('B270', ['formula' => ['B232' => 1, 'B264' => -1]]),
                        'B280' => $code('B280', ['side' => 'credit']), 'B290' => $code('B290', ['side' => 'credit']), 'B294' => $code('B294'),
                        'B300' => $code('B300'), 'B347' => $code('B347', $typed), 'B348' => $code('B348', $typed), 'B306' => $code('B306'),
                        'B310' => $code('B310', ['formula' => ['B232' => 1, 'B280' => 1, 'B290' => 1, 'B264' => -1, 'B294' => -1, 'B300' => -1, 'B306' => -1]]),
                    ],
                    'B-fiscal' => [
                        'B312' => $code('B312', ['formula' => ['B310' => 1], 'floor' => 0]),
                        'B314' => $code('B314', ['formula' => ['B310' => -1], 'floor' => 0]),
                        'B316' => $code('B316', $typed), 'B318' => $code('B318', $typed), 'B322' => $code('B322', ['formula' => ['D780' => 1]]),
                        'B324' => $code('B324'), 'B330' => $code('B330', $typed), 'B247' => $code('B247', $typed), 'B248' => $code('B248', $typed),
                        'B251' => $code('B251', $typed), 'B249' => $code('B249', $typed),
                        'B342' => $code('B342', $typed), 'B350' => $code('B350', $typed), 'B346' => $code('B346', $typed),
                        'B352' => $code('B352', ['formula' => $result, 'floor' => 0]),
                        'B354' => $code('B354', ['formula' => array_map(static fn (int $sign) => -$sign, $result), 'floor' => 0]),
                        'B356' => $code('B356', $typed),
                        'B360' => $code('B360', ['kind' => F::CARRIED]),
                        'B370' => $code('B370', ['formula' => ['B352' => 1, 'B360' => -1], 'floor' => 0]),
                        'B372' => $code('B372', ['formula' => ['B354' => 1, 'B356' => -1], 'floor' => 0]),
                    ],
                    'C-assets' => $c1,
                    'C-depreciation' => $c2,
                    'C-disposals' => [
                        'C578' => $code('C578', $typed), 'C580' => $code('C580', $typed), 'C582' => $code('C582', $typed), 'C584' => $code('C584', $typed),
                        'C586' => $code('C586', $typed), 'C581' => $code('C581', $typed), 'C587' => $code('C587', $typed), 'C589' => $code('C589', $typed),
                    ],
                    'D-provisions' => $d1 + ['D780' => $code('D780', $typed)],
                    'D-deficits' => [
                        'D982' => $code('D982', ['kind' => F::CARRIED]),
                        'D983' => $code('D983', ['formula' => ['B360' => 1]]),
                        'D984' => $code('D984', ['formula' => ['D982' => 1, 'D983' => -1], 'floor' => 0]),
                        'D860' => $code('D860', ['formula' => ['B372' => 1]]),
                        'D870' => $code('D870', ['formula' => ['D984' => 1, 'D860' => 1]]),
                    ],
                    'D-other' => [
                        'D374' => $code('D374'), 'D378' => $code('D378'), 'D398' => $code('D398', $typed), 'D397' => $code('D397', $typed),
                    ],
                    'E-staff' => [
                        'E376' => $code('E376', $count), 'E657' => $code('E657', $count), 'E651' => $code('E651', $count), 'E861' => $code('E861', $count),
                    ],
                    'E-value' => [
                        'E108' => $code('E108', ['formula' => ['B209' => 1, 'B215' => 1, 'B217' => 1]]),
                        'E118' => $code('E118', $typed), 'E119' => $code('E119', $typed),
                        'E106' => $code('E106', ['formula' => $sum(['E108', 'E118', 'E119'])]),
                        'E115' => $code('E115'), 'E143' => $code('E143', $typed), 'E113' => $code('E113', ['formula' => ['B226' => 1]]),
                        'E111' => $code('E111'), 'E153' => $code('E153', $typed),
                        'E144' => $code('E144', ['formula' => $sum(['E115', 'E143', 'E113', 'E111', 'E153'])]),
                        'E121' => $code('E121'), 'E145' => $code('E145'), 'E125' => $code('E125'), 'E310' => $code('E310'),
                        'E133' => $code('E133', $typed), 'E148' => $code('E148'), 'E128' => $code('E128', $typed), 'E135' => $code('E135', $typed), 'E150' => $code('E150', $typed),
                        'E152' => $code('E152', ['formula' => $sum(['E121', 'E145', 'E125', 'E310', 'E133', 'E148', 'E128', 'E135', 'E150'])]),
                        'E137' => $code('E137', ['formula' => ['E106' => 1, 'E144' => 1, 'E152' => -1]]),
                        'E117' => $code('E117', ['formula' => ['E137' => 1], 'floor' => 0]),
                        'E022' => $code('E022', ['formula' => ['E106' => 1]]),
                        'E023' => $code('E023', $count),
                    ],
                    'F-capital' => [
                        'F901' => $code('F901', $count), 'F902' => $code('F902', $count), 'F903' => $code('F903', $count), 'F904' => $code('F904', $count),
                        'F905' => $code('F905', ['formula' => ['F901' => 1, 'F903' => 1], 'unit' => 'count']),
                        'F906' => $code('F906', ['formula' => ['F902' => 1, 'F904' => 1], 'unit' => 'count']),
                    ],
                    'G-subsidiaries' => [
                        'G905' => $code('G905', $count),
                    ],
                ],
                // Ours, to be reviewed by an accountant: the PCG accounts of 2033-A (balances at the closing) and 2033-B (the year).
                'accounts' => [
                    // A - actif
                    '207' => 'A010.gross', '2807' => 'A010.depreciation', '2907' => 'A010.depreciation',
                    '201' => 'A014.gross', '203' => 'A014.gross', '205' => 'A014.gross', '206' => 'A014.gross', '208' => 'A014.gross',
                    '2801' => 'A014.depreciation', '2803' => 'A014.depreciation', '2805' => 'A014.depreciation', '2806' => 'A014.depreciation', '2808' => 'A014.depreciation', '290' => 'A014.depreciation',
                    '21' => 'A028.gross', '22' => 'A028.gross', '23' => 'A028.gross', '281' => 'A028.depreciation', '282' => 'A028.depreciation',
                    '291' => 'A028.depreciation', '292' => 'A028.depreciation', '293' => 'A028.depreciation',
                    '26' => 'A040.gross', '27' => 'A040.gross', '296' => 'A040.depreciation', '297' => 'A040.depreciation',
                    '31' => 'A050.gross', '32' => 'A050.gross', '33' => 'A050.gross', '34' => 'A050.gross', '35' => 'A050.gross', '39' => 'A050.depreciation',
                    '37' => 'A060.gross', '397' => 'A060.depreciation',
                    '409' => 'A064.gross',
                    '411' => 'A068.gross', '413' => 'A068.gross', '416' => 'A068.gross', '417' => 'A068.gross', '418' => 'A068.gross', '491' => 'A068.depreciation',
                    '4456' => 'A072.gross', '4458' => 'A072.gross', '425' => 'A072.gross', '4096' => 'A072.gross', '495' => 'A072.depreciation', '496' => 'A072.depreciation',
                    '486' => 'A092.gross',
                    '50' => 'A080.gross', '59' => 'A080.depreciation',
                    '51' => 'A084.gross', '53' => 'A084.gross', '54' => 'A084.gross',
                    // A - passif
                    '101' => 'A120', '108' => 'A120', '105' => 'A124', '1061' => 'A126', '1062' => 'A130', '1064' => 'A130', '1063' => 'A132', '1068' => 'A132',
                    '11' => 'A134', '12' => 'A136', '13' => 'A137', '14' => 'A140', '15' => 'A154',
                    '16' => 'A156', '419' => 'A164', '40' => 'A166',
                    '42' => 'A172', '43' => 'A172', '44' => 'A172',
                    '455' => 'A173', '456' => 'A175', '457' => 'A175', '458' => 'A175', '46' => 'A175', '47' => 'A175', '487' => 'A174',
                    '58' => 'closing', '89' => 'closing',
                    // B - the year's income and charges
                    '707' => 'B209', '7097' => 'B209', '701' => 'B215', '702' => 'B215', '703' => 'B215',
                    '704' => 'B217', '705' => 'B217', '706' => 'B217', '708' => 'B217', '709' => 'B217',
                    '713' => 'B222', '72' => 'B224', '73' => 'B224', '74' => 'B226', '75' => 'B230', '781' => 'B230', '791' => 'B230',
                    '607' => 'B234', '6087' => 'B234', '6097' => 'B234', '6037' => 'B236',
                    '601' => 'B238', '602' => 'B238', '6081' => 'B238', '6082' => 'B238', '6091' => 'B238', '6092' => 'B238', '6031' => 'B240', '6032' => 'B240',
                    '604' => 'B242', '605' => 'B242', '606' => 'B242', '6084' => 'B242', '6094' => 'B242', '61' => 'B242', '62' => 'B242',
                    '63' => 'B244', '641' => 'B250', '644' => 'B250', '645' => 'B252', '646' => 'B252', '647' => 'B252', '648' => 'B252',
                    '6811' => 'B254', '6812' => 'B254', '6815' => 'B256', '6816' => 'B256', '6817' => 'B256', '65' => 'B262',
                    '76' => 'B280', '786' => 'B280', '796' => 'B280', '77' => 'B290', '787' => 'B290', '797' => 'B290',
                    '66' => 'B294', '686' => 'B294', '67' => 'B300', '687' => 'B300', '69' => 'B306',
                ],
            ],
        ];
    }
}
