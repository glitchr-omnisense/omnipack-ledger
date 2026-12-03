# Changelog

## 3.1.0 - 2026-12-03

French company tax returns computed from the books (`Base\Ledger\Tax\France`), on the tax returns' seam of 3.0.

- The forms' engine, country-neutral: `Tax\FormEdition` (an official form's edition as data: tables of boxes, cells,
  formulas with a floor, the accounts feeding each cell, the latest edition standing for an unpublished one),
  `Tax\TaxReturnFigures` (a return's figures: computed, typed, worked out, in euros as the forms take them, frozen at
  the close), `Tax\AbstractTaxForm` (what such forms share: the close's snapshot, the amounts typed, the previous
  return a carried amount comes from) and one worksheet for them all (`templates/tax/`: worksheet, PDF).
- `config/charts/pcg.php`: the chart of a trading or services company at corporate tax (stocks, purchases, sales,
  payroll, 444, 44581, 44574, 457, 28x per category, provisions, 63511, 6712, 695); VAT codes `VS20`/`VS10` for services
  (VAT due on receipt, account 44574).
- A return's period follows the book's fiscal years: the return's page offers them and opens the last one ended by
  default (calendar years for a book without fiscal years); the VAT page of the simplified regime opens the last
  fiscal year ended. An obligation's code may name the part of the period (`TaxFormInterface::obligations()` as
  `code => part`, `TaxForms::partOf()`), which the deadline's button passes.
- `Tax\France\Form3310CA3`: the 2026 CA3 numbering (A1, B2, E2, 08, 09, 9B, T6, 16-32). `Report\VatReturn`'s `boxes`
  are numbered through it (they showed the older 01/03/05 and 13 for 2,1 %).
- `Tax\France\CorporateTaxInstalment` (`fr.2571`, « Relevé d'acompte 2571 », obligations `fr.is.instalment.1..4`, the
  part the instalment) on `Tax\France\Form2571`: A01/A02 from the reference year's 2065 (line 370, brought to twelve
  months; the year before the last for the first instalment), the 42 500 € threshold, A05 regularising the first
  instalment on the second, the 3 000 € dispense; typed the first year.
- `Tax\France\VatInstalment` (`fr.3514`, « Acompte de TVA (3514) », obligations `fr.vat.ca12.instalment.07|12`) on
  `Tax\France\Form3514` (the 2015 edition, the latest): line 01 is 55 % / 40 % of line 57 of the last annual return
  closed, line 02 its credit imputed (line 52); typed the first year; the 1 000 € dispense.
- `Tax\France\VatAnnualReturn` (`fr.3517-s`, « CERFA 3517-S (CA12E) », obligation `fr.vat.ca12`) on
  `Tax\France\Form3517S` (2026): the fiscal year's taxed operations by rate, exempt base, deductible VAT, line 24 from
  the previous return's line 51, line 30 from 44581, 57 the next instalments' base. VAT on services due on receipt:
  the VAT lines on 44574 count in the year their invoice is settled (the customer's line lettered with its payment,
  on the latest date of the lettered lines); those not settled at the closing are listed
  (`AbstractTaxForm::vatRows()`).
- `Tax\France\CorporateTaxReturn` (`fr.2065`, « CERFA 2065 et liasse 2033 », obligation `fr.2065`) on
  `Tax\France\Form2065` (cadre C, 2065 bis G and J) carrying `Tax\France\Form2033` (2033-A to G, 2026; boxes named by
  table and code, "B310", "E310"): the balance sheet at the closing, the income statement and the fiscal result
  (243, 324, 352-372), the fixed assets, depreciation and provisions' movements per category, the VAT (374, 378), the
  deficits carried from the previous return (982, 360, 870), the value added, the part taxed at 15 %; the fiscal
  adjustments, disposals, staff, holders and subsidiaries typed. The PCG mapping is ours: the worksheet says it is
  to be reviewed by an accountant.
- `Tax\France\CorporateTaxBalance` (`fr.2572`, « Relevé de solde 2572 », obligation `fr.is.balance`) on
  `Tax\France\Form2572` (2026): I-A01/I-A02 on the year's 2065 (closed, else computed from the books), II-D01 the
  year's closed 2571s (else 444's debits), the balance 01/11 or the excess 06/12; the credits typed.
- `Tax\France\VatPeriodicReturn` (`fr.3310-ca3`, « CERFA 3310-CA3 », obligations `fr.vat.ca3.quarterly|monthly`) on
  `Form3310CA3`: A1, B2, E2, the rates, 17, 19, 20 (the services' VAT on receipt), 22 from the previous CA3's 27 (the
  first after the simplified regime: the last CA12E's 51, not verified); applies to the normal regime and to the
  simplified one from 1 January 2027.
- The lists: `Tax\France\FeesReturn` (`fr.das2` on `FormDAS2`: fees, commissions, brokerage above 2 400 € a
  beneficiary), `Tax\France\CapitalIncomeLevy` (`fr.2777` on `Form2777`: the month's dividends, 12,8 % and the social
  levies), `Tax\France\CapitalIncomeReturn` (`fr.2561` on `Form2561`: the year's dividends by beneficiary).
- Migrations: none - the returns use `ledger_tax_return` (3.0); no column added.
- Deprecated, removed in 4.0: `Report\VatReturn`'s keys `boxes`, `ca12`, `form` and its `RATES`,
  `Enum\VatRegime::form()` and `lastPeriod()` (the French forms are `Tax\France`'s).

## 3.0.0 - 2026-12-03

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

## 2.0.1

- omnibridge/doctrine `^3.0|^4.0`. `BankLineRepository::movements()` gives each line's category as its value (a string, as its PHPDoc says), not the `TransactionCategory` case: the bank aggregator keys its totals by it.

## 2.0.0

omnibase/ledger: double-entry accounting for omnibase - books, a French chart of accounts, journals, parties and lettering, bank feeds through omnisense/omnibank, reconciliation with ranked suggestions, trial balance, general ledger, income statement, balance sheet and the FEC export - on omnisense/omnibase 7.0's agnostic repositories (the finder language) and its neutral lifecycle: the books' reports are findValuesBy() with aggregates and the last letter a sql() selection, each query written once and compiled by omnibridge/doctrine or omnibridge/eloquent; writes go through the unit of work.
