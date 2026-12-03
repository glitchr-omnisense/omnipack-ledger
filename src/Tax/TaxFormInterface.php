<?php

namespace Base\Ledger\Tax;

use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\TaxReturn;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * An official form a book's return is made on - one country's, in a namespace of its own (Tax\<Country>) or in the
 * package that knows what it needs (a property company's rental income return in omnipack/estate). The back office's
 * pages (Controller\Admin\Book\TaxReturn, AdjustTaxReturn, CloseTaxReturn) and the deadlines' buttons
 * (TaxDeadlineDocuments) know nothing of the form itself: its key, the register's obligations it answers, the books
 * it applies to, the name of its document, its figures, what it freezes at the close and the templates drawing it
 * come from here. Autoconfigured: a service implementing it is found by TaxForms.
 */
#[AutoconfigureTag(self::TAG)]
interface TaxFormInterface
{
    public const TAG = 'ledger.tax_form';

    /** The form's key, what TaxReturn::$form holds: "<country>.<form>", the country an ISO code in lower case. */
    public function key(): string;

    /**
     * The obligations of a register of deadlines this form is filed for, by their code in the register: the deadline
     * "<register>|<code>|<period>" gets the form's buttons (TaxDeadlineDocuments). A code may name the part of the
     * period its return is (code => part: "fr.is.instalment.2" => "2"), which the return's page then gets.
     *
     * @return array<int|string, string> the codes, or code => part
     */
    public function obligations(): array;

    /** Whether the book's owner files this form (its country, its kind of company). */
    public function appliesTo(Book $book): bool;

    /**
     * The registration number (in France the SIREN) of the book's owner when the book does not carry it itself
     * (Book::$siren), as the deadlines name their company; null when the form does not know it.
     */
    public function sirenOf(Book $book): ?string;

    /** The name its document goes by (its official name, translated): the button of the book and of the deadline, the flashes. */
    public function documentName(): TranslatableInterface;

    /**
     * The return's figures, as the form's templates read them: the books of its period with the amounts typed
     * over the boxes (TaxReturn::getOverrides()), and what was frozen at its close (TaxReturn::getSnapshot()).
     */
    public function compute(TaxReturn $return): object;

    /**
     * The amounts typed over the boxes as the worksheet posts them, kept to the form's own boxes and columns, in
     * cents (what AdjustTaxReturn saves).
     *
     * @param array<mixed> $posted
     *
     * @return array<string, array<string, int>> box => column => cents
     */
    public function overrides(TaxReturn $return, array $posted): array;

    /**
     * What the return freezes when it is closed (CloseTaxReturn), read back from TaxReturn::getSnapshot() by
     * compute() as long as it stays closed.
     *
     * @return array<string, mixed>
     */
    public function snapshot(TaxReturn $return): array;

    /**
     * The templates drawing the figures: the worksheet in the back office's frame, and the printable page (a PDF
     * with dompdf). They get `figures`, `tax_return`, `book`, `year`, `document` and the pages' links (see
     * Controller\Admin\Book\TaxReturn).
     *
     * @return array{worksheet: string, pdf: string}
     */
    public function templates(): array;

    /**
     * Parts of the worksheet a deadline links to on their own, a button each after the document's: the anchor
     * of the part, its label and its Font Awesome icon.
     *
     * @return list<array{fragment: string, label: TranslatableInterface, icon: string}>
     */
    public function sections(): array;
}
