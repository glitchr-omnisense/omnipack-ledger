<?php

namespace Tests\Base\Ledger\Dimension;

use Base\Ledger\Dimension\DimensionChoicesInterface;
use Base\Ledger\Dimension\DimensionLabelerInterface;
use Base\Ledger\Dimension\Dimensions;
use Base\Ledger\Entity\Book;
use PHPUnit\Framework\TestCase;

/**
 * What the bank review offers per axis: the choices of the labelers that
 * offer some, grouped or not; nothing when none does; and what a form
 * sends kept only when it is one of them.
 */
class DimensionChoicesTest extends TestCase
{
    public function testNoLabelerOfferingChoicesOffersNothing(): void
    {
        $dimensions = new Dimensions([new class implements DimensionLabelerInterface {
            public function supports(string $axis): bool { return 'unit' === $axis; }
            public function labels(string $axis, array $values): array { return []; }
        }]);
        $book = new Book('Livre');

        self::assertSame([], $dimensions->choices($book));
        self::assertSame([], $dimensions->chosen($book, ['unit' => '3']), 'an axis nobody offers is not taken from a form');
    }

    public function testTheChoicesOfABookAndWhatIsKeptOfAForm(): void
    {
        $dimensions = new Dimensions([self::buildings()]);
        $book = new Book('Livre');

        self::assertSame(['building' => ['Strasbourg' => ['4' => '12 rue des Lilas', '7' => '3 quai Sud'], '9' => 'Hangar']], $dimensions->choices($book));
        self::assertSame(['building' => '7'], $dimensions->chosen($book, ['building' => '7', 'unit' => '3']));
        self::assertSame(['building' => '9'], $dimensions->chosen($book, ['building' => 9]));
        self::assertSame([], $dimensions->chosen($book, ['building' => '']), '« — »');
        self::assertSame([], $dimensions->chosen($book, ['building' => '5']), 'not one of the book\'s');
        self::assertSame([], $dimensions->chosen($book, ['building' => ['4']]));
        self::assertSame('12 rue des Lilas', $dimensions->label('building', '4'), 'a choices labeler names its values too');
    }

    private static function buildings(): DimensionChoicesInterface
    {
        return new class implements DimensionChoicesInterface {
            private const NAMES = ['4' => '12 rue des Lilas', '7' => '3 quai Sud', '9' => 'Hangar'];

            public function supports(string $axis): bool { return 'building' === $axis; }

            public function labels(string $axis, array $values): array
            {
                return array_intersect_key(self::NAMES, array_flip($values));
            }

            public function choices(Book $book): array
            {
                return ['building' => ['Strasbourg' => ['4' => self::NAMES['4'], '7' => self::NAMES['7']], '9' => self::NAMES['9']], 'empty' => []];
            }
        };
    }
}
