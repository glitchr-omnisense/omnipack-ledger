<?php

namespace Tests\Base\Ledger\Tax;

use Base\Database\Repository\Entities;
use Base\Database\Repository\Repositories;
use Base\Ledger\Controller\Admin\Book\TaxReturn as TaxReturnPage;
use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Tax\TaxForms;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The tax returns' seam, country-neutral: a return's period, part, amounts typed and close; the forms a book files,
 * one by its key, those of an obligation; the return a page asks for (the form, the period, the one saved).
 */
final class TaxReturnsTest extends TestCase
{
    /** @var list<TaxReturn> */
    private array $saved = [];

    public function testAReturn(): void
    {
        $book = new Book('XX Company');
        $return = TaxReturn::ofYear($book, 'xx.annual', 2025);
        self::assertSame('2025-01-01', $return->getStartsOn()->format('Y-m-d'));
        self::assertSame('2025-12-31', $return->getEndsOn()->format('Y-m-d'));
        self::assertSame(2025, $return->getYear());
        self::assertTrue($return->isCalendarYear());
        self::assertSame('2025', $return->getPeriodLabel());
        self::assertSame('XX', $return->getCountry());
        self::assertNull($return->getPart());

        $quarter = new TaxReturn($book, 'xx.annual', new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2027-08-31'), '2');
        self::assertFalse($quarter->isCalendarYear());
        self::assertSame('2026-09-01/2027-08-31 2', $quarter->getPeriodLabel());
        self::assertSame('2', $quarter->getPart());
        self::assertSame(2027, $quarter->getYear());

        $return->setOverrides(['9' => ['a' => 500, 'b' => null, 'c' => ''], '10' => ['a' => '7'], '2' => []]);
        self::assertSame(['9' => ['a' => 500], '10' => ['a' => 7]], $return->getOverrides(), 'an empty cell taken off, the boxes in order');
        self::assertSame(500, $return->getOverride('9', 'a'));
        self::assertNull($return->getOverride('9', 'b'));

        $return->close(['holders' => [1, 2]], new \DateTimeImmutable('2026-04-01 10:00'));
        self::assertTrue($return->isClosed());
        self::assertSame(['holders' => [1, 2]], $return->getSnapshot());
        $return->reopen();
        self::assertFalse($return->isClosed());
        self::assertNull($return->getSnapshot());

        $this->expectException(\InvalidArgumentException::class);
        new TaxReturn($book, 'xx.annual', new \DateTimeImmutable('2026-01-02'), new \DateTimeImmutable('2026-01-01'));
    }

    public function testTheForms(): void
    {
        $annual = new FakeForm();
        $other = new FakeForm('xx.other');
        $forms = new TaxForms([$annual, $other]);

        self::assertSame([$annual, $other], $forms->forBook(new Book('XX Company')));
        self::assertSame([], $forms->forBook(new Book('Elsewhere')), 'a book filing nothing: no button, a 404');
        self::assertSame($other, $forms->byKey('xx.other'));
        self::assertNull($forms->byKey('yy.annual'));
        self::assertSame([$annual], $forms->forObligation('xx.annual'));
        self::assertSame([], $forms->forObligation('xx.unknown'));
        self::assertSame([], (new TaxForms())->forBook(new Book('XX Company')));
    }

    public function testTheReturnAPageAsksFor(): void
    {
        $book = $this->withId(new Book('XX Company'), 1);
        $forms = new TaxForms([new FakeForm(), new FakeForm('xx.other')]);
        $this->saved = [$saved = TaxReturn::ofYear($book, 'xx.other', 2025)->setOverrides(['1' => ['a' => 1]])];
        $last = (int) (new \DateTimeImmutable('today'))->format('Y') - 1;

        [$found, $form, $return] = TaxReturnPage::resolve($book, [], $forms, $this->repositories());
        self::assertSame($book, $found);
        self::assertSame('xx.annual', $form->key(), 'the first form the book files');
        self::assertSame($last, $return->getYear(), 'last year by default');
        self::assertNull($return->getId());

        [, $form, $return] = TaxReturnPage::resolve($book, ['form' => 'xx.other', 'year' => '2025'], $forms, $this->repositories());
        self::assertSame('xx.other', $form->key());
        self::assertSame($saved, $return, 'the one saved for that period');
        self::assertSame(['year' => 2025], TaxReturnPage::periodParameters($return));

        [, , $return] = TaxReturnPage::resolve($book, ['form' => 'xx.other', 'year' => '2025', 'part' => '2'], $forms, $this->repositories());
        self::assertNotSame($saved, $return, 'another part: another return');
        self::assertSame(['year' => 2025, 'part' => '2'], TaxReturnPage::periodParameters($return));

        [, , $return] = TaxReturnPage::resolve($book, ['from' => '2024-09-01', 'to' => '2025-08-31'], $forms, $this->repositories());
        self::assertSame('2024-09-01/2025-08-31', $return->getPeriodLabel());
        self::assertSame(['from' => '2024-09-01', 'to' => '2025-08-31'], TaxReturnPage::periodParameters($return));

        foreach ([[new Book('Elsewhere'), []], [$book, ['form' => 'yy.annual']], [$book, ['year' => '1980']], [$book, ['year' => (string) ($last + 2)]], [$book, ['from' => '2025-02-01', 'to' => '2025-01-01']], [$book, ['from' => 'x', 'to' => '2025-01-01']], [new \stdClass(), []]] as [$subject, $parameters]) {
            try {
                TaxReturnPage::resolve($subject, $parameters, $forms, $this->repositories());
                self::fail('A 404 for '.json_encode($parameters));
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function repositories(): Repositories
    {
        $repositories = $this->createStub(Repositories::class);
        $repositories->method('of')->willReturnCallback(function (string $class) {
            $entities = $this->createStub(Entities::class);
            $entities->method('findBy')->willReturnCallback(fn (array $criteria) => array_values(array_filter(
                TaxReturn::class === $class ? $this->saved : [],
                static fn (TaxReturn $r) => $r->getBook() === $criteria['book'] && $r->getForm() === $criteria['form'],
            )));

            return $entities;
        });

        return $repositories;
    }

    private function withId(object $entity, int $id): object
    {
        (new \ReflectionProperty($entity, 'id'))->setValue($entity, $id);

        return $entity;
    }
}
