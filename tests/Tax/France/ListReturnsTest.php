<?php

namespace Tests\Base\Ledger\Tax\France;

use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Enum\PartyKind;
use Base\Ledger\Tax\France\CapitalIncomeLevy;
use Base\Ledger\Tax\France\CapitalIncomeReturn;
use Base\Ledger\Tax\France\FeesReturn;

/**
 * The returns that list beneficiaries: the DAS2 of 2027 (fees above 2 400 € a beneficiary), the 2777 of the month a
 * dividend is paid (12,8 % and the social levies on it), the IFU 2561 of the year (each associate's dividends).
 */
final class ListReturnsTest extends FrenchBooks
{
    public function testTheFeesAboveTheThreshold(): void
    {
        $lawyer = $this->party('Cabinet Exemple', PartyKind::SUPPLIER, 'F1');
        $agent = $this->party('Agent Exemple', PartyKind::SUPPLIER, 'F2');
        $small = $this->party('Conseil Exemple', PartyKind::SUPPLIER, 'F3');
        $this->post('2027-02-01', 'Honoraires', [['6226', 200000, 0], [$lawyer->getAccountNumber(), 0, 200000, null, $lawyer]], 'AC');
        $this->post('2027-06-01', 'Honoraires', [['6226', 100000, 0], [$lawyer->getAccountNumber(), 0, 100000, null, $lawyer]], 'AC');
        $this->post('2027-03-01', 'Commission', [['6221', 250000, 0], [$agent->getAccountNumber(), 0, 250000, null, $agent]], 'AC');
        $this->post('2027-04-01', 'Conseil', [['6226', 240000, 0], [$small->getAccountNumber(), 0, 240000, null, $small]], 'AC');
        $this->post('2026-12-01', 'Honoraires 2026', [['6226', 900000, 0], [$lawyer->getAccountNumber(), 0, 900000, null, $lawyer]], 'AC');

        $form = new FeesReturn($this->repositories(), $this->lineRepository());
        self::assertTrue($form->appliesTo($this->book));
        $figures = $form->compute(TaxReturn::ofYear($this->book, 'fr.das2', 2027));
        $list = $figures->data['lists']['tax.fr.das2.list'];
        self::assertSame(['Cabinet Exemple', 'Agent Exemple'], array_column($list, 'label'), 'the one at 2 400 € exactly left out');
        self::assertSame('H 3 000,00', $list[0]['detail']);
        self::assertSame('C 2 500,00', $list[1]['detail']);
        self::assertSame(2, self::at($figures, 'beneficiaries'));
        self::assertSame(550000, self::at($figures, 'total'));
    }

    public function testTheDividendsOfAMonthAndOfAYear(): void
    {
        $a = $this->party('Associé A', PartyKind::ASSOCIATE, 'A1');
        $b = $this->party('Associé B', PartyKind::ASSOCIATE, 'B1');
        $this->post('2027-01-10', 'Dividendes décidés', [['110', 1000000, 0], ['457', 0, 1000000]]);
        $this->post('2027-03-05', 'Dividende A', [['457', 600000, 0, null, $a], ['512', 0, 600000]], 'BQ');
        $this->post('2027-03-06', 'Dividende B', [['457', 400000, 0, null, $b], ['512', 0, 400000]], 'BQ');

        $levy = (new CapitalIncomeLevy($this->repositories(), $this->lineRepository()))->compute(new TaxReturn($this->book, 'fr.2777', new \DateTimeImmutable('2027-03-01'), new \DateTimeImmutable('2027-03-31')));
        self::assertSame(1000000, $levy->computedAmount('EA', 'base'));
        self::assertSame(128000, self::at($levy, 'EA.tax'));
        self::assertSame(106000, self::at($levy, 'QI.tax'));
        self::assertSame(128000 + 106000 + 75000 + 5000, self::at($levy, 'total'));
        self::assertSame([600000, 400000], array_column($levy->data['lists']['tax.fr.2777.list'], 'amount'));

        $ifu = (new CapitalIncomeReturn($this->repositories(), $this->lineRepository()))->compute(TaxReturn::ofYear($this->book, 'fr.2561', 2027));
        self::assertSame(1000000, self::at($ifu, 'AY'));
        self::assertSame(128000, self::at($ifu, 'BP'));
        self::assertSame('BP 768,00', $ifu->data['lists']['tax.fr.2561.list'][0]['detail']);
        self::assertSame(2028, $ifu->form->wanted);
    }
}
