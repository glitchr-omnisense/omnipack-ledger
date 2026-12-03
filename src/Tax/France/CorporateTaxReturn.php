<?php

namespace Base\Ledger\Tax\France;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Report\VatReturn;
use Base\Ledger\Tax\AbstractTaxForm;
use Base\Ledger\Tax\FormEdition;
use Base\Ledger\Tax\TaxReturnFigures;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The corporate tax return of a fiscal year with its liasse (2065-SD and 2033-A to G, « CERFA 2065 et liasse 2033 »;
 * obligation fr.2065), from the books:
 *
 * - 2033-A from the balances at the closing (the result of the year in 136, what earlier years left unallocated in
 *   134), 2033-B part A from the year's income and charges - both through Form2033's mapping of the PCG accounts
 *   (ours, to be reviewed by an accountant); 243 (CFE, CVAE), 324 (corporate tax and penalties: 69, 6712), 182 (the
 *   fixed assets acquired), 184 (775), 169 (the VAT owed) read apart;
 * - 2033-C I and II and 2033-D I-A from the movements of the year per category (start, increases, decreases);
 * - 2033-D 374 and 378 the year's VAT collected (on receipt for services, as the annual VAT return) and deductible
 *   on goods and services; II the deficits: 982 the previous return's 870, 360 the part imputed on this year's result;
 * - 2033-E's value added from the same accounts (the notice's accounts), the 2065's taxable results (the first
 *   42 500 € at 15 %, prorated to the year's months, assumed eligible), the 2065 bis's G (457 credited) and J (641,
 *   6221/6222);
 * - what the books cannot know - the fiscal adjustments (316, 318, 330...), the deductions, the disposals of 2033-C
 *   III, the non-deductible provisions (780), the staff, the holders of the capital and the subsidiaries - typed.
 *
 * Applies to a book of a company at corporate tax: its chart holds 444 (the pcg chart).
 */
#[AsTaggedItem(priority: 60)]
class CorporateTaxReturn extends AbstractTaxForm
{
    public const KEY = 'fr.2065';

    public function key(): string
    {
        return self::KEY;
    }

    public function obligations(): array
    {
        return ['fr.2065'];
    }

    public function appliesTo(Book $book): bool
    {
        return $this->hasAccount($book, '444');
    }

    public function documentName(): TranslatableInterface
    {
        return self::message('tax.fr.2065.document');
    }

    /** The edition of the year the return is filed in (within three months of the closing). */
    public function edition(TaxReturn $return): FormEdition
    {
        return Form2065::of((int) $return->getEndsOn()->modify('+4 months')->format('Y'));
    }

