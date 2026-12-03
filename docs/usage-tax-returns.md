---
title: Tax returns
order: 36
---

# Tax returns

An official return's boxes for a period, computed from a book, adjustable box by box, frozen when filed and reached
from its deadline. The ledger carries the concept and its pages; it knows no country: each form - its boxes, its
formulas, the accounts feeding them, its millésimes - is a service implementing `Base\Ledger\Tax\TaxFormInterface`,
in a `Tax\<Country>` namespace or in the package that knows what the form needs (omnipack/estate's rental income
return of a property company).

## The seam

`Base\Ledger\Tax\TaxFormInterface` (tag `ledger.tax_form`, autoconfigured):

| Method | |
|---|---|
| `key(): string` | `"<country>.<form>"`, what `TaxReturn::$form` holds; the country is its prefix |
| `obligations(): list<string>` | the codes of the register's obligations it is filed for (omnistate's, as omnipack/company's deadlines carry them in `"<register>\|<code>\|<period>"`) |
| `appliesTo(Book): bool` | whether the book's owner files it (its country, its kind of company) |
| `sirenOf(Book): ?string` | the owner's registration number when the book does not carry it (`Book::$siren`) |
| `documentName(): TranslatableInterface` | the name of its document: the buttons, the flashes |
| `compute(TaxReturn): object` | the figures its templates read, with the amounts typed and what the close froze |
| `overrides(TaxReturn, array $posted): array` | the amounts typed as the worksheet posts them, kept to its boxes, in cents (box => column => cents) |
| `snapshot(TaxReturn): array` | what the close freezes |
| `templates(): array{worksheet, pdf}` | the templates drawing the figures |
| `sections(): list<array{fragment, label, icon}>` | parts of the worksheet a deadline links to on their own |

`Base\Ledger\Tax\TaxForms`: `forBook(Book)` (the forms the book files, none for a country without any - no button,
a 404), `byKey(string)`, `forObligation(string $code)`.

## The return

`Base\Ledger\Entity\TaxReturn`, table `ledger_tax_return`:

| Column | |
|---|---|
| `book_id` | the book (cascade) |
| `form` | the form's key (32) |
| `starts_on`, `ends_on` | the period: a calendar year (`TaxReturn::ofYear()`), a fiscal year, a quarter |
| `part` | which of the form's returns over the period (an instalment "2", a month "07"), `''` when it has one |
| `overrides` | JSON, box => column => cents |
| `snapshot` | JSON, nullable: what the form froze at the close |
| `closedAt` | nullable |

Unique `ledger_tax_return_period (book_id, form, starts_on, part)`. A return is saved the first time an amount is
typed or it is closed; until then the pages compute a new one. The migration is the site's.

## The pages

Single-action `#[CrudAction]` classes on the books' CRUD (`BookCrudController`, « Déclarations fiscales » on a book
whose owner files a form), `LEDGER_MANAGE` (`ROLE_ADMIN` by default):

| Action | Path | |
|---|---|---|
| `taxReturn` | `/admin/books/{id}/tax-return` (GET; `?form=&year=` or `&from=&to=`, `&part=`, `&format=pdf`) | the worksheet, drawn by the form's template; the PDF through dompdf (a suggest; the printable page without it) |
| `adjustTaxReturn` | `…/tax-return/adjust` (POST, `overrides[box][column]`) | the amounts typed; a closed return is reopened first |
| `closeTaxReturn` | `…/tax-return/close` (POST, `do=reopen` to reopen) | the close: `snapshot()` kept in the return |

No `form`: the first one the book files; no period: last calendar year. The form's templates get `figures`,
`tax_return`, `book`, `year` (the year the period closes in), `document`, `ledger_route` (the general ledger's route,
each amount linked to it), `review` (the bank review), and on the worksheet `years`, `forms` (the book's other
forms), `pdf`, `adjust`/`adjust_token`, `close`/`close_token` and `period` (the hidden fields the two forms post).

## From a deadline

