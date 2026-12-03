<?php

namespace Base\Ledger\Controller\Admin\Book;

use Base\Admin\Attribute\CrudAction;
use Base\Admin\Controller\AbstractCrudAction;
use Base\Ledger\Controller\Admin\Crud\BookCrudController;
use Base\Ledger\Security\Voter\LedgerVoter;
use Base\Ledger\Tax\TaxForms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * A return closed - what its form freezes then kept in it (Tax\TaxFormInterface::snapshot(), TaxReturn::close()),
 * so what was filed no longer moves - or, posted with `do=reopen`, opened again. With the return's `form`, `year`
 * or `from`/`to`, `part`. The ledger's managers' alone (LEDGER_MANAGE); the gate checks the token.
 */
#[CrudAction('/{entityId}/tax-return/close', methods: ['POST'], crud: BookCrudController::class)]
final class CloseTaxReturn extends AbstractCrudAction
{
    public function __construct(private readonly TaxForms $forms)
    {
    }

    public function __invoke(string $entityId, Request $request): Response
    {
        [$book, $form, $return] = TaxReturn::resolve($this->findEntity($entityId), $request->request->all(), $this->forms, $this->repositories());
        $this->denyAccessUnlessGranted(LedgerVoter::MANAGE, $book);
        $message = ['document' => $form->documentName(), 'period' => $return->getPeriodLabel()];
        if ('reopen' === $request->request->get('do')) {
            $return->reopen();
            $flash = ['success', 'tax.flash.reopened'];
        } elseif ($return->isClosed()) {
            $flash = ['warning', 'tax.flash.closed_already'];
        } else {
            $return->close($form->snapshot($return));
            $flash = ['success', 'tax.flash.closed'];
        }
        // A return never kept and not closed has nothing to keep: reopening it writes no row.
        if (null === $return->getId() && $return->isClosed()) {
            $this->unitOfWork()->persist($return);
        }
        $this->unitOfWork()->flush();
        $this->addFlash($flash[0], new TranslatableMessage($flash[1], $message, 'ledger'));

        return $this->redirect($this->crudUrl('taxReturn', $book, ['form' => $form->key()] + TaxReturn::periodParameters($return)));
    }
}
