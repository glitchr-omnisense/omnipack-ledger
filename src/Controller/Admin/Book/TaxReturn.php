<?php

namespace Base\Ledger\Controller\Admin\Book;

use Base\Admin\Attribute\CrudAction;
use Base\Admin\Controller\AbstractCrudAction;
use Base\Database\Repository\Repositories;
use Base\Ledger\Controller\Admin\Crud\BookCrudController;
use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\FiscalYear;
use Base\Ledger\Entity\TaxReturn as TaxReturnRecord;
use Base\Ledger\Security\Voter\LedgerVoter;
use Base\Ledger\Tax\TaxFormInterface;
use Base\Ledger\Tax\TaxForms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;

/**
 * A book's return on one of the forms its owner files (Tax\TaxForms::forBook(); ?form=<key>, the first one by
 * default) for a period - ?year= (a calendar year) or ?from=&to=, and ?part=; by default the book's last fiscal year
 * ended (FiscalYear), the last calendar year for a book without fiscal years -, as a
 * worksheet to copy into the administration's form: the figures the form computes (Tax\TaxFormInterface), drawn
 * by its own template, with the amounts typed over a box (AdjustTaxReturn) and the close (CloseTaxReturn).
 * ?format=pdf: its printable page as a PDF (dompdf; the page itself without it). A book that files no form, or not
 * this one: 404. The ledger's managers' alone (LEDGER_MANAGE).
 *
 * The templates get: `figures` (what compute() returned), `tax_return` (the saved return or a new one), `book`,
 * `year` (the year the period closes in), `document` (the form's name), `ledger_route` (the general ledger's route,
 * null when the site has none), `review` (the bank review's address or null) and, on the worksheet, `years`
 * (the book's fiscal years, or the calendar years: label => address), `forms` (the book's other forms: name => address), `pdf`, `adjust`/`adjust_token`,
 * `close`/`close_token`.
 */
#[CrudAction('/{entityId}/tax-return', methods: ['GET'], crud: BookCrudController::class)]
final class TaxReturn extends AbstractCrudAction
{
    public function __construct(private readonly TaxForms $forms)
    {
    }

