<?php

namespace Tests\Base\Ledger\Tax;

use Base\Admin\Router\AdminUrlGenerator;
use Base\Company\Deadline\DeadlineDocumentsInterface;
use Base\Company\Entity\Deadline;
use Base\Database\Repository\Entities;
use Base\Database\Repository\Repositories;
use Base\Ledger\Entity\Book;
use Base\Ledger\Tax\TaxDeadlineDocuments;
use Base\Ledger\Tax\TaxForms;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A deadline of omnipack/company whose obligation a form answers gets its buttons: the return of the key's period
 * on the page of the book carrying the deadline's SIREN - or whose owner the form knows by it -, then the
 * worksheet's sections. Another obligation, an unknown SIREN, a book the form does not apply to: none.
 */
final class TaxDeadlineDocumentsTest extends TestCase
{
    protected function setUp(): void
    {
        if (!interface_exists(DeadlineDocumentsInterface::class) || !class_exists(AdminUrlGenerator::class)) {
            self::markTestSkipped('omnipack/company with its documents of a deadline is needed.');
        }
    }

    public function testTheKeysPeriod(): void
    {
        $deadline = new Deadline('Annual return', new \DateTimeImmutable('2027-05-04'), '123456789');
        self::assertNull(TaxDeadlineDocuments::parse($deadline), 'no key');
        self::assertSame(['code' => 'xx.annual', 'period' => ['year' => 2026]], TaxDeadlineDocuments::parse((clone $deadline)->setObligationKey('xx|xx.annual|2026-01-01/2026-12-31')));
        self::assertSame(['code' => 'xx.annual', 'period' => ['year' => 2026]], TaxDeadlineDocuments::parse((clone $deadline)->setObligationKey('xx|xx.annual|2026')));
        self::assertSame(['code' => 'xx.annual', 'period' => ['from' => '2026-09-01', 'to' => '2027-08-31']], TaxDeadlineDocuments::parse((clone $deadline)->setObligationKey('xx|xx.annual|2026-09-01/2027-08-31')));
        self::assertSame(['code' => 'xx.annual', 'period' => ['year' => 2026]], TaxDeadlineDocuments::parse((clone $deadline)->setObligationKey('xx|xx.annual')), 'no period: the year before the one it is due in');
    }

    public function testTheButtons(): void
    {
        $carrying = $this->withId(new Book('XX Carrying', '123 456 789'), 1);
        $known = $this->withId(new Book('XX Known'), 2);
        $elsewhere = $this->withId(new Book('Elsewhere', '555555555'), 3);
        $asked = [];
        $documents = new TaxDeadlineDocuments(new TaxForms([new FakeForm('xx.annual', [2 => '987654321', 3 => '555555555'])]), $this->repositories([$carrying, $known, $elsewhere]), $this->urls($asked));

        $deadline = (new Deadline('Annual return', new \DateTimeImmutable('2027-05-04'), '123456789'))->setObligationKey('xx|xx.annual|2026-01-01/2026-12-31');
        self::assertTrue($documents->supports($deadline));
        $buttons = $documents->documents($deadline);
        self::assertCount(2, $buttons);
        self::assertSame('/admin/books/1/tax-return?form=xx.annual&year=2026', $buttons[0]->url);
        self::assertInstanceOf(TranslatableInterface::class, $buttons[0]->label);
        self::assertSame('form.xx.annual', $buttons[0]->label->getMessage());
        self::assertSame('/admin/books/1/tax-return?form=xx.annual&year=2026#parts', $buttons[1]->url);
        self::assertSame('fa-solid fa-user-group', $buttons[1]->icon);
        self::assertContains('taxReturn', $asked);

        $known2026 = (new Deadline('Annual return', new \DateTimeImmutable('2027-05-04'), '987654321'))->setObligationKey('xx|xx.annual|2026-09-01/2027-08-31');
        self::assertSame('/admin/books/2/tax-return?form=xx.annual&from=2026-09-01&to=2027-08-31', $documents->documents($known2026)[0]->url, 'a book carrying no SIREN: its owner\'s, as the form knows it');

        self::assertFalse($documents->supports((clone $deadline)->setObligationKey('xx|xx.other|2026')));
        self::assertFalse($documents->supports(new Deadline('General meeting', new \DateTimeImmutable('2027-06-30'), '123456789')));
        self::assertSame([], $documents->documents((clone $deadline)->setSiren('111111111')), 'no book of that company');
        self::assertSame([], $documents->documents((clone $deadline)->setSiren('555555555')), 'a book the form does not apply to');
        self::assertSame([], $documents->documents((clone $deadline)->setSiren(null)), 'no SIREN and no site company');
    }

