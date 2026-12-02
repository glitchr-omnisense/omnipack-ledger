<?php

namespace Tests\Base\Ledger\Tax;

use Base\Ledger\Entity\Book;
use Base\Ledger\Entity\TaxReturn;
use Base\Ledger\Tax\TaxFormInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/** A form of a made-up country, "xx.annual": the books named "XX ..." file it; its owners are known by a table. */
final class FakeForm implements TaxFormInterface
{
    /** @param array<int, string> $sirens book id => its owner's SIREN */
    public function __construct(private readonly string $key = 'xx.annual', private readonly array $sirens = [])
    {
    }

    public function key(): string { return $this->key; }
    public function obligations(): array { return ['xx.'.substr($this->key, 3)]; }
    public function appliesTo(Book $book): bool { return str_starts_with($book->getName(), 'XX'); }
    public function sirenOf(Book $book): ?string { return $this->sirens[(int) $book->getId()] ?? null; }
    public function documentName(): TranslatableInterface { return new TranslatableMessage('form.'.$this->key, [], 'test'); }
    public function compute(TaxReturn $return): object { return (object) ['year' => $return->getYear(), 'overrides' => $return->getOverrides(), 'snapshot' => $return->getSnapshot()]; }
    public function overrides(TaxReturn $return, array $posted): array { return array_map(static fn (array $columns) => array_map('intval', $columns), array_filter($posted, 'is_array')); }
    public function snapshot(TaxReturn $return): array { return ['frozen' => $return->getYear()]; }
    public function templates(): array { return ['worksheet' => '@Test/worksheet.html.twig', 'pdf' => '@Test/pdf.html.twig']; }
    public function sections(): array { return [['fragment' => 'parts', 'label' => new TranslatableMessage('form.parts', [], 'test'), 'icon' => 'fa-solid fa-user-group']]; }
}
