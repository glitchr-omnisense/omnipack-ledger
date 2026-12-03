<?php

namespace Base\Ledger\Tax;

use Base\Database\Repository\Repositories;
use Base\Ledger\Entity\Account;
use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\FiscalYear;
use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Repository\EntryLineRepository;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * A form whose boxes are a FormEdition, drawn by the ledger's own worksheet (templates/tax/): what such forms share
 * - the edition of a return, its figures frozen at the close and read back while it stays closed, the amounts typed
 * kept to the form's input cells, the previous return a carried amount comes from, the accounts of the books read
 * into the cells they feed, the fiscal year a date falls in. A country's form extends it with its figures().
 */
abstract class AbstractTaxForm implements TaxFormInterface
{
    public function __construct(
        protected readonly Repositories $repositories,
        protected readonly ?EntryLineRepository $lines = null,
    ) {
    }

    /** The form's edition a return is made on. */
    abstract public function edition(TaxReturn $return): FormEdition;

    /** The return's figures computed afresh from the books and the previous returns. */
    abstract protected function figures(TaxReturn $return, FormEdition $form): TaxReturnFigures;

    public function compute(TaxReturn $return): TaxReturnFigures
    {
        $form = $this->edition($return);
        $snapshot = $return->isClosed() ? $return->getSnapshot() : null;
        if (\is_array($snapshot) && isset($snapshot['computed'], $snapshot['edition'])) {
            $class = $form::class;

            return TaxReturnFigures::fromSnapshot(new $class((int) $snapshot['edition'], $form->wanted), $return, $snapshot, $this->periods($return));
        }

        return $this->figures($return, $form);
    }

    public function snapshot(TaxReturn $return): array
    {
        return $this->figures($return, $this->edition($return))->toSnapshot();
    }

    /**
     * The amounts typed, kept to the form's input cells: euros typed as « 1 234,56 », « -50 » or « 1234.5 » (cents
     * kept), a count as a whole number; an empty cell left out.
     */
    public function overrides(TaxReturn $return, array $posted): array
    {
        $form = $this->edition($return);
        $overrides = [];
        foreach ($posted as $box => $columns) {
            foreach (\is_array($columns) ? $columns : [] as $column => $value) {
                $cell = FormEdition::cell((string) $box, (string) $column);
                if (!$form->isInput($cell)) {
                    continue;
                }
                $amount = 'count' === $form->cells()[$cell]['unit'] ? (preg_match('/^\s*-?\d+\s*$/', (string) $value) ? (int) $value : null) : self::cents($value);
                if (null !== $amount) {
                    $overrides[(string) $box][(string) $column] = $amount;
                }
            }
        }

        return $overrides;
    }

    /** The book carries its owner's SIREN itself. */
    public function sirenOf(Book $book): ?string
    {
        return null;
    }

    public function templates(): array
    {
        return ['worksheet' => '@Ledger/tax/worksheet.html.twig', 'pdf' => '@Ledger/tax/pdf.html.twig'];
    }

    public function sections(): array
    {
        return [];
    }

    /** The other returns of the form a worksheet links to: label => the page's parameters (none by default). */
    protected function periods(TaxReturn $return): array
    {
        return [];
    }

    /**
     * The book's latest closed return of a form ending before $before (or on it when $inclusive) - and of that part
     * when given -: where an amount carried comes from. Null when none was closed.
     */
    protected function previous(Book $book, string $form, \DateTimeImmutable $before, ?string $part = null, bool $inclusive = false): ?TaxReturn
    {
        $found = null;
        foreach ($this->repositories->of(TaxReturn::class)->findBy(['book' => $book, 'form' => $form]) as $return) {
            if (!$return instanceof TaxReturn || !$return->isClosed() || (null !== $part && $return->getPart() !== $part)) {
                continue;
            }
            $end = $return->getEndsOn()->format('Y-m-d');
            if (($inclusive ? $end > $before->format('Y-m-d') : $end >= $before->format('Y-m-d'))) {
                continue;
            }
            if (null === $found || $end > $found->getEndsOn()->format('Y-m-d')) {
                $found = $return;
            }
        }

        return $found;
    }

