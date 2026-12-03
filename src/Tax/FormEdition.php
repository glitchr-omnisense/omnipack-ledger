<?php

namespace Base\Ledger\Tax;

/**
 * An official form as published for one edition (a year's version of it), as pure data: its tables of boxes in the
 * form's order, each box's columns, what fills each cell, the formulas between them, and which accounts of the
 * books feed which cell. A country's form extends it and gives its editions (editions()); the latest edition known
 * stands for a year whose own is not published yet (isExact() false: the worksheet says so).
 *
 * A box is a line of the form ("16", "I-A01", "010"); its cells are its columns ("amount" when it has one, "base"
 * and "tax", "gross" and "depreciation"...). A cell is named "<box>" for the amount column, "<box>.<column>"
 * otherwise. What fills a cell (its kind):
 *
 * - BOOKS: an amount the books give (the accounts mapped to it, or the form's service), which can be typed over;
 * - CARRIED: an amount of a previous return (the form's service finds it in the return it closed), typed otherwise;
 * - TYPED: what the books cannot know, typed (0 until then);
 * - FORMULA: worked out from other cells - terms (cell => coefficient: 1, -1, a rate such as 0.0625), and a floor
 *   (max(floor, sum)), never typed.
 *
 * Line definition keys (editions()): columns (list, or "a,b"; default "amount"), kind (default BOOKS), formula (the
 * terms of a one-column box) or formulas (column => terms), floor (default none), side ("debit": debit minus credit,
 * the default; "credit": credit minus debit; or column => side), unit ("eur", the default, in cents; "count": a
 * number as it is), codes (column => the code printed in that cell when it is not the box's), note (a translation
 * key shown under the line), key (its label's translation key when not "<labels()>.<box>").
 */
abstract class FormEdition
{
    public const BOOKS = 'books';
    public const CARRIED = 'carried';
    public const TYPED = 'typed';
    public const FORMULA = 'formula';

    public const AMOUNT = 'amount';

    /** @var array<string, array<string, mixed>>|null cell => definition, built once */
    private ?array $cells = null;

    final public function __construct(public readonly int $edition, public readonly int $wanted)
    {
    }

    /**
     * Per edition: code (the form's number), registration (its registration number, as the administration prints it; null when none is), tables
     * (table => box => line definition), accounts (account prefix => the cell it feeds, or the reason it is not
     * carried: a word with no box of that name), filing (a translation key: how it is filed).
     *
     * @return array<int, array{code: string, registration?: ?string, tables: array<string, array<string, array<string, mixed>>>, accounts?: array<string, string>, filing?: string}>
     */
    abstract protected static function editions(): array;

    /** The prefix of its translation keys (domain `ledger`): "<prefix>.<box>" a box's label, "<prefix>.table.<table>" a table's title. */
    abstract public function labels(): string;

    /** The form of the edition wanted (the year it is filed in): its own when known, else the latest known before it, else the first. */
    public static function of(int $wanted): static
    {
        $known = static::known();
        $edition = \in_array($wanted, $known, true) ? $wanted : (max(array_filter($known, static fn (int $e) => $e <= $wanted) ?: [min($known)]));

        return new static($edition, $wanted);
    }

    /** @return list<int> the editions this class knows */
    public static function known(): array
    {
        return array_keys(static::editions());
    }

    /** Whether the edition wanted is the one used (false: another stands in for it). */
    public function isExact(): bool
    {
        return $this->edition === $this->wanted;
    }

    public function code(): string
    {
        return $this->definition()['code'];
    }

    public function registration(): ?string
    {
        return $this->definition()['registration'] ?? null;
    }

    /** How it is filed: a translation key, null when the worksheet says nothing. */
    public function filing(): ?string
    {
        return $this->definition()['filing'] ?? null;
    }

    /**
     * @return array<string, array<string, array{box: string, table: string, key: string, columns: list<string>, codes: array<string, string>, unit: string, kind: string, note: ?string}>> table => box => line
     */
    public function tables(): array
    {
        $tables = [];
        foreach ($this->definition()['tables'] as $table => $lines) {
            foreach ($lines as $box => $line) {
                $box = (string) $box;
                $columns = $line['columns'] ?? [self::AMOUNT];
                $columns = \is_string($columns) ? explode(',', $columns) : $columns;
                $tables[(string) $table][$box] = [
                    'box' => $box, 'table' => (string) $table, 'key' => $line['key'] ?? $this->labels().'.'.$box,
                    'columns' => array_values($columns), 'codes' => $line['codes'] ?? [], 'unit' => $line['unit'] ?? 'eur',
                    'kind' => isset($line['formula']) ? self::FORMULA : ($line['kind'] ?? self::BOOKS), 'note' => $line['note'] ?? null,
                ];
            }
        }

        return $tables;
    }

    /** @return array<string, array<string, mixed>> box => line, every table's */
    public function lines(): array
    {
        return array_merge(...array_values($this->tables()) ?: [[]]);
    }

    public function hasBox(string $box): bool
    {
        return isset($this->lines()[$box]);
    }

    /** A cell's name: "<box>" for the amount column, "<box>.<column>" otherwise. */
    public static function cell(string $box, string $column = self::AMOUNT): string
    {
        return self::AMOUNT === $column ? $box : $box.'.'.$column;
    }

    /** @return array{0: string, 1: string} [box, column] of a cell's name */
    public static function split(string $cell): array
    {
        $at = strrpos($cell, '.');

        return false === $at ? [$cell, self::AMOUNT] : [substr($cell, 0, $at), substr($cell, $at + 1)];
    }