    /** A French instalment's key: its form, its fiscal year and its part (the code's). */
    public function testTheFrenchKeysPart(): void
    {
        $book = $this->withId((new Book('SARL Exemple', '987654321'))->setVatRegime(\Base\Ledger\Enum\VatRegime::SIMPLIFIED), 1);
        $repositories = $this->createStub(Repositories::class);
        $repositories->method('of')->willReturnCallback(function (string $class) use ($book) {
            $entities = $this->createStub(Entities::class);
            $entities->method('findBy')->willReturn(match ($class) {
                Book::class => [$book],
                \Base\Ledger\Entity\Account::class => [new \Base\Ledger\Entity\Account($book, '444', 'IS')],
                default => [],
            });

            return $entities;
        });
        $forms = [];
        foreach ([\Base\Ledger\Tax\France\CorporateTaxInstalment::class, \Base\Ledger\Tax\France\VatInstalment::class, \Base\Ledger\Tax\France\CorporateTaxReturn::class] as $class) {
            $forms[] = new $class($repositories);
        }
        $asked = [];
        $documents = new TaxDeadlineDocuments(new TaxForms($forms), $repositories, $this->urls($asked));
        $instalment = (new Deadline('Acompte IS', new \DateTimeImmutable('2027-03-15'), '987654321'))->setObligationKey('france|fr.is.instalment.2|2026-09-01/2027-08-31');
        self::assertSame('/admin/books/1/tax-return?form=fr.2571&from=2026-09-01&to=2027-08-31&part=2', $documents->documents($instalment)[0]->url);
        $vat = (clone $instalment)->setObligationKey('france|fr.vat.ca12.instalment.07|2026-09-01/2027-08-31');
        self::assertSame('/admin/books/1/tax-return?form=fr.3514&from=2026-09-01&to=2027-08-31&part=07', $documents->documents($vat)[0]->url);
        $results = (clone $instalment)->setObligationKey('france|fr.2065|2026-09-01/2027-08-31');
        self::assertSame('/admin/books/1/tax-return?form=fr.2065&from=2026-09-01&to=2027-08-31', $documents->documents($results)[0]->url);
        self::assertFalse($documents->supports((clone $instalment)->setObligationKey('france|fr.cfe|2027')), 'no form for it: no button');
    }

    /** @param list<Book> $books */
    private function repositories(array $books): Repositories
    {
        $repositories = $this->createStub(Repositories::class);
        $repositories->method('of')->willReturnCallback(function (string $class) use ($books) {
            $entities = $this->createStub(Entities::class);
            $entities->method('findBy')->willReturn(Book::class === $class ? $books : []);

            return $entities;
        });

        return $repositories;
    }

    /** @param list<mixed> $asked */
    private function urls(array &$asked): AdminUrlGenerator
    {
        $state = [];
        $urls = $this->createStub(AdminUrlGenerator::class);
        $urls->method('setController')->willReturnCallback(function ($c) use (&$state, $urls) { $state = ['id' => null, 'params' => []]; return $urls; });
        $urls->method('setAction')->willReturnCallback(function ($a) use (&$asked, $urls) { $asked[] = $a; return $urls; });
        $urls->method('setEntityId')->willReturnCallback(function ($id) use (&$state, $urls) { $state['id'] = $id; return $urls; });
        $urls->method('set')->willReturnCallback(function ($name, $value) use (&$state, $urls) { $state['params'][$name] = $value; return $urls; });
        $urls->method('generateUrl')->willReturnCallback(function () use (&$state) { return '/admin/books/'.$state['id'].'/tax-return?'.http_build_query($state['params']); });

        return $urls;
    }

    private function withId(object $entity, int $id): object
    {
        (new \ReflectionProperty($entity, 'id'))->setValue($entity, $id);

        return $entity;
    }
}
