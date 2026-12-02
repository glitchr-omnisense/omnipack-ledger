<?php

namespace Base\Ledger\Controller\Admin\Crud;

use Base\Admin\Config\Action;
use Base\Admin\Config\Actions;
use Base\Admin\Config\Crud;
use Base\Admin\Controller\AbstractCrudController;
use Base\Field\DateField;
use Base\Field\DateTimeField;
use Base\Field\IdField;
use Base\Field\TextField;
use Base\Ledger\Controller\Admin\LedgerAdminTrait;
use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\Entry;
use Base\Ledger\Enum\VatRegime;
use Base\Ledger\Security\Voter\LedgerVoter;
use Base\Ledger\Tax\TaxForms;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * The books - one per legal entity - with their reports: trial balance, open items, the FEC, and seeding the chart.
 * A book whose owner files a tax return (Tax\TaxForms::forBook()) has its button, « Déclarations fiscales »: the
 * pages Book\TaxReturn, AdjustTaxReturn and CloseTaxReturn, the ledger's managers'.
 */
class BookCrudController extends AbstractCrudController
{
    private ?TaxForms $taxForms = null;

    #[Required]
    public function setTaxForms(TaxForms $taxForms): void
    {
        $this->taxForms = $taxForms;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)->setEntityLabelInSingular('Livre')->setEntityLabelInPlural('Livres comptables');
    }

    use LedgerAdminTrait { configureActions as private ledgerActions; }

    public static function getEntityFqcn(): string
    {
        return Book::class;
    }

    public static function getPreferredIcon(): ?string
    {
        return 'fa-solid fa-book';
    }

    public function configureActions(Actions $actions): Actions
    {
        $balance = Action::new('ledgerTrialBalance', 'Balance', 'fa-solid fa-scale-balanced')
            ->linkToRoute('ledger_admin_trial_balance', fn (Book $book) => ['book' => $book->getId()]);
        $openItems = Action::new('ledgerOpenItems', 'Impayés', 'fa-solid fa-hourglass-half')
            ->linkToRoute('ledger_admin_open_items', fn (Book $book) => ['book' => $book->getId()]);
        $vat = Action::new('ledgerVatReturn', 'TVA', 'fa-solid fa-percent')
            ->linkToRoute('ledger_admin_vat_return', fn (Book $book) => ['book' => $book->getId()]);
        $seed = Action::new('ledgerSeed', 'Plan comptable', 'fa-solid fa-list-ol')
            ->linkToRoute('ledger_admin_book_seed', fn (Book $book) => ['book' => $book->getId(), '_token' => $this->actionToken('ledger_book_seed', $book->getId())])
            ->askConfirmation('Ajouter au livre les comptes, journaux et codes de TVA du plan comptable configuré (ledger.chart) qui lui manquent ?');

        $forms = $this->taxForms;
        $tax = Action::new('taxReturn', '@ledger.tax.action', 'fa-solid fa-file-invoice')
            ->linkToCrudAction('taxReturn')
            ->displayIf(fn (Book $book) => [] !== ($forms?->forBook($book) ?? []));

        return $this->ledgerActions($actions)
            // The tax returns' pages: the ledger's managers' (LEDGER_MANAGE, ROLE_ADMIN by default).
            ->setPermissions(['taxReturn' => LedgerVoter::MANAGE, 'adjustTaxReturn' => LedgerVoter::MANAGE, 'closeTaxReturn' => LedgerVoter::MANAGE])
            ->add(Action::DETAIL, $tax)
            ->add(Action::INDEX, $balance)->add(Action::DETAIL, $balance)
            ->add(Action::INDEX, $openItems)->add(Action::DETAIL, $openItems)
            ->add(Action::DETAIL, $vat)
            ->add(Action::DETAIL, $seed);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield TextField::new('name', 'Nom')->setColumns(6);
        yield TextField::new('siren', 'SIREN')->setRequired(false)->setColumns(3);
        yield TextField::new('currency', 'Devise')->setColumns(3);
        yield DateField::new('lockedUntil', 'Verrouillé jusqu\'au')->setRequired(false)->setColumns(4)
            ->setHelp('Rien ne peut plus être passé, modifié ni extourné à cette date ou avant.');
        yield TextField::new('vatRegime', 'Régime de TVA')->setColumns(4)
            ->setFormType(EnumType::class)->setFormTypeOptions(['class' => VatRegime::class, 'choice_label' => fn (VatRegime $regime) => $regime->label()])
            ->formatValue(fn ($value) => $value instanceof VatRegime ? $value->label() : $value)
            ->setHelp('Une SCI qui loue des logements n\'est pas assujettie, sauf option (locaux professionnels).');
        yield DateTimeField::new('createdAt', 'Créé le')->hideOnForm();
    }

    public function createEntity(string $entityFqcn): object
    {
        return new Book('');
    }

    /** A book with entries is part of the accounts: it stays. */
    public function isDeletable(object $entity): bool
    {
        return null === $this->repositories->of(Entry::class)->findOneBy(['book' => $entity]);
    }
}
