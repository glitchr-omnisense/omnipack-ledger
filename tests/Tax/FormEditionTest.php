<?php

namespace Tests\Base\Ledger\Tax;

use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Tax\AbstractTaxForm;
use Base\Ledger\Tax\FormEdition;
use Base\Ledger\Tax\France\Form3310CA3;
use Base\Ledger\Tax\TaxReturnFigures;
use PHPUnit\Framework\TestCase;

/**
 * A form's edition as data (FormEdition) and a return's figures (TaxReturnFigures): the edition used for a year, the
 * formulas and their floors, the amounts typed standing over the computed ones, the euros as the forms take them
 * (inputs rounded, formulas from the rounded inputs), the close frozen and read back - and every French edition sound.
 */
final class FormEditionTest extends TestCase
{
    public function testEveryFrenchEditionIsSound(): void
    {
        $classes = [];
        foreach (glob(\dirname(__DIR__, 2).'/src/Tax/France/Form*.php') as $file) {
            $class = 'Base\\Ledger\\Tax\\France\\'.basename($file, '.php');
            $classes[] = $class;
            foreach ($class::known() as $edition) {
                $form = new $class($edition, $edition);
                self::assertSame([], $form->problems(), $class.' '.$edition);
                self::assertNotSame('', $form->code());
                $prefixes = array_keys($form->accounts());
                self::assertSame(array_unique($prefixes), $prefixes, 'each prefix maps once');
            }
        }
        self::assertContains(Form3310CA3::class, $classes);
    }

    public function testTheEditionOfAYear(): void
    {
        self::assertTrue(Form3310CA3::of(2026)->isExact());
        $later = Form3310CA3::of(2028);
        self::assertSame(2026, $later->edition, 'the latest known stands in');
        self::assertFalse($later->isExact());
        self::assertSame(2026, Form3310CA3::of(2020)->edition, 'none before: the first one');
        self::assertSame(['08', 'base'], FormEdition::split('08.base'));
        self::assertSame(['16', 'amount'], FormEdition::split('16'));
    }

    public function testTheCa3Formulas(): void
    {
        $form = Form3310CA3::of(2026);
        $values = $form->evaluate(['08.tax' => 30000, '9B.tax' => 1000, '19' => 20000, '20' => 16000, '22' => 1000]);
        self::assertSame(31000, $values['16']);
        self::assertSame(37000, $values['23']);
        self::assertSame(6000, $values['25'], 'a credit: 23 - 16');
        self::assertSame(0, $values['TD'], 'never negative');
        self::assertSame(6000, $values['27']);
        self::assertSame(0, $values['32']);

        $due = $form->evaluate(['08.tax' => 50000, '20' => 10000]);
        self::assertSame(40000, $due['TD']);
        self::assertSame(0, $due['25']);
        self::assertSame(40000, $due['28']);
        self::assertSame(40000, $due['32']);
        self::assertTrue($form->isInput('22'));
        self::assertFalse($form->isInput('16'));
        self::assertSame(FormEdition::CARRIED, $form->cells()['22']['kind']);
    }

    public function testTheFiguresInEurosWithTheAmountsTyped(): void
    {
        $return = new TaxReturn(new Book('SARL'), 'fr.3310-ca3', new \DateTimeImmutable('2027-10-01'), new \DateTimeImmutable('2027-12-31'));
        $return->setOverrides(['20' => ['amount' => 12345], '16' => ['amount' => 1]]);
        $figures = new TaxReturnFigures(Form3310CA3::of(2027), $return, ['08.base' => 250049, '08.tax' => 50049, '9B.tax' => 1050, '20' => 99999]);

        self::assertSame(['20' => ['amount' => 12345]], $figures->overrides(), 'a formula is never typed over');
        self::assertTrue($figures->isOverridden('20'));
        self::assertSame(99999, $figures->computedAmount('20'));
        self::assertSame(50049 + 1050 - 12345, $figures->amount('TD'));
        $euros = $figures->euros();
        self::assertSame(500, $euros['08.tax'], '500,49 € to the euro below');
        self::assertSame(11, $euros['9B.tax'], '10,50 € to the euro above');
        self::assertSame(123, $euros['20'], 'the amount typed, rounded');
        self::assertSame(500 + 11 - 123, $euros['TD'], 'the formulas from the rounded cells');
    }

    public function testTheCloseFreezesTheFigures(): void
    {
        $return = new TaxReturn(new Book('SARL'), 'fr.3310-ca3', new \DateTimeImmutable('2027-10-01'), new \DateTimeImmutable('2027-12-31'));
        $figures = new TaxReturnFigures(Form3310CA3::of(2027), $return, ['08.tax' => 50000], ['08.tax' => [['label' => '44571', 'account' => '44571', 'amount' => 50000]]]);
        $snapshot = $figures->toSnapshot();
        self::assertSame(2026, $snapshot['edition']);
        self::assertSame(50000, $snapshot['values']['28']);
        self::assertSame(500, $snapshot['euros']['28']);
        $back = TaxReturnFigures::fromSnapshot(Form3310CA3::of(2027), $return, $snapshot);
        self::assertSame($figures->values(), $back->values());
        self::assertSame('max(0, 16 - 23)', $figures->formula('TD'));
        self::assertSame('08.tax + 09.tax + 9B.tax + 10.tax + 11.tax + T6.tax + 13.tax + 15 + 5B', $figures->formula('16'));
    }

    public function testAmountsTypedAreRead(): void
    {
        self::assertSame(123456, AbstractTaxForm::cents('1 234,56'));
        self::assertSame(-5000, AbstractTaxForm::cents('-50'));
        self::assertSame(123450, AbstractTaxForm::cents('1234.5'));
        self::assertSame(100000, AbstractTaxForm::cents("1\u{202F}000 €"));
        self::assertNull(AbstractTaxForm::cents('abc'));
        self::assertNull(AbstractTaxForm::cents(''));
    }
}