    public function __invoke(string $entityId, Request $request): Response
    {
        [$book, $form, $return] = self::resolve($this->findEntity($entityId), $request->query->all(), $this->forms, $this->repositories());
        $this->denyAccessUnlessGranted(LedgerVoter::MANAGE, $book);
        $figures = $form->compute($return);
        $period = self::periodParameters($return);
        $parameters = [
            'figures' => $figures,
            'tax_return' => $return,
            'book' => $book,
            'year' => $return->getYear(),
            'document' => $form->documentName(),
            'ledger_route' => null !== $this->link('ledger_admin_general_ledger', ['book' => $book->getId()]) ? 'ledger_admin_general_ledger' : null,
            'review' => $this->link('ledger_front_review'),
        ];

        if ('pdf' === $request->query->get('format')) {
            $html = $this->renderView($form->templates()['pdf'], $parameters);
            $pdf = self::pdf($html);

            return null === $pdf
                ? new Response($html)
                : new Response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => sprintf('inline; filename="%s-%s-%d.pdf"', str_replace('.', '-', $form->key()), preg_replace('/[^0-9A-Za-z-]+/', '-', $return->getPeriodLabel()), $book->getId())]);
        }

        $current = (int) (new \DateTimeImmutable('today'))->format('Y');
        $years = range($current, max($current - 5, 1990));
        // A book keeping fiscal years: they are the periods offered (label => address), else the calendar years.
        $fiscal = [];
        foreach (self::fiscalYears($book, $this->repositories(), new \DateTimeImmutable('today')) as $fiscalYear) {
            $fiscal[(string) $fiscalYear] = $this->crudUrl('taxReturn', $book, ['form' => $form->key(), 'from' => $fiscalYear->getStart()->format('Y-m-d'), 'to' => $fiscalYear->getEnd()->format('Y-m-d')]);
        }
        $forms = [];
        foreach ($this->forms->forBook($book) as $other) {
            if ($other !== $form) {
                $forms[$other->key()] = ['name' => $other->documentName(), 'url' => $this->crudUrl('taxReturn', $book, ['form' => $other->key()] + $period)];
            }
        }

        return $this->renderCrud($form->templates()['worksheet'], $parameters + [
            'years' => $fiscal ?: array_combine($years, array_map(fn (int $y) => $this->crudUrl('taxReturn', $book, ['form' => $form->key(), 'year' => $y]), $years)),
            'forms' => $forms,
            'pdf' => $this->crudUrl('taxReturn', $book, ['form' => $form->key()] + $period + ['format' => 'pdf']),
            'adjust' => $this->crudUrl('adjustTaxReturn', $book),
            'adjust_token' => CrudAction::tokenId('adjustTaxReturn'),
            'close' => $this->crudUrl('closeTaxReturn', $book),
            'close_token' => CrudAction::tokenId('closeTaxReturn'),
            'period' => ['form' => $form->key()] + $period,
        ]);
    }

    /**
     * The book of the route, the form asked (`form`, the first one the book files by default) and its return of the
     * period asked (`year`, or `from` and `to`; `part`): the one saved, or a new one, unsaved. A 404 for a book
     * filing no form or not this one, or a period that is none.
     *
     * @param array<string, mixed> $parameters the query or the posted fields
     *
     * @return array{0: Book, 1: TaxFormInterface, 2: TaxReturnRecord}
     */
    public static function resolve(object $book, array $parameters, TaxForms $forms, Repositories $repositories): array
    {
        $filed = $book instanceof Book ? $forms->forBook($book) : [];
        $key = \is_string($parameters['form'] ?? null) ? $parameters['form'] : null;
        $form = null;
        foreach ($filed as $candidate) {
            if (null === $key || $candidate->key() === $key) {
                $form = $candidate;
                break;
            }
        }
        if (!$book instanceof Book || null === $form) {
            throw new NotFoundHttpException('No such tax return for this book.');
        }

        $today = new \DateTimeImmutable('today');
        $date = static fn (mixed $value): ?\DateTimeImmutable => \is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? (\DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: null) : null;
        $part = \is_string($parameters['part'] ?? null) && preg_match('/^[0-9A-Za-z]{1,16}$/', $parameters['part']) ? $parameters['part'] : null;
        if (isset($parameters['from']) || isset($parameters['to'])) {
            [$from, $to] = [$date($parameters['from'] ?? null), $date($parameters['to'] ?? null)];
            if (null === $from || null === $to || $to < $from || $from > $today || (int) $from->format('Y') < 1990) {
                throw new NotFoundHttpException('No such period.');
            }
            $return = new TaxReturnRecord($book, $form->key(), $from, $to, $part);
        } elseif (!isset($parameters['year']) && null !== ($fiscal = self::lastFiscalYear($book, $repositories, $today))) {
            // A book keeping fiscal years: its returns follow them, the last one ended by default.
            $return = new TaxReturnRecord($book, $form->key(), $fiscal->getStart(), $fiscal->getEnd(), $part);
        } else {
            $year = filter_var($parameters['year'] ?? null, \FILTER_VALIDATE_INT) ?: (int) $today->format('Y') - 1;
            if ($year < 1990 || $year > (int) $today->format('Y')) {
                throw new NotFoundHttpException('No such year.');
            }
            $return = TaxReturnRecord::ofYear($book, $form->key(), $year, $part);
        }
        foreach ($repositories->of(TaxReturnRecord::class)->findBy(['book' => $book, 'form' => $form->key()]) as $saved) {
            if ($saved instanceof TaxReturnRecord && $saved->getStartsOn()->format('Y-m-d') === $return->getStartsOn()->format('Y-m-d') && $saved->getPart() === $return->getPart()) {
                return [$book, $form, $saved];
            }
        }

        return [$book, $form, $return];
    }

    /**
     * The period's parameters as the pages take them back: `year` for a calendar year, `from` and `to` otherwise,
     * and `part`.
     *
     * @return array<string, int|string>
     */
    public static function periodParameters(TaxReturnRecord $return): array
    {
        $period = $return->isCalendarYear() ? ['year' => $return->getYear()] : ['from' => $return->getStartsOn()->format('Y-m-d'), 'to' => $return->getEndsOn()->format('Y-m-d')];

        return $period + (null === $return->getPart() ? [] : ['part' => $return->getPart()]);
    }

    /**
     * The book's fiscal years (FiscalYear), latest first, those started by $today; none for a book on calendar years.
     *
     * @return list<FiscalYear>
     */
    public static function fiscalYears(Book $book, Repositories $repositories, \DateTimeImmutable $today): array
    {
        $years = array_values(array_filter($repositories->of(FiscalYear::class)->findBy(['book' => $book]), static fn ($y) => $y instanceof FiscalYear && $y->getStart() <= $today));
        usort($years, static fn (FiscalYear $a, FiscalYear $b) => $b->getStart() <=> $a->getStart());

        return $years;
    }

    /** The book's last fiscal year ended before $today, null for a book without fiscal years (or none ended). */
    private static function lastFiscalYear(Book $book, Repositories $repositories, \DateTimeImmutable $today): ?FiscalYear
    {
        foreach (self::fiscalYears($book, $repositories, $today) as $year) {
            if ($year->getEnd() < $today) {
                return $year;
            }
        }

        return null;
    }

    /** The printable page as PDF bytes, null without dompdf (a suggest). */
    private static function pdf(string $html): ?string
    {
        if (!class_exists(\Dompdf\Dompdf::class)) {
            return null;
        }
        $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'Helvetica']);
        // Helvetica (PDF's own font) has no narrow no-break space - the thousands separator of French amounts - nor
        // a minus sign: their nearest it has, rather than a "?".
        $dompdf->loadHtml(str_replace(["\u{202F}", "\u{2212}"], ["\u{00A0}", '-'], $html));
        $dompdf->setPaper('A4');
        $dompdf->render();

        return $dompdf->output();
    }

    /** A page of the site (the general ledger, the bank review), null when it does not route it. */
    private function link(string $route, array $parameters = []): ?string
    {
        try {
            return $this->generateUrl($route, $parameters);
        } catch (RoutingException) {
            return null;
        }
    }
}
