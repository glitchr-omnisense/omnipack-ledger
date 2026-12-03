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
 * A corporate tax instalment of a fiscal year (2571-SD, « Relevé d'acompte 2571 »), the return's period being the
 * fiscal year and its part the instalment (1 to 4, as the register's fr.is.instalment.N):
 *
 * - the bases A01/A02 are the taxable result (2033-B line 370, cell B370) of the reference year - the last year closed, the
 *   one before it for the first instalment [2571-sd_5289 p.2] - brought to twelve months, from the 2065 return
 *   closed for it (CorporateTaxReturn); without one, typed (the first year);
 * - A02 takes the first 42 500 € at 3,75 % (the reduced rate assumed: a note says when it is not), A01 the rest at
 *   6,25 %; A05, on the second instalment, the first one's regularisation: what the last year's result gives less
 *   what the first instalment filed;
 * - the credits A07-A16 are typed; a reference tax of 3 000 € or less: no instalment (a warning).
 *
 * Applies to a book of a company at corporate tax: its chart holds 444 (the pcg chart).
 */
#[AsTaggedItem(priority: 70)]
class CorporateTaxInstalment extends AbstractTaxForm
{
    public const KEY = 'fr.2571';

    /** The return whose taxable result (2033-B line 370, cell B370) the instalments are based on: CorporateTaxReturn's. */
    public const RESULTS = 'fr.2065';

    public function key(): string
    {
        return self::KEY;
    }

    public function obligations(): array
    {
        return ['fr.is.instalment.1' => '1', 'fr.is.instalment.2' => '2', 'fr.is.instalment.3' => '3', 'fr.is.instalment.4' => '4'];
    }

    public function appliesTo(Book $book): bool
    {
        return $this->hasAccount($book, '444');
    }

    public function documentName(): TranslatableInterface
    {
        return self::message('tax.fr.2571.document');
    }

    /** The edition of the year the instalment is due in. */
    public function edition(TaxReturn $return): FormEdition
    {
        return Form2571::of((int) $this->dueOn($return)->format('Y'));
    }

    /** The day the return's instalment is due (its part, the first one by default). */
    public function dueOn(TaxReturn $return): \DateTimeImmutable
    {
        $dates = Form2571::dates($return->getStartsOn(), $return->getEndsOn());

        return $dates[max(0, min(\count($dates), (int) ($return->getPart() ?? 1)) - 1)];
    }

    protected function periods(TaxReturn $return): array
    {
        $periods = [];
        $dates = Form2571::dates($return->getStartsOn(), $return->getEndsOn());
        foreach ($dates as $i => $date) {
            $periods[sprintf('%d/%d · %s', $i + 1, \count($dates), $date->format('d/m/Y'))] = ['from' => $return->getStartsOn()->format('Y-m-d'), 'to' => $return->getEndsOn()->format('Y-m-d'), 'part' => (string) ($i + 1)];
        }

        return $periods;
    }

    protected function figures(TaxReturn $return, FormEdition $form): TaxReturnFigures
    {
        $book = $return->getBook();
        $part = (int) ($return->getPart() ?? 1);
        $start = $return->getStartsOn();
        $computed = [];
        $sources = [];
        $notes = [self::note('tax.fr.2571.note.due', ['date' => $this->dueOn($return)->format('d/m/Y')]), self::note('tax.fr.2571.note.reduced')];
        $warnings = [];

        // The reference year: the last closed, the one before it for the first instalment.
        $last = $this->previous($book, self::RESULTS, $start);
        $reference = 1 === $part ? (null === $last ? null : $this->previous($book, self::RESULTS, $last->getStartsOn())) : $last;
        $result = self::filed($reference, 'B370');
        if (null === $reference || null === $result) {
            $notes[] = self::note('tax.fr.2571.note.typed');
        } else {
            $months = self::months($reference);
            $bases = Form2571::bases($result, $months);
            $computed['A01.base'] = $bases['normal'];
            $computed['A02.base'] = $bases['reduced'];
            foreach (['A01.base' => $bases['normal'], 'A02.base' => $bases['reduced']] as $cell => $amount) {
                $sources[$cell][] = self::carriedFrom($reference, $amount);
            }
            if (12 !== $months) {
                $notes[] = self::note('tax.fr.2571.note.months', ['months' => $months]);
            }
            if ($bases['tax'] <= Form2571::DISPENSE) {
                $warnings[] = self::note('tax.fr.2571.warning.dispense', ['tax' => number_format($bases['tax'] / 100, 0, ',', ' ')]);
            }
        }

        // The second instalment regularises the first: the last year's base less what the first one filed.
        if (2 === $part && null !== $last && null !== ($lastResult = self::filed($last, 'B370'))) {
            $first = null;
            foreach ($this->repositories->of(TaxReturn::class)->findBy(['book' => $book, 'form' => self::KEY]) as $saved) {
                if ($saved instanceof TaxReturn && $saved->isClosed() && '1' === $saved->getPart() && $saved->getStartsOn()->format('Y-m-d') === $start->format('Y-m-d')) {
                    $first = $saved;
                }
            }
            $filed = self::filed($first, 'A04');
            if (null !== $filed) {
                $bases = Form2571::bases($lastResult, self::months($last));
                $due = (int) round($bases['normal'] * Form2571::NORMAL_RATE) + (int) round($bases['reduced'] * Form2571::REDUCED_RATE);
                $computed['A05'] = $due - $filed;
                $sources['A05'][] = self::carriedFrom($first, $due - $filed);
            } else {
                $notes[] = self::note('tax.fr.2571.note.regularisation');
            }
        }

        return new TaxReturnFigures($form, $return, $computed, $sources, [], $notes, $warnings, [], $this->periods($return));
    }

    /** A return's period in months (a fiscal year of 12, a first one of 16...). */
    public static function months(TaxReturn $return): int
    {
        $start = $return->getStartsOn();
        $end = $return->getEndsOn()->modify('+1 day');

        return max(1, ((int) $end->format('Y') - (int) $start->format('Y')) * 12 + (int) $end->format('n') - (int) $start->format('n'));
    }
}
