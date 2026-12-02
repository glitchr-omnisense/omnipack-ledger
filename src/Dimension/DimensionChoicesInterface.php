<?php

namespace Base\Ledger\Dimension;

use Base\Ledger\Entity\Book;

/**
 * A labeler that also says which values of its axes may be chosen in a
 * book: the bank review then offers them (« — » by default) when a line is
 * categorized, split or made a rule, and the line's dimension can be
 * changed afterwards. Tagged as every labeler is (it is one): implementing
 * it is all a neighbour package does.
 */
interface DimensionChoicesInterface extends DimensionLabelerInterface
{
    /**
     * The values someone may pick in $book, per axis: value => label, or
     * grouped - group label => [value => label]. An axis with no values is
     * left out (nothing is offered for it).
     *
     * @return array<string, array<string, string|array<string, string>>> axis => choices
     */
    public function choices(Book $book): array;
}
