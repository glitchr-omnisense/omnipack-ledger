<?php

namespace Tests\Base\Ledger\Tax\France;

use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Tax\France\VatInstalment;

/**
 * The VAT instalments of the fiscal year 2026/27: December 2026 (40 %) and July 2027 (55 %) of line 57 of the
 * CA12E 2025/26, its credit imputed deducted, typed when that return was not closed here, the 1 000 € dispense.
 */
final class VatInstalmentTest extends FrenchBooks
{
    private function instalment(string $part): TaxReturn
    {
        return new TaxReturn($this->book, 'fr.3514', new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2027-08-31'), $part);
    }

    private function form(): VatInstalment
    {
        return new VatInstalment($this->repositories(), $this->lineRepository());
    }

    public function testTheSharesOfLine57(): void
    {
        $this->closed('fr.3517-s', '2025-09-01', '2026-08-31', ['57' => 1000000, '52' => 50000]);
        $december = $this->form()->compute($this->instalment('12'));
        self::assertSame('2026-12', $this->form()->month($this->instalment('12'))->format('Y-m'));
        self::assertSame(400000, $december->computedAmount('01'), '40 %');
        self::assertSame(350000, self::at($december, '03'), 'the credit imputed deducted');
        $july = $this->form()->compute($this->instalment('07'));
        self::assertSame('2027-07', $this->form()->month($this->instalment('07'))->format('Y-m'));
        self::assertSame(550000, $july->computedAmount('01'), '55 %');
        self::assertSame(2015, $july->form->edition, 'the latest 3514 published');
        self::assertTrue($july->isExact());
        self::assertSame([], $july->warnings);
        self::assertCount(2, $july->periods);
    }

    public function testTypedTheFirstYearAndTheDispense(): void
    {
        $figures = $this->form()->compute($this->instalment('12'));
        self::assertSame(0, self::at($figures, '03'));
        self::assertContains('tax.fr.3514.note.typed', array_column($figures->notes, 'key'));

        $this->closed('fr.3517-s', '2025-09-01', '2026-08-31', ['57' => 90000]);
        self::assertSame('tax.fr.3514.warning.dispense', $this->form()->compute($this->instalment('07'))->warnings[0]['key']);
        self::assertTrue($this->form()->appliesTo($this->book));
    }
}
