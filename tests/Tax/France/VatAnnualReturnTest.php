<?php

namespace Tests\Base\Ledger\Tax\France;

use Base\Ledger\Entity\Party;
use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Enum\PartyKind;
use Base\Ledger\Tax\France\VatAnnualReturn;

/**
 * The CA12E of the fiscal year 2026/27: goods sold (VAT due on delivery), services (VAT due on receipt: a service
 * invoiced in August 2026 and paid in September falls in this return, one of August 2027 paid in September in the
 * next), purchases, a fixed asset, the December instalment paid, the previous return's credit carried.
 */
final class VatAnnualReturnTest extends FrenchBooks
{
    private Party $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = $this->party('Client Exemple', PartyKind::CUSTOMER, 'C1');
        $supplier = $this->party('Fournisseur Exemple', PartyKind::SUPPLIER, 'F1');
        $c = $this->customer->getAccountNumber();

        $this->service('2026-08-20', 60000, '2026-09-10');       // invoiced in 2025/26, paid in 2026/27
        $this->post('2026-10-05', 'Vente', [['707', 0, 120000, $this->taxes['V20']], [$c, 120000, 0, null, $this->customer]], 'VT');
        $this->service('2027-03-01', 240000, '2027-04-02');
        $this->service('2027-08-25', 360000, '2027-09-05');      // paid in the next year: not due yet
        $this->service('2027-06-01', 12000, null);               // never paid at the closing
        $this->post('2026-11-03', 'Achat', [['607', 60000, 0, $this->taxes['A20']], [$supplier->getAccountNumber(), 0, 60000, null, $supplier]], 'AC');
        $this->post('2027-02-03', 'Ordinateur', [['2183', 120000, 0, $this->taxes['I20']], ['404', 0, 120000]], 'AC');
        $this->post('2026-12-15', 'Acompte TVA décembre', [['44581', 30000, 0], ['512', 0, 30000]], 'BQ');
        $this->closed('fr.3517-s', '2025-09-01', '2026-08-31', ['51' => 5000]);
    }

    /** A service invoiced on $on (VAT on 44574), paid on $paidOn and lettered with its payment. */
    private function service(string $on, int $total, ?string $paidOn): void
    {
        $c = $this->customer->getAccountNumber();
        $invoice = $this->post($on, 'Prestation', [['706', 0, $total, $this->taxes['VS20']], [$c, $total, 0, null, $this->customer]], 'VT');
        if (null === $paidOn) {
            return;
        }
        $payment = $this->post($paidOn, 'Règlement', [['512', $total, 0], [$c, 0, $total, null, $this->customer]], 'BQ');
        $lines = array_values(array_filter([...$invoice->getLines(), ...$payment->getLines()], fn ($l) => $l->getAccount()->getNumber() === $c));
        $this->lettering()->letter($lines, new \DateTimeImmutable('2027-12-01'));
    }

    private function figures(): \Base\Ledger\Tax\TaxReturnFigures
    {
        return (new VatAnnualReturn($this->repositories(), $this->lineRepository()))->compute(new TaxReturn($this->book, 'fr.3517-s', new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2027-08-31')));
    }

    public function testTheYearsBoxes(): void
    {
        $figures = $this->figures();
        self::assertSame(100000 + 50000 + 200000, $figures->computedAmount('5A', 'base'), 'the goods, and the services paid in the year');
        self::assertSame(20000 + 10000 + 40000, $figures->computedAmount('5A', 'tax'));
        self::assertSame(70000, self::at($figures, '16'));
        self::assertSame(10000, self::at($figures, '20'));
        self::assertSame(20000, self::at($figures, '23'));
        self::assertSame(5000, self::at($figures, '24'), 'the credit carried from line 51');
        self::assertSame(35000, self::at($figures, '26'));
        self::assertSame(35000, self::at($figures, '28'));
        self::assertSame(30000, self::at($figures, '30'), 'the instalment paid: 44581');
        self::assertSame(5000, self::at($figures, '33'));
        self::assertSame(5000, self::at($figures, '56'));
        self::assertSame(60000, self::at($figures, '57'), '16 - (11 + 12 + 22): the next instalments\' base');
        self::assertSame(2027, $figures->form->wanted);
    }

    public function testTheServicesNotPaidYetWait(): void
    {
        $pending = $this->figures()->data['lists']['tax.fr.3517s.list.pending'];
        self::assertSame([2000, 60000], array_column($pending, 'amount'), 'June\'s never paid, August\'s paid in September');

        // The next year: August's service, paid in September 2027.
        $next = (new VatAnnualReturn($this->repositories(), $this->lineRepository()))->compute(new TaxReturn($this->book, 'fr.3517-s', new \DateTimeImmutable('2027-09-01'), new \DateTimeImmutable('2028-08-31')));
        self::assertSame(60000, $next->computedAmount('5A', 'tax'));
    }

    public function testItAppliesToTheSimplifiedRegime(): void
    {
        $form = new VatAnnualReturn($this->repositories(), $this->lineRepository());
        self::assertTrue($form->appliesTo($this->book));
        $this->book->setVatRegime(\Base\Ledger\Enum\VatRegime::NONE);
        self::assertFalse($form->appliesTo($this->book));
    }
}
