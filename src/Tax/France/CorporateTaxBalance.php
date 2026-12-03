<?php

namespace Base\Ledger\Tax\France;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Tax\AbstractTaxForm;
use Base\Ledger\Tax\FormEdition;
use Base\Ledger\Tax\TaxReturnFigures;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The corporate tax balance of a fiscal year (2572-SD, « Relevé de solde 2572 »; obligation fr.is.balance): the bases
 * at 25 % and 15 % are the year's 2065 (CorporateTaxReturn: the one closed for the year, else computed from the
 * books as it stands), the instalments paid those of the year's closed 2571 returns (CorporateTaxInstalment) - the
 * debits of 444 over the year and the months after it when none was closed -, the credits typed.
 *
 * Applies to a book of a company at corporate tax: its chart holds 444 (the pcg chart).
 */
#[AsTaggedItem(priority: 50)]
class CorporateTaxBalance extends AbstractTaxForm
{
    public const KEY = 'fr.2572';

    public function key(): string
    {
        return self::KEY;
    }

    public function obligations(): array
    {
        return ['fr.is.balance'];
    }

    public function appliesTo(Book $book): bool
    {
        return $this->hasAccount($book, '444');
    }

    public function documentName(): TranslatableInterface
    {
        return self::message('tax.fr.2572.document');
    }

    /** The edition of the year the balance is paid in (the 15th of the fourth month after the closing). */
    public function edition(TaxReturn $return): FormEdition
    {
        return Form2572::of((int) $return->getEndsOn()->modify('+4 months')->format('Y'));
    }

    protected function figures(TaxReturn $return, FormEdition $form): TaxReturnFigures
    {
        $book = $return->getBook();
        [$from, $to] = [$return->getStartsOn(), $return->getEndsOn()];
        $computed = [];
        $sources = [];
        $notes = [];

        // The bases: the year's 2065, closed or as the books stand.
        $results = $this->previous($book, CorporateTaxReturn::KEY, $to, null, true);
        if (null !== $results && $results->getStartsOn()->format('Y-m-d') === $from->format('Y-m-d')) {
            $normal = self::filed($results, '2065-normal') ?? 0;
            $reduced = self::filed($results, '2065-reduced') ?? 0;
            $source = self::carriedFrom($results, 0);
        } else {
            $values = (new CorporateTaxReturn($this->repositories, $this->lines))->compute(new TaxReturn($book, CorporateTaxReturn::KEY, $from, $to))->values();
            [$normal, $reduced] = [$values['2065-normal'], $values['2065-reduced']];
            $source = ['label' => 'tax.fr.2572.source.books', 'account' => null, 'amount' => 0];
            $notes[] = self::note('tax.fr.2572.note.open');
        }
        foreach (['I-A01.base' => $normal, 'I-A02.base' => $reduced] as $cell => $amount) {
            $computed[$cell] = $amount;
            $sources[$cell][] = ['amount' => $amount] + $source;
        }

        // The instalments paid: the year's closed 2571s, else 444's debits up to the balance's day.
        $paid = 0;
        foreach ($this->repositories->of(TaxReturn::class)->findBy(['book' => $book, 'form' => CorporateTaxInstalment::KEY]) as $instalment) {
            if ($instalment instanceof TaxReturn && $instalment->isClosed() && $instalment->getStartsOn()->format('Y-m-d') === $from->format('Y-m-d')) {
                $amount = self::filed($instalment, 'A18') ?? 0;
                $paid += $amount;
                $sources['II-D01'][] = self::carriedFrom($instalment, $amount);
            }
        }
        if (!isset($sources['II-D01'])) {
            foreach ($this->totals($book, $from, $to->modify('+3 months')) as $row) {
                if (str_starts_with($row['number'], '444') && 0 !== $row['debit']) {
                    $paid += $row['debit'];
                    $sources['II-D01'][] = ['label' => $row['number'].' '.$row['label'], 'account' => $row['number'], 'amount' => $row['debit']];
                }
            }
            $notes[] = self::note('tax.fr.2572.note.instalments');
        }
        $computed['II-D01'] = $paid;
        $notes[] = self::note('tax.fr.2572.note.credits');

        return new TaxReturnFigures($form, $return, array_filter($computed), $sources, [], $notes);
    }
}
