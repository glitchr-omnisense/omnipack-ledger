<?php

namespace Tests\Base\Ledger\Tax\France;

use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Enum\PartyKind;
use Base\Ledger\Enum\VatRegime;
use Base\Ledger\Tax\France\VatPeriodicReturn;

/**
 * The first quarterly CA3 after the last CA12E (October-December 2027): goods sold, a service of September paid in
 * November (its VAT due then), one of December not paid yet, a purchase, an intra-EU acquisition, the credit of the
 * last CA12E carried to line 22; the next quarter carrying this one's credit.
 */
final class VatPeriodicReturnTest extends FrenchBooks
{
    private function quarter(string $from, string $to): \Base\Ledger\Tax\TaxReturnFigures
    {
        return (new VatPeriodicReturn($this->repositories(), $this->lineRepository()))->compute(new TaxReturn($this->book, 'fr.3310-ca3', new \DateTimeImmutable($from), new \DateTimeImmutable($to)));
    }

    public function testTheFirstQuarter(): void
    {
        $this->book->setVatRegime(VatRegime::NORMAL_QUARTERLY);
        $customer = $this->party('Client Exemple', PartyKind::CUSTOMER, 'C1');
        $supplier = $this->party('Fournisseur UE', PartyKind::SUPPLIER, 'F2');
        $c = $customer->getAccountNumber();
        $this->post('2027-10-10', 'Vente', [['707', 0, 120000, $this->taxes['V20']], [$c, 120000, 0, null, $customer]], 'VT');
        $invoice = $this->post('2027-09-20', 'Prestation', [['706', 0, 60000, $this->taxes['VS20']], [$c, 60000, 0, null, $customer]], 'VT');
        $payment = $this->post('2027-11-05', 'Règlement', [['512', 60000, 0], [$c, 0, 60000, null, $customer]], 'BQ');
        $this->lettering()->letter(array_values(array_filter([...$invoice->getLines(), ...$payment->getLines()], fn ($l) => $l->getAccount()->getNumber() === $c)));
        $this->post('2027-12-20', 'Prestation', [['706', 0, 24000, $this->taxes['VS20']], [$c, 24000, 0, null, $customer]], 'VT');
        $this->post('2027-11-10', 'Achat UE', [['607', 50000, 0, $this->taxes['AIC20']], [$supplier->getAccountNumber(), 0, 50000, null, $supplier]], 'AC');
        $this->closed('fr.3517-s', '2026-09-01', '2027-08-31', ['51' => 3000]);

        $q4 = $this->quarter('2027-10-01', '2027-12-31');
        self::assertSame(100000 + 50000, $q4->computedAmount('A1'), 'the goods and the service paid in the quarter');
        self::assertSame(50000, $q4->computedAmount('B2'));
        self::assertSame(150000 + 50000, $q4->computedAmount('08', 'base'));
        self::assertSame(40000, $q4->computedAmount('08', 'tax'));
        self::assertSame(10000, self::at($q4, '17'));
        self::assertSame(10000, self::at($q4, '20'), 'the reverse charge deducted');
        self::assertSame(3000, self::at($q4, '22'), 'the last CA12E\'s credit');
        self::assertSame(40000 - 13000, self::at($q4, 'TD'));
        self::assertSame(27000, self::at($q4, '32'));
        self::assertSame([4000], array_column($q4->data['lists']['tax.fr.3517s.list.pending'], 'amount'));
        self::assertSame(['07/2027-09/2027', '10/2027-12/2027', '01/2028-03/2028'], array_keys($q4->periods));
        self::assertSame(2026, $q4->form->edition);
        self::assertSame(2028, $q4->form->wanted);
    }

    public function testTheCreditCarriedFromQuarterToQuarter(): void
    {
        $this->book->setVatRegime(VatRegime::NORMAL_QUARTERLY);
        $this->closed('fr.3310-ca3', '2027-10-01', '2027-12-31', ['27' => 7000]);
        self::assertSame(7000, self::at($this->quarter('2028-01-01', '2028-03-31'), '22'));
        self::assertSame(7000, self::at($this->quarter('2028-01-01', '2028-03-31'), '27'), 'nothing else: the credit carried on');
        self::assertTrue((new VatPeriodicReturn($this->repositories(), $this->lineRepository()))->appliesTo($this->book));
    }
}
