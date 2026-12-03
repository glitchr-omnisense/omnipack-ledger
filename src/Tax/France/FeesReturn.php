<?php

namespace Base\Ledger\Tax\France;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\EntryLine;
use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Tax\AbstractTaxForm;
use Base\Ledger\Tax\FormEdition;
use Base\Ledger\Tax\TaxReturnFigures;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The DAS2 of a calendar year (« DAS2 », obligation fr.das2): the fees, commissions and brokerage of the year (the
 * accounts of FormDAS2::NATURES, 6221, 6222, 6224, 6226) by beneficiary - the party of their entry -, those above
 * 2 400 € listed with their nature. The amounts are those charged in the year; the form asks those paid (a gap only
 * for an invoice paid in another year: to check). The beneficiaries' identities (SIRET, address) are filled in on
 * the form.
 *
 * Applies to a book carrying a SIREN whose chart has fees accounts (622).
 */
#[AsTaggedItem(priority: 30)]
class FeesReturn extends AbstractTaxForm
{
    public const KEY = 'fr.das2';

    public function key(): string
    {
        return self::KEY;
    }

    public function obligations(): array
    {
        return ['fr.das2'];
    }

    public function appliesTo(Book $book): bool
    {
        return null !== $book->getSiren() && $this->hasAccount($book, '622');
    }

    public function documentName(): TranslatableInterface
    {
        return self::message('tax.fr.das2.document');
    }

    public function edition(TaxReturn $return): FormEdition
    {
        return FormDAS2::of($return->getYear() + 1);
    }

    protected function figures(TaxReturn $return, FormEdition $form): TaxReturnFigures
    {
        $book = $return->getBook();
        $beneficiaries = [];
        foreach (array_keys(FormDAS2::NATURES) as $prefix) {
            foreach (null === $this->lines ? [] : $this->lines->forLedger($book, $return->getStartsOn(), $return->getEndsOn(), $prefix) as $line) {
                $party = self::partyOf($line);
                $beneficiaries[$party]['natures'][FormDAS2::NATURES[$prefix]] = ($beneficiaries[$party]['natures'][FormDAS2::NATURES[$prefix]] ?? 0) + $line->getDebit() - $line->getCredit();
            }
        }
        $list = [];
        $below = 0;
        foreach ($beneficiaries as $party => $row) {
            $amount = array_sum($row['natures']);
            if ($amount <= FormDAS2::THRESHOLD) {
                ++$below;
                continue;
            }
            $natures = [];
            foreach ($row['natures'] as $nature => $sum) {
                $natures[] = $nature.' '.number_format($sum / 100, 2, ',', ' ');
            }
            $list[] = ['label' => $party, 'detail' => implode(' · ', $natures), 'amount' => $amount];
        }
        usort($list, static fn (array $a, array $b) => $b['amount'] <=> $a['amount']);
        $notes = [self::note('tax.fr.das2.note.paid'), self::note('tax.fr.das2.note.below', ['count' => $below])];

        return new TaxReturnFigures($form, $return, array_filter(['beneficiaries' => \count($list), 'total' => array_sum(array_column($list, 'amount'))]), [], [], $notes, [], ['lists' => ['tax.fr.das2.list' => $list]]);
    }

    /** The party a line's sums went to: its own, else the one its entry names, else the entry's label. */
    public static function partyOf(EntryLine $line): string
    {
        if (null !== $line->getParty()) {
            return $line->getParty()->getName();
        }
        foreach ($line->getEntry()->getLines() as $other) {
            if (null !== $other->getParty()) {
                return $other->getParty()->getName();
            }
        }

        return $line->getLabel() ?: $line->getEntry()->getLabel();
    }
}
