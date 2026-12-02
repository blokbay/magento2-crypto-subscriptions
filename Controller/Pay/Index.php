<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Controller\Pay;

use Blokbay\Subscriptions\Model\PaymentLink;
use Blokbay\Subscriptions\Model\Renewals;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Sales\Model\Order;

/**
 * "Pay now" link of a renewal: blokbaysubs/pay/index?order=<id>&t=<signature>.
 *
 * Creates (or reuses) a valid Blokbay payment for the renewal order and sends the customer to the payment page. The
 * signature replaces the login, so the link works from the email on any device.
 */
class Index implements HttpGetActionInterface
{
    /**
     * @param RequestInterface $request
     * @param RedirectFactory $redirect
     * @param ManagerInterface $messages
     * @param PaymentLink $link
     * @param Renewals $renewals
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly RedirectFactory $redirect,
        private readonly ManagerInterface $messages,
        private readonly PaymentLink $link,
        private readonly Renewals $renewals
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $result = $this->redirect->create();
        $order = $this->renewals->order((int) $this->request->getParam('order'));
        if (!$order || !$this->link->valid($order, (string) $this->request->getParam('t'))) {
            $this->messages->addErrorMessage(__('This payment link is not valid.')->render());
            return $result->setPath('blokbaysubs/account/index');
        }
        if ($this->renewals->isPaid($order)) {
            $this->messages->addSuccessMessage(__('This renewal is already paid. Thank you!')->render());
            return $result->setUrl($this->link->accountUrl((int) $order->getStoreId()));
        }
        if ($order->getState() !== Order::STATE_PENDING_PAYMENT) {
            $this->messages->addErrorMessage(__('This renewal can no longer be paid.')->render());
            return $result->setUrl($this->link->accountUrl((int) $order->getStoreId()));
        }
        $res = $this->link->create($order);
        if (empty($res['url'])) {
            $this->messages->addErrorMessage(
                __('The crypto payment could not be created. Please try again in a few minutes.')->render()
            );
            return $result->setUrl($this->link->accountUrl((int) $order->getStoreId()));
        }
        return $result->setUrl($res['url']);
    }
}
