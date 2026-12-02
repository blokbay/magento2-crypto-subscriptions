<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Controller\Pay;

use Blokbay\Payment\Model\Api;
use Blokbay\Payment\Model\Applier;
use Blokbay\Subscriptions\Model\PaymentLink;
use Blokbay\Subscriptions\Model\Renewals;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;

/**
 * Return from the Blokbay payment page: if the webhook has not arrived yet, the status is asked to the API.
 */
class Back implements HttpGetActionInterface
{
    /**
     * @param RequestInterface $request
     * @param RedirectFactory $redirect
     * @param ManagerInterface $messages
     * @param PaymentLink $link
     * @param Renewals $renewals
     * @param Api $api
     * @param Applier $applier
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly RedirectFactory $redirect,
        private readonly ManagerInterface $messages,
        private readonly PaymentLink $link,
        private readonly Renewals $renewals,
        private readonly Api $api,
        private readonly Applier $applier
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
            return $result->setPath('blokbaysubs/account/index');
        }
        $id = (string) $this->request->getParam('blokbay_payment');
        $ids = (array) $order->getPayment()->getAdditionalInformation('blokbay_payment_ids');
        if (!$this->renewals->isPaid($order) && $id !== '' && in_array($id, $ids, true)) {
            $payment = $this->api->getPayment($id);
            if (($payment['id'] ?? '') === $id && ($payment['status'] ?? '') === 'paid') {
                $this->applier->apply($payment);
                $order = $this->renewals->order((int) $order->getId());
            }
        }
        if ($order && $this->renewals->isPaid($order)) {
            $this->messages->addSuccessMessage(__('Payment received: your subscription is renewed. Thank you!')->render());
        } else {
            $this->messages->addNoticeMessage(
                __('We are waiting for the confirmation of your payment on the blockchain. This page updates in a few minutes.')
                    ->render()
            );
        }
        return $result->setUrl($this->link->accountUrl((int) $order->getStoreId()));
    }
}
