# Changelog

## Unreleased

An analytic dimension can be chosen in the bank review, generically: the ledger offers what the labelers offer.

- `Base\Ledger\Dimension\DimensionChoicesInterface` (extends `DimensionLabelerInterface`, tagged the same way):
  `choices(Book $book): array` - axis => [value => label], or axis => [group => [value => label]].
  `Dimensions::choices(Book)` merges them, `Dimensions::chosen(Book, array $input)` keeps of a form only the axes and
  values offered.
- `Reconciliation\Part` takes `dimensions` (axis => value): the Reconciler posts them on the part's lines (its VAT line
  too), never on the bank account's. `Desk::categorize(..., array $dimensions = [])`, `Desk::split()`'s parts take
  `dimensions`, `Desk::ruleFrom(..., array $dimensions = [])`. Undo reverses them with the entry.
- `ReconciliationRule::getDimensions()`/`setDimensions()`: a nullable JSON column `dimensions` on
  `ledger_reconciliation_rule` (a migration in the site), posted on every line the rule files but the bank's.
- `Desk::addDimension(BankLine, string $axis, string $value): int`: an axis given to a reconciled line without
  undoing it (its entry is validated: a value it has is never changed).
- The front office (`BankReviewController`, its templates and `review.js`): with choices offered, a select per axis
  (« — » by default) in the category picker, in each part of the split and on the rules page; the reconciled rows show
  the value and a « + <axis> » button when it has none (`POST /comptabilite/lines/{id}/dimension`,
  `ledger_front_review_dimension`); the category's answer offers the rule with its `dimensions`. Without any labeler
  offering choices, the pages and the JSON answers are unchanged.

Tax returns, country-neutral: an official return's boxes for a period computed from a book, typed over box by box,
frozen when filed, reached from its deadline ([Tax returns](docs/usage-tax-returns.md)). The ledger ships no form:
each country's (or a package's, such as omnipack/estate's rental income return) implements the seam.

- `Base\Ledger\Tax\TaxFormInterface` (tag `ledger.tax_form`, autoconfigured): `key()`, `obligations()`,
  `appliesTo(Book)`, `sirenOf(Book)`, `documentName(): TranslatableInterface`, `compute(TaxReturn): object`,
  `overrides(TaxReturn, array)`, `snapshot(TaxReturn)`, `templates()`, `sections()`. `Base\Ledger\Tax\TaxForms`:
  `forBook(Book)`, `byKey()`, `forObligation()`.
- `Entity\TaxReturn` (table `ledger_tax_return`: book, form, starts_on, ends_on, part, overrides, snapshot, closedAt;
  unique book + form + starts_on + part; `TaxReturn::ofYear()`). A migration in the site.
- The pages, single-action `#[CrudAction]` classes on the books' CRUD (« Déclarations fiscales », `LEDGER_MANAGE`):
  `Controller\Admin\Book\TaxReturn` (the form's worksheet, `?form=&year=` or `&from=&to=`, `&part=`,
  `&format=pdf` through dompdf when installed), `AdjustTaxReturn` (the amounts typed), `CloseTaxReturn` (close and
  reopen).
- `Tax\TaxDeadlineDocuments`: with omnipack/company (suggested; loaded only when it is installed), the deadline
  whose obligation a form answers gets its buttons - the return of the key's period on the book of the deadline's
  SIREN, then the worksheet's sections.
- `omnipack/admin` `^2.2` (`#[CrudAction]` classes); `omnipack/company` and `dompdf/dompdf` suggested. The tests'
  bootstrap reads the omnipack/* packages beside the checkout as it does the omnibase/* ones.

## 3.0.0

Doctrine is the site's choice: the bundle requires no Doctrine package and runs on omnibridge/eloquent as on
omnibridge/doctrine (omnisense/omnibase 7.2, omnibridge/symfony 3.2).

- `doctrine/orm`, `doctrine/doctrine-bundle` and `symfony/doctrine-bridge` (which nothing used) leave `require`; they
  stay in `require-dev` for the Doctrine half of the suite. A site on Doctrine requires them itself, with
  `omnibridge/doctrine`; one on Eloquent requires `omnibridge/eloquent`. `doctrine/collections` (the entities'
  collections, no ORM) is required; `omnisense/omnibase` `^7.2`, `omnibridge/symfony` `^3.2`.
- The suppliers' invoices and the accounting exports (`src/Omnibill/Entity`, with omnisense/omnibill) are declared
  through `base.entity_folders` in place of a Doctrine mapping of their own (its alias `LedgerOmnibill` with it): their
  tables exist on either persistence.
- Tested without Doctrine: `tests/WithoutDoctrineTest` boots the bundle on `Base\Testing\PackageKernel`, Doctrine's
  namespaces absent, makes the schema with `omnibridge:schema:create` and writes and reads a book.

## 2.0.1

- omnibridge/doctrine `^3.0|^4.0`. `BankLineRepository::movements()` gives each line's category as its value (a string, as its PHPDoc says), not the `TransactionCategory` case: the bank aggregator keys its totals by it.

## 2.0.0

omnibase/ledger: double-entry accounting for omnibase - books, a French chart of accounts, journals, parties and lettering, bank feeds through omnisense/omnibank, reconciliation with ranked suggestions, trial balance, general ledger, income statement, balance sheet and the FEC export - on omnisense/omnibase 7.0's agnostic repositories (the finder language) and its neutral lifecycle: the books' reports are findValuesBy() with aggregates and the last letter a sql() selection, each query written once and compiled by omnibridge/doctrine or omnibridge/eloquent; writes go through the unit of work.
