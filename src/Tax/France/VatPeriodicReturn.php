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
 * The VAT return of the normal regime for a month or a quarter (3310-CA3-SD, « CERFA 3310-CA3 »; obligations
 * fr.vat.ca3.quarterly and fr.vat.ca3.monthly), from the books: A1 the sales, B2 the intra-EU acquisitions, E2 the
 * exempt operations, the gross VAT by rate (08, 09, 9B, 10, T6), 17 the VAT on the acquisitions, 19 and 20 the
 * deductible VAT - the services' VAT on receipt, as the annual return -, 22 the credit of the previous return's line
 * 27 (the first one after the simplified regime: the last CA12E's line 51, not verified); 25 or TD, 27, 28, 32. The
 * annex 3310-A (29), the excise and the refund request (26) are typed.
 *
 * Applies to a book of the normal regime - and to one of the simplified regime from 1 January 2027, the reform
 * moving it to quarterly CA3s after its last annual return (the register's deadlines say from which quarter).
 */
#[AsTaggedItem(priority: 80)]
class VatPeriodicReturn extends AbstractTaxForm
{
    public const KEY = 'fr.3310-ca3';

    /** The simplified regime ends on 1 January 2027. */
    public const NORMAL_FROM = '2027-01-01';

    public function key(): string
    {
        return self::KEY;
    }

    public function obligations(): array
    {
        return ['fr.vat.ca3.quarterly', 'fr.vat.ca3.monthly'];
    }

    public function appliesTo(Book $book): bool
    {
        return \in_array($book->getVatRegime(), [VatRegime::NORMAL_MONTHLY, VatRegime::NORMAL_QUARTERLY], true)
            || (VatRegime::SIMPLIFIED === $book->getVatRegime() && new \DateTimeImmutable('today') >= new \DateTimeImmutable(self::NORMAL_FROM));
    }

    public function documentName(): TranslatableInterface
    {
        return self::message('tax.fr.3310ca3.document');
    }

    /** The edition of the year it is filed in (the month after the period). */
    public function edition(TaxReturn $return): FormEdition
    {
        return Form3310CA3::of((int) $return->getEndsOn()->modify('+1 month')->format('Y'));
    }

    /** The period before and the one after, of the same length. */
    protected function periods(TaxReturn $return): array
    {
        $start = $return->getStartsOn();
        $months = CorporateTaxInstalment::months($return);
        $periods = [];
        foreach ([-$months, 0, $months] as $shift) {
            $from = $start->modify(sprintf('%+d months', $shift));
            $to = $from->modify(sprintf('+%d months -1 day', $months));
            $periods[$from->format('m/Y').($months > 1 ? '-'.$to->format('m/Y') : '')] = ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')];
        }

        return $periods;
    }

    protected function figures(TaxReturn $return, FormEdition $form): TaxReturnFigures
    {
        $book = $return->getBook();
        [$from, $to] = [$return->getStartsOn(), $return->getEndsOn()];
        $computed = [];
        $sources = [];
        $notes = [self::note('tax.fr.3517s.note.receipts'), self::note('tax.fr.3310ca3.note.left')];
        $warnings = [];

        $pending = [];
        $vat = VatReturn::fromTotals($this->vatRows($book, $from, $to, VatAnnualReturn::ON_RECEIPT, $pending), $book->getVatRegime());
        $computed['A1'] = $vat['operations']['sales'];
        $computed['B2'] = $vat['operations']['acquisitions'];
        $computed['E2'] = $vat['operations']['exempt'];
        foreach ($vat['rates'] as $rate) {
            $line = Form3310CA3::RATES[$rate['rate']] ?? '13';
            $computed[$line.'.base'] = ($computed[$line.'.base'] ?? 0) + $rate['base'];
            $computed[$line.'.tax'] = ($computed[$line.'.tax'] ?? 0) + $rate['vat'];
            if ('13' === $line) {
                $warnings[] = self::note('tax.fr.3517s.warning.rate', ['rate' => $rate['rate'] / 100]);
            }
        }
        $computed['17'] = $vat['reverse_charge']['vat'];
        $computed['19'] = $vat['deductible']['fixed_assets'];
        $computed['20'] = $vat['deductible']['goods_services'];
        foreach ($vat['taxes'] as $tax) {
            $cell = match ($tax['kind']->value) {
                'collected', 'reverse_charge' => (Form3310CA3::RATES[$tax['rate']] ?? '13').'.tax',
                'deductible' => '20',
                'deductible_assets' => '19',
                default => 'E2',
            };
            $sources[$cell][] = ['label' => $tax['code'].' '.$tax['label'], 'account' => null, 'amount' => 'exempt' === $tax['kind']->value ? $tax['base'] : $tax['vat']];
        }

        // Line 22: the previous CA3's credit to carry (27), else the last annual return's (51).
        $previous = $this->previous($book, self::KEY, $from);
        $credit = self::filed($previous, '27');
        if (null === $previous && null !== ($annual = $this->previous($book, VatAnnualReturn::KEY, $from))) {
            [$previous, $credit] = [$annual, self::filed($annual, '51')];
            $notes[] = self::note('tax.fr.3310ca3.note.after_ca12');
        }
        if (null !== $previous && null !== $credit && 0 !== $credit) {
            $computed['22'] = $credit;
            $sources['22'][] = self::carriedFrom($previous, $credit);
        }

        $data = [] === $pending ? [] : ['lists' => ['tax.fr.3517s.list.pending' => $pending]];

        return new TaxReturnFigures($form, $return, array_filter($computed), $sources, [], $notes, $warnings, $data, $this->periods($return));
    }
}