    protected function figures(TaxReturn $return, FormEdition $form): TaxReturnFigures
    {
        $book = $return->getBook();
        [$from, $to] = [$return->getStartsOn(), $return->getEndsOn()];
        $computed = [];
        $sources = [];
        $notCarried = [];
        $notes = [self::note('tax.fr.2065.note.mapping'), self::note('tax.fr.2065.note.exceptional'), self::note('tax.fr.2065.note.typed'), self::note('tax.fr.2065.note.deadline')];
        $class = static fn (array $rows, array $classes): array => array_values(array_filter($rows, static fn (array $row) => \in_array(substr($row['number'], 0, 1), $classes, true)));

        $year = $this->totals($book, $from, $to);
        $closing = $this->totals($book, null, $to);
        $opening = $this->totals($book, null, $from->modify('-1 day'));

        // 2033-B part A: the year's income and charges; 2033-A: the balances at the closing.
        self::read($form, $class($year, ['6', '7']), ['6', '7'], $computed, $sources, $notCarried);
        self::read($form, $class($closing, ['1', '2', '3', '4', '5']), ['1', '2', '3', '4', '5'], $computed, $sources, $notCarried);
        $result = -self::net($class($year, ['6', '7']));
        $earlier = -self::net($class($opening, ['6', '7']));
        foreach (['A136' => [$result, 'tax.fr.2065.source.result'], 'A134' => [$earlier, 'tax.fr.2065.source.earlier']] as $cell => [$amount, $label]) {
            if (0 !== $amount) {
                $computed[$cell] = ($computed[$cell] ?? 0) + $amount;
                $sources[$cell][] = ['label' => $label, 'account' => null, 'amount' => $amount];
            }
        }

        // Read apart: a cell whose accounts already feed another.
        $apart = [
            'B243' => [$year, ['63511', '63514'], 1, null],
            'B324' => [$year, ['69', '6712'], 1, null],
            'A169' => [$closing, ['4455', '4457'], -1, null],
            'A182' => [$year, ['20', '21', '22', '23', '26', '27'], 1, 'debit'],
            'A184' => [$year, ['775'], -1, null],
            'E115' => [$year, ['751', '752', '753', '754', '756', '757', '758'], -1, null],
            'E121' => [$year, ['601', '602', '604', '605', '606', '607', '608', '609'], 1, null],
            'E125' => [$year, ['611', '614', '615', '616', '617', '618', '619', '62'], 1, null],
            'E310' => [$year, ['612', '613'], 1, null],
            'E148' => [$year, ['651', '652', '653', '654', '656', '657', '658'], 1, null],
            '2065-G' => [$year, ['457'], -1, 'credit'],
            '2065-J-a' => [$year, ['641'], 1, null],
            '2065-J-b' => [$year, ['6221', '6222'], 1, null],
        ];
        foreach ($apart as $cell => [$rows, $prefixes, $sign, $side]) {
            foreach ($rows as $row) {
                if ([] === array_filter($prefixes, static fn (string $p) => str_starts_with($row['number'], $p))) {
                    continue;
                }
                $amount = match ($side) { 'debit' => $row['debit'], 'credit' => $row['credit'], default => $sign * ($row['debit'] - $row['credit']) };
                if (0 !== $amount) {
                    $computed[$cell] = ($computed[$cell] ?? 0) + $amount;
                    $sources[$cell][] = ['label' => $row['number'].' '.$row['label'], 'account' => $row['number'], 'amount' => $amount];
                }
            }
        }
        // The stocks' variation: an increase (a credit balance of 603) adds to the value added, a decrease takes from it.
        $variation = self::net(array_values(array_filter($year, static fn (array $row) => str_starts_with($row['number'], '603'))));
        if (0 !== $variation) {
            $computed[$variation < 0 ? 'E111' : 'E145'] = abs($variation);
        }

        // 2033-C and D: the movements of the year per category.
        foreach ([[Form2033::CATEGORIES, 1], [Form2033::DEPRECIATION, -1], [Form2033::PROVISIONS, -1]] as [$categories, $sign]) {
            foreach ($categories as $box => $prefixes) {
                $under = static fn (array $rows): array => array_values(array_filter($rows, static fn (array $row) => [] !== array_filter($prefixes, static fn (string $p) => str_starts_with($row['number'], $p))));
                $start = $sign * self::net($under($opening));
                $debits = array_sum(array_column($under($year), 'debit'));
                $credits = array_sum(array_column($under($year), 'credit'));
                foreach (['start' => $start, 'increase' => 1 === $sign ? $debits : $credits, 'decrease' => 1 === $sign ? $credits : $debits] as $column => $amount) {
                    if (0 !== $amount) {
                        $computed[$box.'.'.$column] = $amount;
                    }
                }
            }
        }

        // 2033-D III: the VAT of the year, the services' on receipt.
        $vat = VatReturn::fromTotals($this->vatRows($book, $from, $to, VatAnnualReturn::ON_RECEIPT), $book->getVatRegime());
        $computed['D374'] = $vat['gross'];
        $computed['D378'] = $vat['deductible']['goods_services'];

        // 2033-D II: the deficits carried from the previous return.
        $previous = $this->previous($book, self::KEY, $from);
        $carried = self::filed($previous, 'D870');
        if (null !== $carried) {
            $computed['D982'] = $carried;
            $sources['D982'][] = self::carriedFrom($previous, $carried);
        } else {
            $notes[] = self::note('tax.fr.2065.note.deficits');
        }

        // What needs this year's result before any deficit: the deficits imputed, the part taxed at 15 %.
        $draft = (new TaxReturnFigures($form, $return, array_filter($computed)))->values();
        $deficits = $return->getOverride('D982', FormEdition::AMOUNT) ?? $carried ?? 0;
        if ($deficits > 0) {
            $computed['B360'] = min($deficits, $draft['B352']);
            $sources['B360'][] = ['label' => 'D982', 'account' => null, 'amount' => $computed['B360']];
        }
        $months = CorporateTaxInstalment::months($return);
        $taxable = max(0, $draft['B352'] - ($return->getOverride('B360', FormEdition::AMOUNT) ?? $computed['B360'] ?? 0));
        $computed['2065-reduced'] = min($taxable, intdiv(Form2571::REDUCED_CEILING * $months, 12));
        $notes[] = self::note('tax.fr.2065.note.reduced', ['months' => $months]);

        return new TaxReturnFigures($form, $return, array_filter($computed), $sources, $notCarried, $notes, [], ['months' => $months]);
    }

    /** Debit minus credit of rows. */
    private static function net(array $rows): int
    {
        return array_sum(array_column($rows, 'debit')) - array_sum(array_column($rows, 'credit'));
    }
}