With omnipack/company, `Base\Ledger\Tax\TaxDeadlineDocuments` (a `DeadlineDocumentsInterface`, loaded only when
company is installed) gives a deadline whose obligation a form answers its buttons: the document's (the return's
page for the key's period: `?year=` for a calendar year, `?from=&to=` otherwise; no period, the year before the
one it is due in), then one per section (`#fragment`). The book is the one carrying the deadline's SIREN (the site's
company's when the deadline has none), or whose owner the form knows by it (`sirenOf()`), among those it applies to.

## Forms built on a FormEdition

A form whose boxes are data - most official forms - extends three generic pieces of `Base\Ledger\Tax` and gets the
ledger's own worksheet (`@Ledger/tax/worksheet.html.twig`, `@Ledger/tax/pdf.html.twig`):

| Class | |
|---|---|
| `FormEdition` | an official form as published for one edition, pure data: tables of boxes, each box's columns ("amount", "base"/"tax", "gross"/"depreciation"/"net"...), what fills each cell (`books`, `carried` from a previous return, `typed`, or a `formula`: cell => coefficient, an optional floor), the code printed in a cell, the account prefixes feeding a cell (the longest prefix decides) or the reason they are not carried. `of(int $wanted)` gives the edition of the year it is filed in, the latest known standing in (`isExact()` false: the worksheet says so). `problems()` checks the data (formulas naming unknown cells, accounts feeding a formula, loops). |
| `TaxReturnFigures` | a return's figures, in cents: what the books or a previous return give each input cell, the amounts typed over them (the return's overrides, input cells only), the formulas worked out (`values()`), the whole euros as the forms take them (`euros()`: inputs rounded half up, formulas from the rounded inputs), the sources of each amount (an account: a link to the general ledger), the accounts not carried, the notes and warnings, lists (`data.lists`), the sibling periods. Frozen at the close (`toSnapshot()`: the values that stood, which the next returns carry). |
| `AbstractTaxForm` | a `TaxFormInterface` on them: `compute()` (the snapshot while closed), `overrides()` (« 1 234,56 », a count as a number), `snapshot()`, the generic templates; helpers for the service: `previous()` (the latest closed return of a form), `filed()` (a value it froze), `totals()`, `read()` (account totals into the cells their prefixes feed), `vatRows()` (the VAT rows with the VAT due on receipt moved to the day the invoice was settled), `fiscalYearOf()`, `hasAccount()`. |

An instalment or a month of a period is the return's `part`: a form names it in `obligations()` (`code => part`),
and the deadline's button passes it (`TaxForms::partOf()`). A book keeping fiscal years has its returns follow them:
the page offers the fiscal years and opens the last one ended.

## The French forms (`Base\Ledger\Tax\France`)

For a company at corporate tax (its chart holds 444: `pcg`), with VAT at the simplified regime until its end
(1 January 2027) and the normal regime after it. Each service is a `TaxFormInterface` on a data class; the boxes are
the official forms' (`~2026` editions):

| Key | Document | Obligations (omnistate/france) | Data | Service | Period, part |
|---|---|---|---|---|---|
| `fr.3517-s` | « CERFA 3517-S (CA12E) » | `fr.vat.ca12` | `Form3517S` | `VatAnnualReturn` | the fiscal year |
| `fr.3514` | « Acompte de TVA (3514) » | `fr.vat.ca12.instalment.07`, `.12` | `Form3514` (2015, the latest) | `VatInstalment` | the fiscal year, `07`/`12` |
| `fr.3310-ca3` | « CERFA 3310-CA3 » | `fr.vat.ca3.quarterly`, `.monthly` | `Form3310CA3` | `VatPeriodicReturn` | the quarter or month |
| `fr.2571` | « Relevé d'acompte 2571 » | `fr.is.instalment.1` … `.4` | `Form2571` | `CorporateTaxInstalment` | the fiscal year, `1`-`4` |
| `fr.2065` | « CERFA 2065 et liasse 2033 » | `fr.2065` | `Form2065` + `Form2033` | `CorporateTaxReturn` | the fiscal year |
| `fr.2572` | « Relevé de solde 2572 » | `fr.is.balance` | `Form2572` | `CorporateTaxBalance` | the fiscal year |
| `fr.das2` | « DAS2 » | `fr.das2` | `FormDAS2` | `FeesReturn` | the calendar year |
| `fr.2777` | « Déclaration 2777 » | `fr.2777` | `Form2777` | `CapitalIncomeLevy` | the month |
| `fr.2561` | « Déclaration 2561 (IFU) » | `fr.2561` | `Form2561` | `CapitalIncomeReturn` | the calendar year |

