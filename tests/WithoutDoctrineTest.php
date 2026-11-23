<?php

namespace Tests\Base\Ledger;

use Base\Admin\AdminBundle;
use Base\Database\Repository\Repositories;
use Base\Ledger\Entity\Book;
use Base\Ledger\LedgerBundle;
use Base\Testing\PackageKernel;
use Base\Testing\WithoutPackages;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * omnipack/ledger 3.0 requires no Doctrine package: Doctrine's namespaces made absent from the process
 * (Base\Testing\WithoutPackages), the bundle on the core alone and omnibridge/eloquent on SQLite
 * (Base\Testing\PackageKernel). Its entities are discovered (src/Entity, and src/Omnibill/Entity through
 * base.entity_folders where omnisense/omnibill is there), omnibridge:schema:create makes their tables, a book is
 * written and read back through its repository.
 */
final class WithoutDoctrineTest extends TestCase
{
    /**
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheBooksAreKeptWithoutDoctrine(): void
    {
        if (!class_exists(PackageKernel::class) || !class_exists('Omnibridge\\Eloquent\\Omnibase\\EloquentPersistence') || !\extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('Needs omnisense/omnibase 7.2, omnibridge/eloquent and pdo_sqlite.');
        }
        ini_set('memory_limit', '1G');
        WithoutPackages::install();
        self::assertFalse(class_exists(\Doctrine\ORM\EntityManager::class));

        $bundles = [AdminBundle::class];
        if (class_exists(\Omnibank\Bridge\Symfony\OmnibankBundle::class)) {
            $bundles[] = \Omnibank\Bridge\Symfony\OmnibankBundle::class;
        }
        $bundles[] = LedgerBundle::class;
        $kernel = new PackageKernel($bundles, ['framework' => ['http_client' => true]], name: 'ledger-without-doctrine');
        $kernel->clean();
        ob_start(); // omnibase's cache warmers say what they warm
        try {
            $kernel->createSchema();
        } finally {
            ob_end_clean();
        }
        $container = $kernel->getContainer();
        self::assertSame('eloquent', $container->getParameter('base.persistence'));

        $pdo = $container->get('omnibridge.eloquent.connection')->getPdo();
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(\PDO::FETCH_COLUMN);
        foreach (['ledger_book', 'ledger_account'] as $table) {
            self::assertContains($table, $tables, $table.' made by omnibridge:schema:create');
        }
        if (class_exists('Omnibill\\Registry')) {
            foreach (['ledger_supplier_invoice', 'ledger_accounting_export'] as $table) {
                self::assertContains($table, $tables, $table.': the folder omnibill brings');
            }
        } else {
            self::assertNotContains('ledger_supplier_invoice', $tables, 'no omnibill: no table of it');
        }

        $unitOfWork = $container->get(\Base\Contract\UnitOfWork::class);
        $unitOfWork->persist(new Book('Without Doctrine'));
        $unitOfWork->flush();
        $unitOfWork->clear();
        $book = $container->get(Repositories::class)->of(Book::class)->findOneBy(['name' => 'Without Doctrine']);
        self::assertInstanceOf(Book::class, $book);
        self::assertSame('Without Doctrine', $book->getName());

        self::assertSame([], array_values(array_filter(get_declared_classes(), static fn (string $class): bool => str_starts_with($class, 'Doctrine\\ORM\\') || str_starts_with($class, 'Symfony\\Bridge\\Doctrine\\'))));
        $kernel->shutdown();
        $kernel->clean();
    }
}
