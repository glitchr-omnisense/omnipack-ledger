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
