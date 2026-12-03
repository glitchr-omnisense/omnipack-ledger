<?php

namespace Tests\Base\Ledger\Tax\France;

use Base\Database\Repository\Entities;
use Base\Database\Repository\Repositories;
use Base\Ledger\Entity\Account;
use Base\Ledger\Entity\FiscalYear;
use Base\Ledger\Entity\Tax;
use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Enum\VatRegime;
use Base\Ledger\Model\EntryDraft;
use Base\Ledger\Service\Chart;
use Base\Ledger\Tax\TaxReturnFigures;
use Tests\Base\Ledger\InMemoryLedger;

/**
 * A SARL at corporate tax, simplified regime for its results and VAT, fiscal year 1 September → 31 August, its books
 * in memory on the pcg chart (accounts and VAT codes) - the fiscal years 2025/26 and 2026/27 -, and the returns it
 * closed (TaxReturn), as the forms' services read them through Repositories.
 */
abstract class FrenchBooks extends InMemoryLedger
{
    /** @var list<TaxReturn> */
    protected array $returns = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->book = self::withId(new \Base\Ledger\Entity\Book('SARL Exemple', '987654321'), 1);
        $this->accounts = [];
        $definition = (new Chart($this->createStub(\Base\Contract\UnitOfWork::class), $this->createStub(\Base\Ledger\Repository\AccountRepository::class), $this->createStub(\Base\Ledger\Repository\JournalRepository::class)))->definition('pcg');
        foreach ($definition['accounts'] as $number => [$label, $type]) {
            $this->accounts[Account::normalize((string) $number)] = $this->persisted(new Account($this->book, (string) $number, $label, $type));
        }
        foreach ($definition['taxes'] as $code => [$label, $rate, $kind, $account, $deductible]) {
            $this->taxes[$code] = $this->persisted(new Tax($this->book, $code, $label, $rate, $kind, null === $account ? null : $this->accounts[$account], null === $deductible ? null : $this->accounts[$deductible]));
        }
        foreach ($this->journals as $code => $journal) {
            $this->journals[$code] = $this->persisted(new \Base\Ledger\Entity\Journal($this->book, $code, $journal->getLabel()));
        }
        $this->book->setVatRegime(VatRegime::SIMPLIFIED);
        $this->fiscalYears = [
            new FiscalYear($this->book, new \DateTimeImmutable('2025-09-01'), new \DateTimeImmutable('2026-08-31')),
            new FiscalYear($this->book, new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2027-08-31')),
        ];
    }

    /** @param list<array{0: string, 1: int, 2: int, 3?: ?Tax, 4?: ?\Base\Ledger\Entity\Party}> $lines account, debit, credit, VAT code (its line taxed), party */
    protected function post(string $date, string $label, array $lines, string $journal = 'OD'): \Base\Ledger\Entity\Entry
    {
        $draft = new EntryDraft($this->book, $journal, new \DateTimeImmutable($date), $label, 'test:'.(\count($this->entries) + 1));
        foreach ($lines as $line) {
            null === ($line[3] ?? null) ? $draft->line($line[0], $line[1], $line[2], $line[4] ?? null) : $draft->taxed($line[0], $line[1], $line[2], $line[3]);
        }

        return $this->posting()->post($draft);
    }

    protected function repositories(): Repositories
    {
        $repositories = $this->createStub(Repositories::class);
        $repositories->method('of')->willReturnCallback(function (string $class) {
            $records = match ($class) {
                TaxReturn::class => $this->returns,
                FiscalYear::class => $this->fiscalYears,
                Account::class => array_values($this->accounts),
                default => [],
            };
            $entities = $this->createStub(Entities::class);
            $entities->method('findBy')->willReturnCallback(fn (array $criteria) => array_values(array_filter($records, static function (object $record) use ($criteria) {
                foreach ($criteria as $field => $value) {
                    $actual = $record->{'get'.ucfirst($field)}();
                    if ($actual !== $value) {
                        return false;
                    }
                }

                return true;
            })));

            return $entities;
        });

        return $repositories;
    }

    /** A return closed with the values given (cell => cents) as its figures froze them, for the next ones to carry. */
    protected function closed(string $form, string $from, string $to, array $values, ?string $part = null): TaxReturn
    {
        $return = new TaxReturn($this->book, $form, new \DateTimeImmutable($from), new \DateTimeImmutable($to), $part);
        $return->close(['edition' => 2026, 'computed' => [], 'values' => $values]);

        return $this->returns[] = $return;
    }

    /** A return's figure that stands, in cents. */
    protected static function at(TaxReturnFigures $figures, string $cell): int
    {
        return $figures->values()[$cell];
    }
}
