<?php

namespace Tests\Base\Ledger\Tax\France;

use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Tax\France\CorporateTaxBalance;

/**
 * The 2572 of the fiscal year 2026/27: the tax at 15 % and 25 % on the year's 2065, the instalments of the year's
 * closed 2571s deducted, the balance to pay (01, 11) or the excess (06, 12), the 2065 computed from the books when it
 * is not closed, the instalments read on 444 when none was closed.
 */
final class CorporateTaxBalanceTest extends FrenchBooks
{
    private function figures(): \Base\Ledger\Tax\TaxReturnFigures
    {
        return (new CorporateTaxBalance($this->repositories(), $this->lineRepository()))->compute(new TaxReturn($this->book, 'fr.2572', new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2027-08-31')));
    }

    public function testTheBalanceToPay(): void
    {
        $this->closed('fr.2065', '2026-09-01', '2027-08-31', ['2065-normal' => 5750000, '2065-reduced' => 4250000]);
        $this->closed('fr.2571', '2026-09-01', '2027-08-31', ['A18' => 518750], '1');
        $this->closed('fr.2571', '2026-09-01', '2027-08-31', ['A18' => 518750], '2');
        $figures = $this->figures();
        self::assertSame(1437500, self::at($figures, 'I-A01'), '57 500 × 25 %');
        self::assertSame(637500, self::at($figures, 'I-A02'), '42 500 × 15 %');
        self::assertSame(2075000, self::at($figures, 'I-A05'));
        self::assertSame(1037500, self::at($figures, 'II-D01'));
        self::assertSame(1037500, self::at($figures, '01'));
        self::assertSame(0, self::at($figures, '06'));
        self::assertSame(1037500, self::at($figures, '11'));
        self::assertSame(0, self::at($figures, '12'));
    }

    public function testAnExcessAndTheBooksAsTheyStand(): void
    {
        // No 2065 closed: the books' result (10 000 €); instalments of 2 000 € read on 444.
        $this->post('2026-10-01', 'Ventes', [['512', 1000000, 0], ['706', 0, 1000000]]);
        $this->post('2026-12-15', 'Acompte IS', [['444', 200000, 0], ['512', 0, 200000]]);
        $figures = $this->figures();
        self::assertSame(1000000, $figures->computedAmount('I-A02', 'base'));
        self::assertSame(150000, self::at($figures, 'I-A05'));
        self::assertSame(200000, self::at($figures, 'II-D01'));
        self::assertSame(50000, self::at($figures, '06'), 'paid more than due');
        self::assertSame(50000, self::at($figures, '12'));
        self::assertContains('tax.fr.2572.note.open', array_column($figures->notes, 'key'));
    }
}
