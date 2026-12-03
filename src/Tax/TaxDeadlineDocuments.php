<?php

namespace Base\Ledger\Tax;

use Base\Admin\Router\AdminRouteRegistry;
use Base\Admin\Router\AdminUrlGenerator;
use Base\Company\Deadline\DeadlineDocument;
use Base\Company\Deadline\DeadlineDocumentsInterface;
use Base\Company\Entity\Deadline;
use Base\Company\Service\SiteCompany;
use Base\Database\Repository\Repositories;
use Base\Field\FieldValueResolver;
use Base\Ledger\Controller\Admin\Crud\BookCrudController;
use Base\Ledger\Entity\Book;

/**
 * A deadline of omnipack/company whose obligation a form is filed for (TaxFormInterface::obligations()) gets that
 * form's buttons on its page: its document (the name the form gives it), the return's page of the period, then the parts of the
 * worksheet the form links on their own (TaxFormInterface::sections()). The deadline's key says the obligation and
 * the period - "<register>|<code>|<period>", the period "2026-01-01/2026-12-31" or "2026", the part the form gives
 * the code (an instalment: TaxForms::partOf()) -; its SIREN (the site's
 * company's when it has none) says the book: the one carrying it, or whose owner the form knows by it
 * (TaxFormInterface::sirenOf()), among those the form applies to. No country here. Loaded only with omnipack/company.
 */
class TaxDeadlineDocuments implements DeadlineDocumentsInterface
{
    public function __construct(
        private readonly TaxForms $forms,
        private readonly Repositories $repositories,
        private readonly AdminUrlGenerator $urls,
        private readonly ?AdminRouteRegistry $routes = null,
        private readonly ?FieldValueResolver $identifiers = null,
        private readonly ?SiteCompany $company = null,
    ) {
    }

    public function supports(Deadline $deadline): bool
    {
        $key = self::parse($deadline);

        return null !== $key && [] !== $this->forms->forObligation($key['code']);
    }

    public function documents(Deadline $deadline): array
    {
        $key = self::parse($deadline);
        $siren = $deadline->getSiren() ?? $this->company?->siren();
        if (null === $key || null === $siren) {
            return [];
        }
        $documents = [];
        foreach ($this->forms->forObligation($key['code']) as $form) {
            $book = $this->bookOf($form, $siren);
            if (null === $book) {
                continue;
            }
            $url = $this->urls
                ->setController($this->routes?->getControllerForEntity(Book::class) ?? BookCrudController::class)
                ->setAction('taxReturn')
                ->setEntityId($this->identifiers?->entityIdentifier($book) ?? $book->getId())
                ->set('form', $form->key());
            foreach ($key['period'] + (null === ($part = TaxForms::partOf($form, $key['code'])) ? [] : ['part' => $part]) as $name => $value) {
                $url = $url->set($name, $value);
            }
            $url = $url->generateUrl();
            $documents[] = new DeadlineDocument($form->documentName(), $url, 'fa-solid fa-file-invoice');
            foreach ($form->sections() as $section) {
                $documents[] = new DeadlineDocument($section['label'], $url.'#'.$section['fragment'], $section['icon']);
            }
        }

        return $documents;
    }

    /**
     * The obligation's code and the period of a deadline's key, as the return's page takes it: ['year' => 2026]
     * for a calendar year, ['from' => ..., 'to' => ...] otherwise; a key without a period: the calendar year before
     * the one it is due in. Null for a deadline without a key.
     *
     * @return array{code: string, period: array<string, int|string>}|null
     */
    public static function parse(Deadline $deadline): ?array
    {
        $parts = explode('|', (string) $deadline->getObligationKey());
        if (\count($parts) < 2 || '' === trim($parts[1])) {
            return null;
        }
        $period = trim($parts[2] ?? '');
        if (preg_match('#^(\d{4}-\d{2}-\d{2})/(\d{4}-\d{2}-\d{2})$#', $period, $m)) {
            $calendar = substr($m[1], 0, 4) === substr($m[2], 0, 4) && str_ends_with($m[1], '-01-01') && str_ends_with($m[2], '-12-31');
            $period = $calendar ? ['year' => (int) substr($m[2], 0, 4)] : ['from' => $m[1], 'to' => $m[2]];
        } elseif (preg_match('/^(\d{4})$/', $period, $m)) {
            $period = ['year' => (int) $m[1]];
        } else {
            $period = ['year' => (int) $deadline->getDueOn()->format('Y') - 1];
        }

        return ['code' => trim($parts[1]), 'period' => $period];
    }

    /** The book whose owner is $siren and that the form applies to. */
    private function bookOf(TaxFormInterface $form, string $siren): ?Book
    {
        $siren = preg_replace('/\D/', '', $siren);
        foreach ($this->repositories->of(Book::class)->findBy([], ['id' => 'ASC']) as $book) {
            if ($book instanceof Book && $siren === ($book->getSiren() ?? $form->sirenOf($book)) && $form->appliesTo($book)) {
                return $book;
            }
        }

        return null;
    }
}
