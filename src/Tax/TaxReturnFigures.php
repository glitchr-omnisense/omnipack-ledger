<?php

namespace Base\Ledger\Tax;

use Base\Ledger\Entity\TaxReturn;

/**
 * A return's figures as a form computes them (TaxFormInterface::compute() of the forms built on FormEdition),
 * every amount in cents (a "count" cell as it is):
 *
 * - $computed: cell => what the books, a previous return or the form's service give an input cell, the amounts typed
 *   over them being the return's own (TaxReturn::getOverrides()) - both kept, values() giving the one that stands
 *   and the formulas worked out from it;
 * - $sources: where each computed amount comes from (an account - a link to the general ledger -, a previous return);
 * - $notCarried: the accounts of the books the form carries nowhere, with their reason and amount;
 * - $notes and $warnings: what the worksheet says under the form (translation keys of the `ledger` domain and their
 *   parameters) - what is ours to be checked, what is not verified, what is missing;
 * - $data: what a form lists beside its boxes (the beneficiaries of a list return...);
 * - $periods: the other returns of the form a worksheet links to (a label => the page's parameters).
 *
 * In euros only when presented (euros()): each input cell rounded as the forms take them, the formulas worked out
 * from the rounded cells, as the online forms do. Frozen at the close (toSnapshot()), read back from it as long as
 * the return stays closed (fromSnapshot()).
 */
final class TaxReturnFigures
{
    /**
     * @param array<string, int>                                                                   $computed   cell => amount
     * @param array<string, list<array{label: string, account: ?string, amount: int}>>            $sources    cell => where it comes from
     * @param list<array{account: string, label: string, reason: string, amount: int}>             $notCarried
     * @param list<array{key: string, params?: array<string, mixed>}>                              $notes
     * @param list<array{key: string, params?: array<string, mixed>}>                              $warnings
     * @param array<string, mixed>                                                                 $data
     * @param array<string, array<string, int|string>>                                             $periods    label => the page's parameters
     */
    public function __construct(
        public readonly FormEdition $form,
        public readonly TaxReturn $return,
        public readonly array $computed = [],
        public readonly array $sources = [],
        public readonly array $notCarried = [],
        public readonly array $notes = [],
        public readonly array $warnings = [],
        public readonly array $data = [],
        public readonly array $periods = [],
    ) {
    }

    /** @return array<string, array<string, int>> box => column => amount typed, the form's input cells only */
    public function overrides(): array
    {
        $overrides = [];
        foreach ($this->return->getOverrides() as $box => $columns) {
            foreach ($columns as $column => $amount) {
                if ($this->form->isInput(FormEdition::cell((string) $box, (string) $column))) {
                    $overrides[(string) $box][(string) $column] = $amount;
                }
            }
        }

        return $overrides;
    }

    public function isOverridden(string $box, string $column = FormEdition::AMOUNT): bool
    {
        return isset($this->overrides()[$box][$column]);
    }

    /** What the books, a previous return or the service give a cell, before any amount typed (0 for a formula). */
    public function computedAmount(string $box, string $column = FormEdition::AMOUNT): int
    {
        return $this->computed[FormEdition::cell($box, $column)] ?? 0;
    }

    /** @return array<string, int> cell => amount, the amounts typed standing (unless $withOverrides is false), the formulas worked out */
    public function values(bool $withOverrides = true): array
    {
        $inputs = [];
        $overrides = $withOverrides ? $this->overrides() : [];
        foreach ($this->form->cells() as $cell => $definition) {
            if (FormEdition::FORMULA !== $definition['kind']) {
                $inputs[$cell] = $overrides[$definition['box']][$definition['column']] ?? $this->computed[$cell] ?? 0;
            }
        }

        return $this->form->evaluate($inputs);
    }

    /** The amount that stands in a cell. */
    public function amount(string $box, string $column = FormEdition::AMOUNT): int
    {
        return $this->values()[FormEdition::cell($box, $column)] ?? 0;
    }

