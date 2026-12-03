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
 * The 2777 of a month (« Déclaration 2777 », obligation fr.2777): the dividends paid in the month - the debits of 457
 * (associates, dividends to pay) - as the base of the prélèvement (EA) and of the social levies (QI, QH, AAC), each
 * beneficiary listed. All are taken as paid to individuals: those paid to a company are taken out by typing the
 * bases. Applies to a book of a company at corporate tax (its chart holds 444) that has 457.
 */
#[AsTaggedItem(priority: 20)]
class CapitalIncomeLevy extends AbstractTaxForm
{
    public const KEY = 'fr.2777';

    /** The account of the dividends to pay: its debits are the dividends paid. */
    public const DIVIDENDS = '457';

    public function key(): string
    {
        return self::KEY;
    }

    public function obligations(): array
    {
        return ['fr.2777'];
    }

    public function appliesTo(Book $book): bool
    {
        return $this->hasAccount($book, '444') && $this->hasAccount($book, self::DIVIDENDS);
    }

    public function documentName(): TranslatableInterface
    {
        return self::message('tax.fr.2777.document');
    }

    public function edition(TaxReturn $return): FormEdition
    {
        return Form2777::of((int) $return->getEndsOn()->modify('+1 month')->format('Y'));
    }

    protected function figures(TaxReturn $return, FormEdition $form): TaxReturnFigures
    {
        [$list, $total] = self::paid($this, $return);
        $computed = [];
        foreach (array_keys(Form2777::RATES) as $box) {
            $computed[$box.'.base'] = $total;
        }

        return new TaxReturnFigures($form, $return, array_filter($computed), [], [], [self::note('tax.fr.2777.note.individuals'), self::note('tax.fr.2777.note.rates')], [], ['lists' => ['tax.fr.2777.list' => $list]]);
    }

    /**
     * The dividends paid over a return's period, by beneficiary: the debits of 457.
     *
     * @return array{0: list<array{label: string, detail: string, amount: int}>, 1: int}
     */
    public static function paid(AbstractTaxForm $form, TaxReturn $return): array
    {
        $by = [];
        foreach ($form->lines?->forLedger($return->getBook(), $return->getStartsOn(), $return->getEndsOn(), self::DIVIDENDS) ?? [] as $line) {
            if ($line->getDebit() > 0) {
                $party = FeesReturn::partyOf($line);
                $by[$party] = ($by[$party] ?? 0) + $line->getDebit();
            }
        }
        $list = [];
        foreach ($by as $party => $amount) {
            $list[] = ['label' => $party, 'detail' => '', 'amount' => $amount];
        }

        return [$list, array_sum($by)];
    }
}
