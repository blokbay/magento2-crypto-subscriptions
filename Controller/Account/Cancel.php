<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Controller\Account;

use Blokbay\Subscriptions\Model\Renewals;
use Blokbay\Subscriptions\Model\Store;
use Magento\Customer\Model\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;

/**
 * Cancellation of a subscription by its customer (POST with form key, login required).
 */
class Cancel implements HttpPostActionInterface
{
    /**
     * @param RequestInterface $request
     * @param RedirectFactory $redirect
     * @param ManagerInterface $messages
     * @param Session $session
     * @param Validator $formKey
     * @param Store $store
     * @param Renewals $renewals
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly RedirectFactory $redirect,
        private readonly ManagerInterface $messages,
        private readonly Session $session,
        private readonly Validator $formKey,
        private readonly Store $store,
        private readonly Renewals $renewals
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $result = $this->redirect->create()->setPath('blokbaysubs/account/index');
        if (!$this->session->isLoggedIn()) {
            return $result->setPath('customer/account/login');
        }
        $sub = $this->store->get((int) $this->request->getParam('id'));
        $customerId = (int) $this->session->getCustomerId();
        if (!$this->formKey->validate($this->request) || !$sub || $customerId <= 0
            || (int) $sub['customer_id'] !== $customerId
        ) {
            $this->messages->addErrorMessage(__('This subscription cannot be cancelled.')->render());
            return $result;
        }
        $status = $this->renewals->cancel((int) $sub['id']);
        if ($status === 'pending_cancel') {
            $this->messages->addSuccessMessage(
                __('Subscription cancelled: it stays active until the end of the period already paid.')->render()
            );
        } elseif ($status === 'cancelled') {
            $this->messages->addSuccessMessage(__('Subscription cancelled.')->render());
        } else {
            $this->messages->addErrorMessage(__('This subscription cannot be cancelled.')->render());
        }
        return $result;
    }
}