    /** @return array<string, int> cell => whole euros (a count as it is): each input rounded, the formulas from the rounded cells */
    public function euros(): array
    {
        $inputs = [];
        foreach ($this->values() as $cell => $amount) {
            $definition = $this->form->cells()[$cell];
            if (FormEdition::FORMULA !== $definition['kind']) {
                $inputs[$cell] = 'eur' === $definition['unit'] ? self::toEuros($amount) : $amount;
            }
        }

        return $this->form->evaluate($inputs);
    }

    /** A formula as the worksheet prints it: « 16 - 11 - 12 - 22 », « 0,0625 × A01.base », « max(0, 19 - 26) ». */
    public function formula(string $box, string $column = FormEdition::AMOUNT): string
    {
        $definition = $this->form->cells()[FormEdition::cell($box, $column)] ?? null;
        if (null === $definition || FormEdition::FORMULA !== $definition['kind']) {
            return '';
        }
        $text = '';
        foreach ($definition['formula'] as $term => $coefficient) {
            $sign = $coefficient < 0 ? '-' : '+';
            $abs = abs($coefficient);
            $term = 1 == $abs ? (string) $term : rtrim(rtrim(number_format($abs * 100, 4, ',', ''), '0'), ',').' % × '.$term;
            $text .= ('' === $text ? ('-' === $sign ? '- ' : '') : ' '.$sign.' ').$term;
        }

        return null === $definition['floor'] ? $text : sprintf('max(%d, %s)', $definition['floor'], $text);
    }

    /** The table => box => line of the form, each line with its cells' code, kind and formula text: what the templates walk. */
    public function rows(): array
    {
        $rows = [];
        foreach ($this->form->tables() as $table => $lines) {
            foreach ($lines as $box => $line) {
                $cells = [];
                foreach ($line['columns'] as $column) {
                    $cell = FormEdition::cell($box, $column);
                    $definition = $this->form->cells()[$cell];
                    $cells[$column] = [
                        'cell' => $cell, 'code' => $definition['code'], 'kind' => $definition['kind'], 'unit' => $definition['unit'],
                        'formula' => $this->formula($box, $column), 'prefixes' => $this->form->prefixesOf($cell),
                        'sources' => $this->sources[$cell] ?? [], 'overridden' => $this->isOverridden($box, $column),
                        'computed' => $this->computed[$cell] ?? 0,
                    ];
                }
                $rows[$table][$box] = $line + ['cells' => $cells];
            }
        }

        return $rows;
    }

    /** @return list<string> the columns the form uses, in order of first use */
    public function columns(): array
    {
        $columns = [];
        foreach ($this->form->lines() as $line) {
            foreach ($line['columns'] as $column) {
                $columns[$column] = true;
            }
        }

        return array_keys($columns);
    }

    public function isClosed(): bool
    {
        return $this->return->isClosed();
    }

    public function isExact(): bool
    {
        return $this->form->isExact();
    }

    /**
     * What the close freezes: the edition, the computed cells, their sources, the notes, the data - and the values
     * and euros that stand then, which the next returns carry (a credit, a base).
     *
     * @return array<string, mixed>
     */
    public function toSnapshot(): array
    {
        return [
            'edition' => $this->form->edition, 'computed' => $this->computed, 'sources' => $this->sources,
            'notCarried' => $this->notCarried, 'notes' => $this->notes, 'warnings' => $this->warnings, 'data' => $this->data,
            'values' => $this->values(), 'euros' => $this->euros(),
        ];
    }

    /** The figures a closed return froze (its amounts typed being the return's own). */
    public static function fromSnapshot(FormEdition $form, TaxReturn $return, array $snapshot, array $periods = []): self
    {
        return new self($form, $return, $snapshot['computed'] ?? [], $snapshot['sources'] ?? [], $snapshot['notCarried'] ?? [], $snapshot['notes'] ?? [], $snapshot['warnings'] ?? [], $snapshot['data'] ?? [], $periods);
    }

    /** Cents to whole euros, half away from zero, as the forms take them. */
    public static function toEuros(int $cents): int
    {
        return (int) round($cents / 100, 0, \PHP_ROUND_HALF_UP);
    }
}
