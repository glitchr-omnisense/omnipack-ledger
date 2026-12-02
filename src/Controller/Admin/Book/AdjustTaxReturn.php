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
 * The worksheet's amounts typed over the boxes, posted (`overrides[box][column]`, with the return's `form`, `year`
 * or `from`/`to`, `part`): kept as the form reads them (Tax\TaxFormInterface::overrides()); an empty cell gives the
 * box back to the computation. A closed return is not changed: it is reopened first (CloseTaxReturn). The ledger's
 * managers' alone (LEDGER_MANAGE); the gate checks the token.
 */
#[CrudAction('/{entityId}/tax-return/adjust', methods: ['POST'], crud: BookCrudController::class)]
final class AdjustTaxReturn extends AbstractCrudAction
{
    public function __construct(private readonly TaxForms $forms)
    {
    }

    public function __invoke(string $entityId, Request $request): Response
    {
        [$book, $form, $return] = TaxReturn::resolve($this->findEntity($entityId), $request->request->all(), $this->forms, $this->repositories());
        $this->denyAccessUnlessGranted(LedgerVoter::MANAGE, $book);
        $message = ['document' => $form->documentName(), 'period' => $return->getPeriodLabel()];
        if ($return->isClosed()) {
            $this->addFlash('warning', new TranslatableMessage('tax.flash.closed_already', $message, 'ledger'));
        } else {
            if (null === $return->getId()) {
                $this->unitOfWork()->persist($return);
            }
            $return->setOverrides($form->overrides($return, $request->request->all('overrides')));
            $this->unitOfWork()->flush();
            $this->addFlash('success', new TranslatableMessage('tax.flash.saved', $message, 'ledger'));
        }

        return $this->redirect($this->crudUrl('taxReturn', $book, ['form' => $form->key()] + TaxReturn::periodParameters($return)));
    }
}
