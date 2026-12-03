<?php

namespace Base\Ledger\Tax\France;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Enum\VatRegime;
use Base\Ledger\Report\VatReturn;
use Base\Ledger\Tax\AbstractTaxForm;
use Base\Ledger\Tax\FormEdition;
use Base\Ledger\Tax\TaxReturnFigures;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The annual VAT return of the simplified regime for a fiscal year (3517-S-SD, « CERFA 3517-S (CA12E) »; obligation
 * fr.vat.ca12), from the books:
 *
 * - the taxed operations by rate (5A, 06, 6C, 07, 09: base and tax), the exempt ones (03), the deductible VAT on
 *   goods and services (20) and on fixed assets (23) - Report\VatReturn's figures of the year's taxed lines;
 * - the VAT on services due on receipt: the lines of the VAT codes on 44574 (pcg's VS20, VS10) count in the year their
 *   invoice was settled (the customer's line lettered with its payment: the latest date of the lettered lines), not
 *   the year it was issued - an invoice of August paid in September falls in the next return; those not settled at
 *   the closing are listed;
 * - line 24, the credit of the previous return's line 51; line 30, the instalments paid (the debits of 44581 over
 *   the year); typed without them;
 * - what the books cannot know (cars' taxes, regularisations, the credit's use) typed.
 *
 * Applies to a book of the simplified regime, and to one moved to the normal regime by the reform of 1 January
 * 2027 until its last annual return (a year closing by 30 November 2027, filed within three months).
 */
#[AsTaggedItem(priority: 100)]
class VatAnnualReturn extends AbstractTaxForm
{
    public const KEY = 'fr.3517-s';

    /** The account of the VAT on services awaiting payment, due on receipt. */
    public const ON_RECEIPT = '44574';

    /** The account of the instalments paid. */
    public const INSTALMENTS = '44581';

    /** The last day a book outside the simplified regime still files its last CA12E. */
    public const LAST_DAY = '2028-03-01';

    public function key(): string
    {
        return self::KEY;
    }

    public function obligations(): array
    {
        return ['fr.vat.ca12'];
    }

    public function appliesTo(Book $book): bool
    {
        return VatRegime::SIMPLIFIED === $book->getVatRegime() || ($book->getVatRegime()->isLiable() && new \DateTimeImmutable('today') < new \DateTimeImmutable(self::LAST_DAY));
    }

    public function documentName(): TranslatableInterface
    {
        return self::message('tax.fr.3517s.document');
    }

    /** The edition of the year the return is filed in (within three months of the closing). */
    public function edition(TaxReturn $return): FormEdition
    {
        return Form3517S::of((int) $return->getEndsOn()->modify('+4 months')->format('Y'));
    }

    protected function figures(TaxReturn $return, FormEdition $form): TaxReturnFigures
    {
        $book = $return->getBook();
        [$from, $to] = [$return->getStartsOn(), $return->getEndsOn()];
        $computed = [];
        $sources = [];
        $notes = [self::note('tax.fr.3517s.note.receipts'), self::note('tax.fr.3517s.note.left'), self::note('tax.fr.3517s.note.intra')];
        $warnings = [];

        $pending = [];
        $rows = $this->vatRows($book, $from, $to, self::ON_RECEIPT, $pending);
        $vat = VatReturn::fromTotals($rows, $book->getVatRegime());
        foreach ($vat['rates'] as $rate) {
            $line = Form3517S::RATES[$rate['rate']] ?? '13';
            $computed[$line.'.base'] = ($computed[$line.'.base'] ?? 0) + $rate['base'];
            $computed[$line.'.tax'] = ($computed[$line.'.tax'] ?? 0) + $rate['vat'];
            if ('13' === $line) {
                $warnings[] = self::note('tax.fr.3517s.warning.rate', ['rate' => $rate['rate'] / 100]);
            }
        }
        $computed['03'] = $vat['operations']['exempt'];
        $computed['20'] = $vat['deductible']['goods_services'];
        $computed['23'] = $vat['deductible']['fixed_assets'];
        foreach ($vat['taxes'] as $tax) {
            $cell = match ($tax['kind']->value) {
                'collected', 'reverse_charge' => (Form3517S::RATES[$tax['rate']] ?? '13').'.tax',
                'deductible' => '20',
                'deductible_assets' => '23',
                default => '03',
            };
            $sources[$cell][] = ['label' => $tax['code'].' '.$tax['label'], 'account' => null, 'amount' => 'exempt' === $tax['kind']->value ? $tax['base'] : $tax['vat']];
        }

        // Carried: the credit of the previous return, the instalments paid in the year.
        $previous = $this->previous($book, self::KEY, $from);
        $credit = self::filed($previous, '51');
        if (null !== $credit) {
            $computed['24'] = $credit;
            $sources['24'][] = self::carriedFrom($previous, $credit);
        }
        $paid = 0;
        foreach ($this->totals($book, $from, $to) as $row) {
            if (str_starts_with($row['number'], self::INSTALMENTS)) {
                $paid += $row['debit'];
                $sources['30'][] = ['label' => $row['number'].' '.$row['label'], 'account' => $row['number'], 'amount' => $row['debit']];
            }
        }
        $computed['30'] = $paid;

        $data = [] === $pending ? [] : ['lists' => ['tax.fr.3517s.list.pending' => $pending]];
        if ([] !== $pending) {
            $notes[] = self::note('tax.fr.3517s.note.pending', ['count' => \count($pending)]);
        }

        return new TaxReturnFigures($form, $return, array_filter($computed), $sources, [], $notes, $warnings, $data);
    }
}
