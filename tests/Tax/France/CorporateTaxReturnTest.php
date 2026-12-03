<?php

namespace Tests\Base\Ledger\Tax\France;

use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Tax\France\CorporateTaxReturn;
use Base\Ledger\Tax\France\Form2033;
use Base\Ledger\Tax\France\Form2065;
use Base\Ledger\Tax\TaxReturnFigures;

/**
 * The 2065 and its liasse for the fiscal year 2026/27 of a small trading company: the balance sheet balanced, the
 * income statement and the fiscal result (penalties and corporate tax added back, a deficit carried from the
 * previous return imputed), the fixed assets and their depreciation, the value added, the part taxed at 15 %.
 */
final class CorporateTaxReturnTest extends FrenchBooks
{
    protected function setUp(): void
    {
        parent::setUp();
        // 2025/26: the capital paid in, a first year's result never closed into the reserves (3 000 €).
        $this->post('2025-09-01', 'Capital', [['512', 1000000, 0], ['101', 0, 1000000]]);
        $this->post('2026-03-01', 'Prestation', [['512', 500000, 0], ['706', 0, 500000]]);
        $this->post('2026-04-01', 'Honoraires', [['6226', 200000, 0], ['512', 0, 200000]]);
        // 2026/27.
        $this->post('2026-10-01', 'Ventes', [['512', 3000000, 0], ['707', 0, 3000000]]);
        $this->post('2026-10-02', 'Achats', [['607', 1000000, 0], ['512', 0, 1000000]]);
        $this->post('2027-08-31', 'Stock final', [['37', 100000, 0], ['6037', 0, 100000]]);
        $this->post('2026-11-01', 'Loyer', [['6132', 120000, 0], ['512', 0, 120000]]);
        $this->post('2026-12-01', 'CFE', [['63511', 50000, 0], ['512', 0, 50000]]);
        $this->post('2027-01-31', 'Salaires', [['641', 400000, 0], ['645', 150000, 0], ['512', 0, 550000]]);
        $this->post('2027-02-01', 'Ordinateur', [['2183', 400000, 0], ['404', 0, 400000]]);
        $this->post('2027-08-31', 'Amortissement', [['6811', 80000, 0], ['28183', 0, 80000]]);
        $this->post('2027-05-01', 'Amende', [['6712', 10000, 0], ['512', 0, 10000]]);
        $this->post('2027-08-31', 'IS', [['695', 200000, 0], ['444', 0, 200000]]);
        $this->post('2027-03-01', 'Dividende', [['110', 100000, 0], ['457', 0, 100000]]);
        $this->closed('fr.2065', '2025-09-01', '2026-08-31', ['D870' => 50000]);
    }

    private function figures(): TaxReturnFigures
    {
        return (new CorporateTaxReturn($this->repositories(), $this->lineRepository()))->compute(new TaxReturn($this->book, 'fr.2065', new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2027-08-31')));
    }

    public function testTheIncomeStatementAndTheFiscalResult(): void
    {
        $v = $this->figures()->values();
        self::assertSame(3000000, $v['B209']);
        self::assertSame(3000000, $v['B232']);
        self::assertSame(-100000, $v['B236'], 'the stock grown: a negative variation');
        self::assertSame(120000, $v['B242']);
        self::assertSame(50000, $v['B244']);
        self::assertSame(50000, $v['B243'], 'of which CFE');
        self::assertSame(1700000, $v['B264']);
        self::assertSame(1300000, $v['B270']);
        self::assertSame(1090000, $v['B310']);
        self::assertSame(1090000, $v['B312']);
        self::assertSame(0, $v['B314']);
        self::assertSame(210000, $v['B324'], 'corporate tax and penalties added back');
        self::assertSame(1300000, $v['B352']);
        self::assertSame(50000, $v['B360'], 'the deficit carried, imputed');
        self::assertSame(1250000, $v['B370']);
        self::assertSame(0, $v['D984']);
        self::assertSame(0, $v['D870']);
        self::assertSame(1250000, $v['2065-reduced'], 'within 42 500 €');
        self::assertSame(0, $v['2065-normal']);
        self::assertSame(400000, $v['2065-J-a']);
        self::assertSame(100000, $v['2065-G']);
    }

    public function testTheBalanceSheetBalances(): void
    {
        $figures = $this->figures();
        $v = $figures->values();
        self::assertSame(320000, $v['A028.net']);
        self::assertSame(100000, $v['A060.gross']);
        self::assertSame(2570000, $v['A084.gross']);
        self::assertSame(2990000, $v['A110.net']);
        self::assertSame(1090000, $v['A136'], 'the year\'s result');
        self::assertSame(200000, $v['A134'], 'the earlier result left unallocated, less the dividend');
        self::assertSame(2990000, $v['A180'], 'actif = passif');
        self::assertSame(400000, $v['A182']);
        self::assertSame([], $figures->notCarried);
    }

    public function testTheFixedAssetsAndTheValueAdded(): void
    {
        $v = $this->figures()->values();
        self::assertSame(400000, $v['C470.increase']);
        self::assertSame(400000, $v['C470.end']);
        self::assertSame(400000, $v['C490.end']);
        self::assertSame(80000, $v['C560.increase']);
        self::assertSame(80000, $v['C570.end']);
        self::assertSame(3000000, $v['E106']);
        self::assertSame(100000, $v['E111']);
        self::assertSame(1000000, $v['E121']);
        self::assertSame(120000, $v['E310']);
        self::assertSame(1980000, $v['E137']);
    }

    public function testTheLiasseIsTheFormsAndTheLabelsAreTranslated(): void
    {
        $form = Form2065::of(2027);
        self::assertSame('tax.fr.2033.B310', $form->lines()['B310']['key']);
        self::assertSame('310', $form->cells()['B310']['code']);
        self::assertSame('310', $form->cells()['E310']['code']);
        self::assertSame(\count(Form2033::of(2026)->cells()) + 6, \count($form->cells()));
        $catalogue = \Symfony\Component\Yaml\Yaml::parseFile(\dirname(__DIR__, 3).'/translations/ledger+intl-icu.fr.yaml');
        foreach ($form->tables() as $table => $lines) {
            self::assertArrayHasKey($table, $catalogue['tax']['fr']['2065']['table'], $table);
            foreach ($lines as $box => $line) {
                [, , $prefix, $key] = explode('.', $line['key'], 4);
                self::assertArrayHasKey($key, $catalogue['tax']['fr'][$prefix], $line['key']);
            }
        }
    }
}
