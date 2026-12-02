<?php

namespace Base\Ledger\Tax;

use Base\Ledger\Entity\Book;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** The forms the site knows (TaxFormInterface): those a book files, one by its key, those filed for an obligation. */
class TaxForms
{
    /** @param iterable<TaxFormInterface> $forms */
    public function __construct(#[AutowireIterator(TaxFormInterface::TAG)] private readonly iterable $forms = [])
    {
    }

    /** @return list<TaxFormInterface> the forms the book's owner files, none for a country without any */
    public function forBook(Book $book): array
    {
        $forms = [];
        foreach ($this->forms as $form) {
            if ($form->appliesTo($book)) {
                $forms[] = $form;
            }
        }

        return $forms;
    }

    public function byKey(string $key): ?TaxFormInterface
    {
        foreach ($this->forms as $form) {
            if ($form->key() === $key) {
                return $form;
            }
        }

        return null;
    }

    /** @return list<TaxFormInterface> the forms filed for a register's obligation (its code in the register) */
    public function forObligation(string $code): array
    {
        $forms = [];
        foreach ($this->forms as $form) {
            if (\in_array($code, $form->obligations(), true)) {
                $forms[] = $form;
            }
        }

        return $forms;
    }
}
