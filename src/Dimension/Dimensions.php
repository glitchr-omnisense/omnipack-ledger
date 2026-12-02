<?php

namespace Base\Ledger\Dimension;

use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\EntryLineDimension;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * The labels of an axis's values, from the labelers that know the axis
 * (DimensionLabelerInterface); a value nobody names is its own label. What
 * may be chosen in a book, from the labelers that offer choices
 * (DimensionChoicesInterface).
 */
class Dimensions
{
    /** @var array<string, array<string, array<string, string|array<string, string>>>> a book's choices, once per request */
    private array $choices = [];

    /** @param iterable<DimensionLabelerInterface> $labelers */
    public function __construct(#[AutowireIterator(DimensionLabelerInterface::TAG)] private readonly iterable $labelers = [])
    {
    }

    /**
     * @param list<string|null> $values
     *
     * @return array<string, string> value => label (null values left out)
     */
    public function labels(string $axis, array $values): array
    {
        $values = array_values(array_unique(array_filter(array_map(fn ($value) => null === $value ? null : (string) $value, $values), fn ($value) => null !== $value)));
        $labels = array_combine($values, $values) ?: [];
        foreach ($this->labelers as $labeler) {
            if ($labeler->supports($axis)) {
                foreach ($labeler->labels($axis, $values) as $value => $label) {
                    if (isset($labels[(string) $value])) {
                        $labels[(string) $value] = $label;
                    }
                }
            }
        }

        return $labels;
    }

    public function label(string $axis, string $value): string
    {
        return $this->labels($axis, [$value])[$value] ?? $value;
    }

    /**
     * What may be chosen in $book, per axis, from the labelers that offer
     * choices (DimensionChoicesInterface): value => label, or group label =>
     * [value => label]. Empty when none does - the bank review then offers
     * no dimension.
     *
     * @return array<string, array<string, string|array<string, string>>>
     */
    public function choices(Book $book): array
    {
        $key = null === $book->getId() ? 'o'.spl_object_id($book) : 'b'.$book->getId();
        if (isset($this->choices[$key])) {
            return $this->choices[$key];
        }
        $choices = [];
        foreach ($this->labelers as $labeler) {
            if (!$labeler instanceof DimensionChoicesInterface) {
                continue;
            }
            foreach ($labeler->choices($book) as $axis => $values) {
                if ([] !== $values) {
                    $axis = EntryLineDimension::axis((string) $axis);
                    $choices[$axis] = array_replace($choices[$axis] ?? [], $values);
                }
            }
        }

        return $this->choices[$key] = $choices;
    }

    /**
     * Keeps of $dimensions (axis => value, as a form sends them) the axes
     * and values offered in $book; an empty value (« — ») is left out.
     *
     * @param array<mixed> $dimensions
     *
     * @return array<string, string> axis => value
     */
    public function chosen(Book $book, array $dimensions): array
    {
        $kept = [];
        foreach ($this->choices($book) as $axis => $choices) {
            $value = $dimensions[$axis] ?? null;
            if (!\is_scalar($value) || '' === trim((string) $value)) {
                continue;
            }
            foreach ($choices as $offered => $label) {
                if (\is_array($label) ? \array_key_exists((string) $value, $label) : (string) $offered === (string) $value) {
                    $kept[$axis] = (string) $value;
                    break;
                }
            }
        }

        return $kept;
    }
}
