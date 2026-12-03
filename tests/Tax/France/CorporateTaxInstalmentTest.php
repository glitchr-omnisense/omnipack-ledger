<?php

namespace Tests\Base\Ledger\Tax\France;

use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Tax\France\CorporateTaxInstalment;
use Base\Ledger\Tax\France\Form2571;

/**
 * The 2571 of the fiscal year 2026/27 (closing 31 August): the four instalments' days, the bases from the closed
 * 2065 returns (the year before the last one for the first instalment), the 42 500 € threshold, a year of other than
 * twelve months, the second instalment regularising the first, the 3 000 € dispense, the bases typed the first year.
 */
final class CorporateTaxInstalmentTest extends FrenchBooks
{
    private function form(): CorporateTaxInstalment
    {
        return new CorporateTaxInstalment($this->repositories(), $this->lineRepository());
    }

    private function instalment(string $part): TaxReturn
    {
        return new TaxReturn($this->book, 'fr.2571', new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2027-08-31'), $part);
    }

    public function testTheDaysOfAYearClosingOn31August(): void
    {
        self::assertSame(['2026-12-15', '2027-03-15', '2027-06-15', '2027-09-15'], array_map(static fn ($d) => $d->format('Y-m-d'), Form2571::dates(new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2027-08-31'))));
        self::assertSame(['2027-03-15', '2027-06-15', '2027-09-15', '2027-12-15'], array_map(static fn ($d) => $d->format('Y-m-d'), Form2571::dates(new \DateTimeImmutable('2027-01-01'), new \DateTimeImmutable('2027-12-31'))));
        self::assertSame('2027-03-15', $this->form()->dueOn($this->instalment('2'))->format('Y-m-d'));
        self::assertSame(2027, $this->form()->edition($this->instalment('2'))->wanted);
        self::assertTrue($this->form()->appliesTo($this->book), 'a chart holding 444');
        self::assertSame('2', \Base\Ledger\Tax\TaxForms::partOf($this->form(), 'fr.is.instalment.2'));
    }

    public function testTheBasesAndTheThreshold(): void
    {
        // 2024/25: 30 000 €; 2025/26: 100 000 €.
        $this->closed('fr.2065', '2024-09-01', '2025-08-31', ['B370' => 3000000]);
        $this->closed('fr.2065', '2025-09-01', '2026-08-31', ['B370' => 10000000]);

        $first = $this->form()->compute($this->instalment('1'));
        self::assertSame(0, $first->computedAmount('A01', 'base'), 'the first instalment on 2024/25: all within 42 500 €');
        self::assertSame(3000000, $first->computedAmount('A02', 'base'));
        self::assertSame(112500, self::at($first, 'A18'), '30 000 € × 3,75 %');

        $third = $this->form()->compute($this->instalment('3'));
        self::assertSame(5750000, $third->computedAmount('A01', 'base'), '100 000 € - 42 500 €');
        self::assertSame(4250000, $third->computedAmount('A02', 'base'));
        self::assertSame(359375 + 159375, self::at($third, 'A04'), '57 500 × 6,25 % + 42 500 × 3,75 %');
        self::assertSame(self::at($third, 'A18'), self::at($third, '12'), 'the front: the total to pay');
        self::assertSame([], $third->warnings);
    }

    public function testTheSecondRegularisesTheFirst(): void
    {
        $this->closed('fr.2065', '2024-09-01', '2025-08-31', ['B370' => 3000000]);
        $this->closed('fr.2065', '2025-09-01', '2026-08-31', ['B370' => 10000000]);
        $this->closed('fr.2571', '2026-09-01', '2027-08-31', ['A04' => 112500], '1');

        $second = $this->form()->compute($this->instalment('2'));
        self::assertSame(518750 - 112500, $second->computedAmount('A05'));
        self::assertSame(518750 + 518750 - 112500, self::at($second, 'A18'), 'its own plus what the first missed');
    }

    public function testAShortYearAndTheDispense(): void
    {
        $this->closed('fr.2065', '2025-01-01', '2025-08-31', ['B370' => 1200000]); // 8 months
        $this->closed('fr.2065', '2025-09-01', '2026-08-31', ['B370' => 1000000]);
        $figures = $this->form()->compute($this->instalment('1'));
        self::assertSame(1800000, $figures->computedAmount('A02', 'base'), '12 000 € over 8 months: 18 000 € a year');
        self::assertSame('tax.fr.2571.warning.dispense', $figures->warnings[0]['key'], '2 700 € of tax: no instalment');
        self::assertContains('tax.fr.2571.note.months', array_column($figures->notes, 'key'));
    }

    public function testTheFirstYearIsTyped(): void
    {
        $figures = $this->form()->compute($this->instalment('2'));
        self::assertSame(0, self::at($figures, 'A18'));
        self::assertContains('tax.fr.2571.note.typed', array_column($figures->notes, 'key'));
        $return = $this->instalment('2')->setOverrides($this->form()->overrides($this->instalment('2'), ['A01' => ['base' => '10 000'], 'A04' => ['amount' => '5']]));
        self::assertSame(['A01' => ['base' => 1000000]], $return->getOverrides(), 'a formula is not typed');
        self::assertSame(62500, self::at($this->form()->compute($return), 'A18'));
    }
}
