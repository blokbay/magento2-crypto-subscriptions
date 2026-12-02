<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Plugin;

use Blokbay\Payment\Model\Applier;
use Blokbay\Subscriptions\Model\Store;
use Magento\Sales\Model\OrderFactory;

/**
 * Webhook of Blokbay_Payment (one URL for all modules): a single payment link of a renewal order that expires does not
 * cancel the renewal. The order stays open and the Pay now link creates a new payment until the subscription expires.
 */
class ApplierPlugin
{
    /**
     * @param Store $store
     * @param OrderFactory $orderFactory
     */
    public function __construct(
        private readonly Store $store,
        private readonly OrderFactory $orderFactory
    ) {
    }

    /**
     * Keeps renewal orders open on payment.expired.
     *
     * @param Applier $subject
     * @param callable $proceed
     * @param array $payment
     * @return string
     */
    public function aroundApply(Applier $subject, callable $proceed, array $payment)
    {
        if (($payment['status'] ?? '') === 'expired' && !empty($payment['reference'])) {
            $order = $this->orderFactory->create()->loadByIncrementId((string) $payment['reference']);
            if ($order->getId() && $this->store->isRenewal((int) $order->getId())) {
                return 'renewal still open';
            }
        }
        return $proceed($payment);
    }
}