    /**
     * @return array<string, array{box: string, column: string, kind: string, formula: array<string, int|float>, floor: ?int, side: string, unit: string, code: string}> cell => definition, in the form's order
     */
    public function cells(): array
    {
        if (null !== $this->cells) {
            return $this->cells;
        }
        $cells = [];
        foreach ($this->definition()['tables'] as $lines) {
            foreach ($lines as $box => $line) {
                $box = (string) $box;
                $columns = $line['columns'] ?? [self::AMOUNT];
                foreach (\is_string($columns) ? explode(',', $columns) : $columns as $column) {
                    $formula = isset($line['formula']) && [self::AMOUNT] === (array) ($line['columns'] ?? [self::AMOUNT]) ? $line['formula'] : ($line['formulas'][$column] ?? null);
                    $floor = \is_array($line['floor'] ?? null) ? ($line['floor'][$column] ?? null) : ($line['floor'] ?? null);
                    $side = \is_array($line['side'] ?? null) ? ($line['side'][$column] ?? 'debit') : ($line['side'] ?? 'debit');
                    $cells[self::cell($box, $column)] = [
                        'box' => $box, 'column' => $column,
                        'kind' => null !== $formula ? self::FORMULA : ($line['kind'] ?? self::BOOKS),
                        'formula' => $formula ?? [], 'floor' => $floor, 'side' => $side, 'unit' => $line['unit'] ?? 'eur',
                        'code' => (string) ($line['codes'][$column] ?? $box),
                    ];
                }
            }
        }

        return $this->cells = $cells;
    }

    /** Whether a cell holds an amount of its own (the books', a previous return's or typed), not a formula. */
    public function isInput(string $cell): bool
    {
        $kind = $this->cells()[$cell]['kind'] ?? null;

        return null !== $kind && self::FORMULA !== $kind;
    }

    /**
     * Every cell: the input cells as given (0 when absent), the formulas worked out (rounded half up to the unit
     * of the inputs: cents from cents, euros from euros), in the form's order.
     *
     * @param array<string, int> $inputs cell => amount
     *
     * @return array<string, int> cell => amount
     */
    public function evaluate(array $inputs): array
    {
        $cells = $this->cells();
        $values = [];
        $resolve = function (string $cell, array $path = []) use (&$resolve, &$values, $cells, $inputs): int {
            if (isset($values[$cell])) {
                return $values[$cell];
            }
            $definition = $cells[$cell] ?? null;
            if (null === $definition) {
                return 0;
            }
            if (self::FORMULA !== $definition['kind']) {
                return $values[$cell] = (int) ($inputs[$cell] ?? 0);
            }
            if (isset($path[$cell])) {
                throw new \LogicException(sprintf('The formula of %s refers to itself.', $cell));
            }
            $sum = 0.0;
            foreach ($definition['formula'] as $term => $coefficient) {
                $sum += $coefficient * $resolve((string) $term, $path + [$cell => true]);
            }
            $value = (int) round($sum, 0, \PHP_ROUND_HALF_UP);

            return $values[$cell] = null === $definition['floor'] ? $value : max($definition['floor'], $value);
        };
        $ordered = [];
        foreach (array_keys($cells) as $cell) {
            $ordered[$cell] = $resolve($cell);
        }

        return $ordered;
    }

    /** @return array<string, string> account prefix => cell or reason */
    public function accounts(): array
    {
        $accounts = [];
        foreach ($this->definition()['accounts'] ?? [] as $prefix => $target) {
            $accounts[(string) $prefix] = (string) $target;
        }

        return $accounts;
    }

    /** @return list<string> the account prefixes feeding a cell */
    public function prefixesOf(string $cell): array
    {
        return array_map('strval', array_keys(array_filter($this->accounts(), static fn (string $target) => $target === $cell)));
    }

    /**
     * What an account is to the form: the cell it feeds, or why it is not carried - the longest prefix the mapping
     * knows decides; an account it does not know: neither (null, null).
     *
     * @return array{cell: ?string, reason: ?string, prefix: ?string}
     */
    public function treatmentOf(string $account): array
    {
        $account = preg_replace('/\D/', '', $account) ?? '';
        $best = null;
        foreach (array_keys($this->accounts()) as $prefix) {
            if (str_starts_with($account, $prefix) && (null === $best || \strlen($prefix) > \strlen($best))) {
                $best = $prefix;
            }
        }
        if (null === $best) {
            return ['cell' => null, 'reason' => null, 'prefix' => null];
        }
        $target = $this->accounts()[$best];

        return isset($this->cells()[$target]) ? ['cell' => $target, 'reason' => null, 'prefix' => $best] : ['cell' => null, 'reason' => $target, 'prefix' => $best];
    }

    /**
     * What is wrong with the edition's data: a formula naming a cell the form has not, an account mapped to a
     * formula, a formula that loops. Empty when sound (the tests ask it of every edition).
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];
        $cells = $this->cells();
        foreach ($cells as $cell => $definition) {
            foreach (array_keys($definition['formula']) as $term) {
                if (!isset($cells[(string) $term])) {
                    $problems[] = sprintf('%s refers to %s, unknown', $cell, $term);
                }
            }
        }
        foreach ($this->accounts() as $prefix => $target) {
            if (isset($cells[$target]) && self::FORMULA === $cells[$target]['kind']) {
                $problems[] = sprintf('%s feeds the formula %s', $prefix, $target);
            }
            if (!preg_match('/^\d+$/', $prefix)) {
                $problems[] = sprintf('%s is no account prefix', $prefix);
            }
        }
        try {
            $this->evaluate([]);
        } catch (\LogicException $e) {
            $problems[] = $e->getMessage();
        }

        return $problems;
    }

    /** @return array<string, mixed> */
    private function definition(): array
    {
        return static::editions()[$this->edition];
    }
}
