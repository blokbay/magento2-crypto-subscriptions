<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Observer;

use Blokbay\Subscriptions\Model\Renewals;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * After an order is saved: a paid first order starts its subscriptions, a paid renewal order renews its subscription.
 */
class OrderSaved implements ObserverInterface
{
    /**
     * @param Renewals $renewals
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Renewals $renewals,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer)
    {
        $order = $observer->getEvent()->getData('order');
        if (!$order instanceof Order) {
            return;
        }
        try {
            $this->renewals->orderSaved($order);
        } catch (\Throwable $e) {
            $this->logger->error('Blokbay Crypto Subscriptions: ' . $e->getMessage());
        }
    }
}
