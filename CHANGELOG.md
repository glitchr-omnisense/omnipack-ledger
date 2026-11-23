# Changelog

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
