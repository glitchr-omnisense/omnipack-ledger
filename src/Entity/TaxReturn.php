<?php

namespace Base\Ledger\Entity;

use Base\Mapping as ORM;

/**
 * A book's return on an official form for a period: what the books alone do not say, kept between two visits -
 * the amounts typed over a computed box ($overrides: box => column => cents, the columns being the form's own) -
 * and, once closed, the data the form freezes then ($snapshot, Tax\TaxFormInterface::snapshot(): the figures or
 * the facts they rest on, such as the holders of the shares on the last day), so what was filed does not move
 * when the books or the records change afterwards. Reopened, nothing is frozen any more.
 *
 * $form is the key of a Tax\TaxFormInterface ("<country>.<form>": the country is its prefix). The period is
 * $startsOn → $endsOn (a calendar year, a fiscal year, a quarter...) and $part tells apart the returns of one form
 * over the same period (an instalment "2", a month "07"; none: ''). One return per book, form, start and part.
 */
#[ORM\Entity]
#[ORM\Table(name: 'ledger_tax_return')]
#[ORM\UniqueConstraint(name: 'ledger_tax_return_period', fields: ['book', 'form', 'startsOn', 'part'])]
class TaxReturn
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Book::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Book $book;

    /** The form's key (Tax\TaxFormInterface::key()). */
    #[ORM\Column(length: 32)]
    private string $form;

    #[ORM\Column(name: 'starts_on', type: 'date_immutable')]
    private \DateTimeImmutable $startsOn;

    #[ORM\Column(name: 'ends_on', type: 'date_immutable')]
    private \DateTimeImmutable $endsOn;

    /** Which of the form's returns over the period ('' when the form has one per period). */
    #[ORM\Column(length: 16, options: ['default' => ''])]
    private string $part = '';

    /** @var array<string, array<string, int>> box => column => cents */
    #[ORM\Column(type: 'json')]
    private array $overrides = [];

    /** @var array<string, mixed>|null what the form froze at the close */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $snapshot = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    public function __construct(Book $book, string $form, \DateTimeImmutable $startsOn, \DateTimeImmutable $endsOn, ?string $part = null)
    {
        if ($endsOn < $startsOn) {
            throw new \InvalidArgumentException('A return\'s period ends after it starts.');
        }
        $this->book = $book;
        $this->form = $form;
        $this->startsOn = $startsOn->setTime(0, 0);
        $this->endsOn = $endsOn->setTime(0, 0);
        $this->part = (string) $part;
    }

    /** The return of a calendar year, unsaved (1 January → 31 December). */
    public static function ofYear(Book $book, string $form, int $year, ?string $part = null): self
    {
        return new self($book, $form, new \DateTimeImmutable(sprintf('%04d-01-01', $year)), new \DateTimeImmutable(sprintf('%04d-12-31', $year)), $part);
    }

    public function __toString(): string { return $this->form.' '.$this->getPeriodLabel(); }
    public function getId(): ?int { return $this->id; }
    public function getBook(): Book { return $this->book; }
    public function getForm(): string { return $this->form; }
    public function getStartsOn(): \DateTimeImmutable { return $this->startsOn; }
    public function getEndsOn(): \DateTimeImmutable { return $this->endsOn; }
    public function getPart(): ?string { return '' === $this->part ? null : $this->part; }

    /** The year the period closes in: the year of the income for a calendar year. */
    public function getYear(): int { return (int) $this->endsOn->format('Y'); }

    /** Whether the period is a calendar year, 1 January → 31 December. */
    public function isCalendarYear(): bool
    {
        return $this->startsOn->format('m-d') === '01-01' && $this->endsOn->format('m-d') === '12-31' && $this->startsOn->format('Y') === $this->endsOn->format('Y');
    }

    /** "2026", or "2026-09-01/2027-08-31" (its part after a space). */
    public function getPeriodLabel(): string
    {
        $period = $this->isCalendarYear() ? $this->endsOn->format('Y') : $this->startsOn->format('Y-m-d').'/'.$this->endsOn->format('Y-m-d');

        return null === $this->getPart() ? $period : $period.' '.$this->part;
    }

    /** The country of its form: the key's prefix ("FR"). */
    public function getCountry(): string { return strtoupper(strstr($this->form, '.', true) ?: $this->form); }

    /** @return array<string, array<string, int>> box => column => cents */
    public function getOverrides(): array { return $this->overrides; }

    /** @param array<string, array<string, int|string|null>> $overrides box => column => cents, a null or missing cell taken off */
    public function setOverrides(array $overrides): self
    {
        $kept = [];
        foreach ($overrides as $box => $columns) {
            foreach ((array) $columns as $column => $amount) {
                if (null !== $amount && '' !== $amount) {
                    $kept[(string) $box][(string) $column] = (int) $amount;
                }
            }
        }
        ksort($kept, \SORT_NATURAL);
        $this->overrides = $kept;

        return $this;
    }

    public function getOverride(string $box, string $column): ?int
    {
        return $this->overrides[$box][$column] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function getSnapshot(): ?array { return $this->snapshot; }
    public function getClosedAt(): ?\DateTimeImmutable { return $this->closedAt; }
    public function isClosed(): bool { return null !== $this->closedAt; }

    /**
     * Closed: what the form freezes (TaxFormInterface::snapshot()) is kept as it is on that day.
     *
     * @param array<string, mixed> $snapshot
     */
    public function close(array $snapshot, ?\DateTimeImmutable $at = null): self
    {
        $this->snapshot = $snapshot;
        $this->closedAt = $at ?? new \DateTimeImmutable();

        return $this;
    }

    /** Open again: the form computes everything afresh. */
    public function reopen(): self
    {
        $this->snapshot = null;
        $this->closedAt = null;

        return $this;
    }
}