    /** The amount a closed return filed in a cell (what its close froze), null when it froze none. */
    protected static function filed(?TaxReturn $return, string $cell): ?int
    {
        $values = $return?->getSnapshot()['values'] ?? null;

        return \is_array($values) && isset($values[$cell]) ? (int) $values[$cell] : null;
    }

    /** The source line of an amount carried from a previous return. */
    protected static function carriedFrom(TaxReturn $return, int $amount): array
    {
        return ['label' => $return->getForm().' '.$return->getPeriodLabel(), 'account' => null, 'amount' => $amount];
    }

    /** The book's fiscal year a day falls in: its own, else the calendar year. */
    protected function fiscalYearOf(Book $book, \DateTimeImmutable $day): FiscalYear
    {
        foreach ($this->repositories->of(FiscalYear::class)->findBy(['book' => $book]) as $year) {
            if ($year instanceof FiscalYear && $year->contains($day)) {
                return $year;
            }
        }

        return FiscalYear::calendar($book, (int) $day->format('Y'));
    }

    /** Whether the book's chart holds an account under $prefix. */
    protected function hasAccount(Book $book, string $prefix): bool
    {
        foreach ($this->repositories->of(Account::class)->findBy(['book' => $book]) as $account) {
            if ($account instanceof Account && str_starts_with($account->getNumber(), $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Debit and credit per account over [$from, $to] (either open): what the cells are read from.
     *
     * @return list<array{number: string, label: string, debit: int, credit: int}>
     */
    protected function totals(Book $book, ?\DateTimeImmutable $from, ?\DateTimeImmutable $to): array
    {
        return null === $this->lines ? [] : array_map(static fn (array $row) => ['number' => (string) $row['number'], 'label' => (string) $row['label'], 'debit' => (int) $row['debit'], 'credit' => (int) $row['credit']], $this->lines->totalsByAccount($book, $from, $to));
    }

    /**
     * Account totals read into the cells the form's mapping gives them (on the cell's side: debit minus credit, or
     * credit minus debit), each source kept; the accounts it carries nowhere - a reason of the mapping, or none for
     * an account of $reported classes it does not know ("unmapped") - listed with their balance.
     *
     * @param list<array{number: string, label: string, debit: int, credit: int}> $rows
     * @param list<string>                                                       $reported the classes whose unknown accounts are listed
     * @param array<string, int>                                                 $computed cell => amount, added to
     * @param array<string, list<array<string, mixed>>>                          $sources
     * @param list<array<string, mixed>>                                         $notCarried
     */
    public static function read(FormEdition $form, array $rows, array $reported, array &$computed, array &$sources, array &$notCarried): void
    {
        $cells = $form->cells();
        foreach ($rows as $row) {
            $treatment = $form->treatmentOf($row['number']);
            $balance = $row['debit'] - $row['credit'];
            if (null !== $treatment['cell']) {
                $amount = 'credit' === $cells[$treatment['cell']]['side'] ? -$balance : $balance;
                if (0 === $amount) {
                    continue;
                }
                $computed[$treatment['cell']] = ($computed[$treatment['cell']] ?? 0) + $amount;
                $sources[$treatment['cell']][] = ['label' => $row['number'].' '.$row['label'], 'account' => $row['number'], 'amount' => $amount];
                continue;
            }
            $reason = $treatment['reason'] ?? (\in_array(substr($row['number'], 0, 1), $reported, true) ? 'unmapped' : null);
            if (null !== $reason && 0 !== $balance) {
                $notCarried[] = ['account' => $row['number'], 'label' => $row['label'], 'reason' => $reason, 'amount' => $balance];
            }
        }
    }

    /**
     * The VAT figures' rows over [$from, $to] (EntryLineRepository::taxTotals()), the VAT due on receipt moved to the
     * day it is received: the taxed lines on $onReceipt (an account under which the VAT of services awaits payment)
     * count, whatever their date, in the period their invoice was settled - the latest date of the lines lettered
     * with the entry's line of its party (the customer's invoice and the payment lettered together) -; an invoice not
     * lettered yet, or settled after $to, is not due yet (listed in $pending: label, detail, VAT). Without
     * $onReceipt, the rows as the entries' dates give them.
     *
     * @param list<array{label: string, detail: string, amount: int}> $pending
     *
     * @return list<array<string, mixed>>
     */
    protected function vatRows(Book $book, \DateTimeImmutable $from, \DateTimeImmutable $to, ?string $onReceipt = null, ?array &$pending = null): array
    {
        $pending = [];
        if (null === $this->lines) {
            return [];
        }
        $rows = $this->lines->taxTotals($book, $from, $to);
        if (null === $onReceipt) {
            return $rows;
        }
        $rows = array_values(array_filter($rows, static fn (array $row) => !str_starts_with((string) $row['account'], $onReceipt)));
        $received = [];
        foreach ($this->lines->forLedger($book, null, $to, $onReceipt) as $line) {
            $tax = $line->getTax();
            if (null === $tax) {
                continue;
            }
            $settled = $this->settledOn($book, $line);
            if (null === $settled || $settled > $to) {
                $pending[] = ['label' => $line->getEntry()->getDate()->format('d/m/Y').' '.$line->getEntry()->getLabel(), 'detail' => (string) $line->getEntry()->getPiece(), 'amount' => $line->getCredit() - $line->getDebit()];
                continue;
            }
            if ($settled < $from) {
                continue;
            }
            $key = $tax->getCode().'|'.$line->getAccount()->getNumber();
            $received[$key] ??= ['code' => $tax->getCode(), 'label' => $tax->getLabel(), 'rate' => $tax->getRate(), 'kind' => $tax->getKind(), 'account' => $line->getAccount()->getNumber(),
                'tax_account' => $tax->getAccount()?->getNumber(), 'deductible_account' => $tax->getDeductibleAccount()?->getNumber(), 'debit' => 0, 'credit' => 0, 'base_debit' => 0, 'base_credit' => 0];
            $received[$key]['debit'] += $line->getDebit();
            $received[$key]['credit'] += $line->getCredit();
            $received[$key][$line->getDebit() > 0 ? 'base_debit' : 'base_credit'] += (int) $line->getTaxBase();
        }

        return [...$rows, ...array_values($received)];
    }

    /**
     * The day a line's invoice was settled: the latest date of the lines lettered with the lines of its entry that
     * name a party (the customer's), all of them lettered; null while one is not.
     */
    private function settledOn(Book $book, \Base\Ledger\Entity\EntryLine $line): ?\DateTimeImmutable
    {
        $settled = null;
        $found = false;
        foreach ($line->getEntry()->getLines() as $other) {
            if ($other === $line || null === $other->getParty()) {
                continue;
            }
            $found = true;
            if (null === $other->getLetter()) {
                return null;
            }
            foreach ($this->lines?->findByLetter($book, $other->getLetter()) ?? [] as $lettered) {
                $date = $lettered->getEntry()->getDate();
                $settled = null === $settled || $date > $settled ? $date : $settled;
            }
        }

        return $found ? $settled : null;
    }

    /** A note or a warning of the worksheet: a translation key of the `ledger` domain and its parameters. */
    protected static function note(string $key, array $params = []): array
    {
        return ['key' => $key, 'params' => $params];
    }

    protected static function message(string $key): TranslatableMessage
    {
        return new TranslatableMessage($key, [], 'ledger');
    }

    /** « 1 234,56 », « -50 », « 1234.5 » as cents; null for anything else. */
    public static function cents(mixed $value): ?int
    {
        $value = preg_replace('/[\s\x{00A0}\x{202F}€]/u', '', \is_scalar($value) ? (string) $value : '') ?? '';
        if ('' === $value || !preg_match('/^(-?)(\d+(?:[.,]\d{3})*|\d*)(?:[.,](\d{1,2}))?$/', $value, $m) || ('' === $m[2] && !isset($m[3]))) {
            return null;
        }

        return ('-' === $m[1] ? -1 : 1) * ((int) str_replace([',', '.'], '', $m[2]) * 100 + (int) str_pad($m[3] ?? '0', 2, '0'));
    }
}
