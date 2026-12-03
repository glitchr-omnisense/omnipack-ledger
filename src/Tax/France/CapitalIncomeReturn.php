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
 * The IFU of a calendar year (« Déclaration 2561 (IFU) », obligation fr.2561): the dividends paid in the year (the
 * debits of 457) by beneficiary - AY, BN and the prélèvement BP each -, their totals in the boxes. The beneficiaries'
 * identities are filled in on the form. Applies to a book of a company at corporate tax (444) that has 457.
 */
#[AsTaggedItem(priority: 10)]
class CapitalIncomeReturn extends AbstractTaxForm
{
    public const KEY = 'fr.2561';

    public function key(): string
    {
        return self::KEY;
    }

    public function obligations(): array
    {
        return ['fr.2561'];
    }

    public function appliesTo(Book $book): bool
    {
        return $this->hasAccount($book, '444') && $this->hasAccount($book, CapitalIncomeLevy::DIVIDENDS);
    }

    public function documentName(): TranslatableInterface
    {
        return self::message('tax.fr.2561.document');
    }

    public function edition(TaxReturn $return): FormEdition
    {
        return Form2561::of($return->getYear() + 1);
    }

    protected function figures(TaxReturn $return, FormEdition $form): TaxReturnFigures
    {
        [$list, $total] = CapitalIncomeLevy::paid($this, $return);
        foreach ($list as $i => $row) {
            $list[$i]['detail'] = 'BP '.number_format(round($row['amount'] * Form2777::RATES['EA']) / 100, 2, ',', ' ');
        }

        return new TaxReturnFigures($form, $return, array_filter(['AY' => $total, 'BN' => $total]), [], [], [self::note('tax.fr.2561.note.identities'), self::note('tax.fr.2777.note.individuals')], [], ['lists' => ['tax.fr.2561.list' => $list]]);
    }
}
