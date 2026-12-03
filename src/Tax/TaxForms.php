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
            if (self::answers($form, $code)) {
                $forms[] = $form;
            }
        }

        return $forms;
    }

    /** The part of the period a form's return is for an obligation's code (TaxFormInterface::obligations()), null when none. */
    public static function partOf(TaxFormInterface $form, string $code): ?string
    {
        $obligations = $form->obligations();

        return isset($obligations[$code]) && \is_string($obligations[$code]) && !array_is_list($obligations) ? $obligations[$code] : null;
    }

    private static function answers(TaxFormInterface $form, string $code): bool
    {
        $obligations = $form->obligations();

        return array_is_list($obligations) ? \in_array($code, $obligations, true) : \array_key_exists($code, $obligations);
    }
}