What each computes and what it leaves typed:

- **3517-S**: the taxed operations by rate (5A 20 %, 06 5,5 %, 6C 10 %, 07, 09), the exempt base (03), the deductible
  VAT (20, 23), line 24 from the previous return's 51, line 30 from 44581's debits; 16, 19, 22, 26, 28/29, 33-35, 49-57
  worked out. **VAT on services is due on receipt**: the VAT lines on 44574 (`VS20`, `VS10`) count in the period their
  invoice was settled - the customer's line lettered with its payment, on the latest date of the lettered lines. An
  invoice of August paid in September falls in the next return; those not settled at the closing are listed. A
  partial payment counts once the invoice is settled and lettered. Typed: the cars' taxes (70B, 70C), the
  regularisations, the use of the credit (50, 52).
- **3514**: line 01 = 55 % (July) or 40 % (December) of line 57 of the last annual return closed, 02 its line 52;
  typed the first year; no instalment under 1 000 €.
- **3310-CA3**: A1, B2, E2, the rates (08, 09, 9B, 10, T6), 17, 19, 20 (the services' VAT on receipt), 22 from the
  previous CA3's 27 - the first one after the simplified regime from the last CA12E's 51 (not verified); 25/TD, 27,
  28, 32 worked out. `Report\VatReturn`'s deprecated `boxes` are numbered as this form.
- **2571**: A01/A02 on the reference year's 2065 (line 370 brought to twelve months; the year before the last for the
  first instalment), the first 42 500 € at 3,75 % (the reduced rate assumed), A05 regularising the first instalment on
  the second, no instalment under 3 000 € of tax; typed the first year; the credits A07-A16 typed.
- **2065 + 2033**: 2033-A from the closing balances (136 the year's result, 134 the earlier results left unallocated),
  2033-B from the year's accounts (243 CFE/CVAE, 324 corporate tax and penalties added back), 352-372 worked out with
  the previous return's deficits (982 → 360), 2033-C I-II and 2033-D I-A from the movements per category, 374/378
  the VAT, 2033-E's value added, the 2065's profit at 15 %/25 %, the 2065 bis's G (457) and J (641, 6221/6222).
  The boxes are named by table and code ("B310", "E310"); a cell prints its code. **The PCG → 2033-A/B mapping is
  ours**: the worksheet says it is to be reviewed by an accountant. Typed: the fiscal add-backs and deductions, the
  disposals (2033-C III), the non-deductible provisions (780), the staff, the holders of the capital and the
  subsidiaries (counts; identities on the form), the 2065's identification and its other cadres.
- **2572**: I-A01/I-A02 on the year's 2065 (closed, else computed as the books stand), II-D01 the year's closed 2571s
  (else 444's debits), 01/06 and 11/12 worked out; the credits typed.
- **DAS2**: the fees, commissions and brokerage charged in the year by beneficiary, those above 2 400 € listed with
  their nature. **2777**: the dividends paid in the month (457's debits) as the base of the 12,8 % prélèvement and the
  social levies, all taken as paid to individuals. **2561**: the dividends of the year by beneficiary.

Carried amounts come from the previous return **closed** for the book (its snapshot's values): close each return once
filed. Unverified points are said on the worksheets (notes): the forms' editions for a year closing in 2027, where an
intra-EU acquisition of goods goes on the CA12, the 3514's online screen, the social-levy rate on dividends, the
first CA3's line 22.
