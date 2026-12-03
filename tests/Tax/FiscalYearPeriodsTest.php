<?php

namespace Tests\Base\Ledger\Tax;

use Base\Database\Repository\Entities;
use Base\Database\Repository\Repositories;
use Base\Ledger\Controller\Admin\Book\TaxReturn as TaxReturnPage;
use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\FiscalYear;
use Base\Ledger\Service\Chart;
use Base\Ledger\Tax\TaxForms;
use PHPUnit\Framework\TestCase;

/**
 * A book keeping fiscal years (1 September → 31 August): its returns follow them - the last one ended by default,
 * the years offered are its fiscal years -; a code of the register names the part a form's return is; the pcg chart.
 */
final class FiscalYearPeriodsTest extends TestCase
{
    public function testTheLastFiscalYearEndedByDefault(): void
    {
        $book = new Book('XX SARL');
        $today = new \DateTimeImmutable('today');
        $y = (int) $today->format('Y');
        $years = [];
        for ($start = $y - 3; $start <= $y + 1; ++$start) {
            $years[] = new FiscalYear($book, new \DateTimeImmutable(($start - 1).'-09-01'), new \DateTimeImmutable($start.'-08-31'));
        }
        $repositories = $this->createStub(Repositories::class);
        $repositories->method('of')->willReturnCallback(function (string $class) use ($years) {
            $entities = $this->createStub(Entities::class);
            $entities->method('findBy')->willReturn(FiscalYear::class === $class ? $years : []);

            return $entities;
        });

        [, , $return] = TaxReturnPage::resolve($book, [], new TaxForms([new FakeForm()]), $repositories);
        $lastEnd = $today >= new \DateTimeImmutable($y.'-09-01') ? $y : $y - 1;
        self::assertSame(($lastEnd - 1).'-09-01', $return->getStartsOn()->format('Y-m-d'));
        self::assertSame($lastEnd.'-08-31', $return->getEndsOn()->format('Y-m-d'));

        $offered = TaxReturnPage::fiscalYears($book, $repositories, $today);
        self::assertSame($years[\count($years) - 1]->getStart() <= $today ? 5 : 4, \count($offered), 'those started');
        self::assertGreaterThan($offered[1]->getStart(), $offered[0]->getStart(), 'latest first');

        [, , $year] = TaxReturnPage::resolve($book, ['year' => (string) ($y - 1)], new TaxForms([new FakeForm()]), $repositories);
        self::assertTrue($year->isCalendarYear(), 'a year asked stays a calendar year');
    }

    public function testACodeNamesThePart(): void
    {
        $form = new class extends FakeForm {
            public function obligations(): array { return ['xx.instalment.1' => '1', 'xx.instalment.2' => '2']; }
        };
        $forms = new TaxForms([$form, new FakeForm()]);
        self::assertSame([$form], $forms->forObligation('xx.instalment.2'));
        self::assertSame('2', TaxForms::partOf($form, 'xx.instalment.2'));
        self::assertNull(TaxForms::partOf(new FakeForm(), 'xx.annual'));
        self::assertSame([], $forms->forObligation('xx.instalment.3'));
    }

    public function testThePcgChart(): void
    {
        $chart = new Chart($this->createStub(\Base\Contract\UnitOfWork::class), $this->createStub(\Base\Ledger\Repository\AccountRepository::class), $this->createStub(\Base\Ledger\Repository\JournalRepository::class));
        $definition = $chart->definition('pcg');
        foreach (['444', '44581', '44574', '44567', '457', '607', '6037', '707', '706', '6222', '63511', '6712', '695', '421', '641'] as $account) {
            self::assertArrayHasKey($account, $definition['accounts'], $account);
        }
        foreach ($definition['taxes'] as $code => [, , , $account, $deductible]) {
            self::assertTrue(null === $account || isset($definition['accounts'][$account]), $code);
            self::assertTrue(null === $deductible || isset($definition['accounts'][$deductible]), $code);
        }
        self::assertSame('44574', $definition['taxes']['VS20'][3], 'services: VAT due on receipt');
        self::assertArrayNotHasKey('444', $chart->definition('sci')['accounts'], 'an SCI at income tax files no corporate tax forms');
    }
}
