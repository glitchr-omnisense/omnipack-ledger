<?php

namespace Tests\Base\Ledger\Templates;

use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Tax\France\Form3310CA3;
use Base\Ledger\Tax\TaxReturnFigures;
use Base\Ledger\Twig\LedgerExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * The worksheet of the forms built on FormEdition (templates/tax/) and its printable page, rendered with the
 * bundle's French translations: the boxes, the amounts typed, the formulas, the accounts, the notes.
 */
class TaxWorksheetTest extends TestCase
{
    private Environment $twig;

    protected function setUp(): void
    {
        if (!class_exists(Environment::class) || !class_exists(TranslationExtension::class)) {
            self::markTestSkipped('Twig and the Twig bridge are needed.');
        }
        $root = \dirname(__DIR__, 2);
        $loader = new FilesystemLoader();
        $loader->addPath($root.'/templates', 'Ledger');
        $admin = \dirname((new \ReflectionClass(\Base\Admin\Controller\AbstractCrudController::class))->getFileName(), 3).'/templates';
        $loader->addPath(is_dir($admin) ? $admin : $root.'/templates', 'Admin');
        $translator = new Translator('fr');
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', $root.'/translations/ledger+intl-icu.fr.yaml', 'fr', 'ledger+intl-icu');
        $this->twig = new Environment($loader, ['strict_variables' => true]);
        $this->twig->addExtension(new TranslationExtension($translator));
        $this->twig->addExtension(new \Twig\Extension\AttributeExtension(LedgerExtension::class));
        $this->twig->addRuntimeLoader(new \Twig\RuntimeLoader\FactoryRuntimeLoader([LedgerExtension::class => fn () => new LedgerExtension()]));
        $this->twig->addFunction(new TwigFunction('path', fn (string $route, array $parameters = []) => '/'.$route.'?'.http_build_query($parameters)));
        $this->twig->addFunction(new TwigFunction('csrf_token', fn (string $id) => 'token-'.$id));
        $this->twig->addFunction(new TwigFunction('admin_entity_crud', fn (object $entity) => 'BookCrud'));
        $this->twig->addFunction(new TwigFunction('admin_entity_id', fn (object $entity) => 1));
        $this->twig->addFunction(new TwigFunction('admin_url', fn (string $crud, string $action, $id, array $parameters = []) => '/admin/books/'.$id.'/tax-return?'.http_build_query($parameters)));
    }

    /** @return array<string, mixed> */
    public static function context(TaxReturnFigures $figures, string $document): array
    {
        return [
            'figures' => $figures, 'tax_return' => $figures->return, 'book' => $figures->return->getBook(), 'year' => $figures->return->getYear(),
            'document' => new TranslatableMessage($document, [], 'ledger'), 'ledger_route' => 'ledger_admin_general_ledger', 'review' => null,
            'years' => ['2026-2027' => '/y'], 'forms' => [], 'pdf' => '/pdf', 'adjust' => '/adjust', 'adjust_token' => 'a', 'close' => '/close', 'close_token' => 'c',
            'period' => ['form' => $figures->return->getForm(), 'from' => $figures->return->getStartsOn()->format('Y-m-d'), 'to' => $figures->return->getEndsOn()->format('Y-m-d')],
            'admin_context' => null,
        ];
    }

    public function render(TaxReturnFigures $figures, string $document): array
    {
        $context = self::context($figures, $document);

        return [$this->twig->load('@Ledger/tax/worksheet.html.twig')->renderBlock('content', $context), $this->twig->render('@Ledger/tax/pdf.html.twig', $context)];
    }

    public function testTheCa3Worksheet(): void
    {
        $book = (new \ReflectionClass(Book::class))->newInstance('SARL Exemple');
        (new \ReflectionProperty($book, 'id'))->setValue($book, 1);
        $return = (new TaxReturn($book, 'fr.3310-ca3', new \DateTimeImmutable('2027-10-01'), new \DateTimeImmutable('2027-12-31')))->setOverrides(['21' => ['amount' => 12345]]);
        $figures = new TaxReturnFigures(Form3310CA3::of(2027), $return, ['08.base' => 250000, '08.tax' => 50000, '20' => 10000],
            ['08.tax' => [['label' => '44571 TVA collectée', 'account' => '44571', 'amount' => 50000]]],
            [['account' => '4711', 'label' => 'Attente', 'reason' => 'unmapped', 'amount' => 100]], [['key' => 'tax.worksheet.typed_mark']]);
        [$html, $pdf] = $this->render($figures, 'tax.worksheet.pdf');

        self::assertStringContainsString('Taux normal 20 %', $html);
        self::assertStringContainsString('name="overrides[21][amount]" value="123,45"', $html, 'the amount typed, in euros');
        self::assertStringContainsString('= max(0, 16 - 23)', $html);
        self::assertStringContainsString('account=44571', $html, 'the general ledger on the account');
        self::assertStringContainsString('pas encore publié', $html, 'the 2027 edition not known');
        self::assertStringContainsString('Comptes non reportés', $html);
        self::assertStringContainsString('3310-CA3-SD (cerfa n° 10963*31) · millésime 2026', $pdf);
        self::assertStringContainsString('277&nbsp;<span class="eur">€</span>', $pdf, '500 - 100 - 123 = 277 € due');
    }

    /** Every French form drawn, each label and title translated (no key left in the page). */
    public function testEveryFrenchFormIsDrawn(): void
    {
        $book = new Book('SARL Exemple');
        (new \ReflectionProperty($book, 'id'))->setValue($book, 1);
        foreach (glob(\dirname(__DIR__, 2).'/src/Tax/France/Form*.php') as $file) {
            $class = 'Base\\Ledger\\Tax\\France\\'.basename($file, '.php');
            if ('Form2033' === basename($file, '.php')) {
                continue; // drawn within the 2065
            }
            $form = $class::of(max($class::known()));
            $return = new TaxReturn($book, 'fr.x', new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2027-08-31'));
            [$html, $pdf] = $this->render(new TaxReturnFigures($form, $return), 'tax.worksheet.pdf');
            self::assertDoesNotMatchRegularExpression('/tax\.(fr|column|worksheet)\./', $html.$pdf, $class.': a label not translated');
        }
    }
}
