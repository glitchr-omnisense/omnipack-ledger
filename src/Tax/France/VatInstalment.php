<?php

namespace Base\Ledger\Tax\France;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Enum\VatRegime;
use Base\Ledger\Tax\AbstractTaxForm;
use Base\Ledger\Tax\FormEdition;
use Base\Ledger\Tax\TaxReturnFigures;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A VAT instalment of the simplified regime (3514-SD, « Acompte de TVA (3514) »), the return's period being the
 * fiscal year it falls in and its part the month (07 or 12, as the register's fr.vat.ca12.instalment.07|12): line
 * 01 is 55 % (July) or 40 % (December) of line 57 of the last annual return closed (VatAnnualReturn), line 02 the
 * credit that return imputed on the next instalments (its line 52) - both typed when none was closed (the first
 * year); a modulation or a suspension is typed. Line 57 under 1 000 €: no instalment (a warning).
 *
 * Applies to a book of the simplified regime - and to one moved to the normal regime by the reform of 1 January
 * 2027 until the last instalment it may still owe (July 2027).
 */
#[AsTaggedItem(priority: 90)]
class VatInstalment extends AbstractTaxForm
{
    public const KEY = 'fr.3514';

    /** The annual return whose line 57 the instalments are a share of: VatAnnualReturn's. */
    public const ANNUAL = 'fr.3517-s';

    /** The simplified regime ends on 1 January 2027; the last instalment a year closing from July to November 2027 owes is July 2027's. */
    public const LAST_DAY = '2027-08-01';

    public function key(): string
    {
        return self::KEY;
    }

    public function obligations(): array
    {
        return ['fr.vat.ca12.instalment.07' => '07', 'fr.vat.ca12.instalment.12' => '12'];
    }

    public function appliesTo(Book $book): bool
    {
        return VatRegime::SIMPLIFIED === $book->getVatRegime() || ($book->getVatRegime()->isLiable() && new \DateTimeImmutable('today') < new \DateTimeImmutable(self::LAST_DAY));
    }

    public function documentName(): TranslatableInterface
    {
        return self::message('tax.fr.3514.document');
    }

    public function edition(TaxReturn $return): FormEdition
    {
        return Form3514::of(min((int) $this->month($return)->format('Y'), max(Form3514::known())));
    }

    /** The month the instalment is paid in: July or December (the part) within the fiscal year. */
    public function month(TaxReturn $return): \DateTimeImmutable
    {
        $month = '07' === $return->getPart() ? 7 : 12;
        for ($day = $return->getStartsOn()->modify('first day of this month'); $day <= $return->getEndsOn(); $day = $day->modify('+1 month')) {
            if ((int) $day->format('n') === $month) {
                return $day;
            }
        }

        return $return->getEndsOn();
    }

    protected function periods(TaxReturn $return): array
    {
        $periods = [];
        foreach (['12', '07'] as $part) {
            $at = $this->month($return->getPart() === $part ? $return : new TaxReturn($return->getBook(), self::KEY, $return->getStartsOn(), $return->getEndsOn(), $part));
            $periods[$at->format('m/Y')] = ['from' => $return->getStartsOn()->format('Y-m-d'), 'to' => $return->getEndsOn()->format('Y-m-d'), 'part' => $part];
        }

        return $periods;
    }

    protected function figures(TaxReturn $return, FormEdition $form): TaxReturnFigures
    {
        $computed = [];
        $sources = [];
        $notes = [self::note('tax.fr.3514.note.edition')];
        $warnings = [];
        $share = Form3514::SHARES[$return->getPart() ?? '12'] ?? Form3514::SHARES['12'];
        $annual = $this->previous($return->getBook(), self::ANNUAL, $return->getStartsOn());
        $base = self::filed($annual, '57');
        if (null === $annual || null === $base) {
            $notes[] = self::note('tax.fr.3514.note.typed', ['share' => (int) round($share * 100)]);
        } else {
            $computed['01'] = (int) round($base * $share);
            $sources['01'][] = self::carriedFrom($annual, $computed['01']);
            $credit = self::filed($annual, '52') ?? 0;
            if (0 !== $credit) {
                $computed['02'] = $credit;
                $sources['02'][] = self::carriedFrom($annual, $credit);
            }
            $notes[] = self::note('tax.fr.3514.note.base', ['base' => number_format($base / 100, 0, ',', ' '), 'share' => (int) round($share * 100)]);
            if ($base < Form3514::DISPENSE) {
                $warnings[] = self::note('tax.fr.3514.warning.dispense');
            }
        }

        return new TaxReturnFigures($form, $return, $computed, $sources, [], $notes, $warnings, [], $this->periods($return));
    }
}
