<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Model;

use Blokbay\Payment\Model\Api;
use Blokbay\Payment\Model\Applier;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\OrderStatusHistoryRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Status\HistoryFactory;
use Psr\Log\LoggerInterface;

/**
 * Renewal cycle: subscriptions created from paid orders, renewal orders, reminders, suspension, expiry, cancellation.
 */
class Renewals
{
    private const LOCK = 'blokbay_subscriptions_run';
    private const MAX_CHECKS = 20;

    /**
     * @param Store $store
     * @param Schedule $schedule
     * @param Config $config
     * @param OrderCreator $creator
     * @param Mailer $mailer
     * @param OrderRepositoryInterface $orders
     * @param OrderStatusHistoryRepositoryInterface $history
     * @param HistoryFactory $historyFactory
     * @param Api $api
     * @param Applier $applier
     * @param LockManagerInterface $locks
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Store $store,
        private readonly Schedule $schedule,
        private readonly Config $config,
        private readonly OrderCreator $creator,
        private readonly Mailer $mailer,
        private readonly OrderRepositoryInterface $orders,
        private readonly OrderStatusHistoryRepositoryInterface $history,
        private readonly HistoryFactory $historyFactory,
        private readonly Api $api,
        private readonly Applier $applier,
        private readonly LockManagerInterface $locks,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * True when the order is fully paid.
     *
     * @param Order $order
     * @return bool
     */
    public function isPaid(Order $order): bool
    {
        $total = (float) $order->getGrandTotal();
        return $total > 0 && (float) $order->getTotalPaid() >= $total - 0.00001;
    }

    /**
     * Called after every order save: starts subscriptions from a paid first order, renews from a paid renewal order.
     *
     * @param Order $order
     * @return void
     */
    public function orderSaved(Order $order): void
    {
        if (!$order->getId() || !$this->isPaid($order)) {
            return;
        }
        $link = $this->store->openRenewal((int) $order->getId());
        if ($link) {
            $this->renewalPaid((int) $link['subscription_id'], $order);
            return;
        }
        if (!$this->store->isRenewal((int) $order->getId()) && !$this->store->hasParent((int) $order->getId())) {
            $this->createFromOrder($order);
        }
    }

    /**
     * Creates one subscription for each product in subscription of a paid order.
     *
     * @param Order $order
     * @return int[]
     */
    public function createFromOrder(Order $order): array
    {
        $ids = [];
        $now = time();
        if (!$this->config->isActive((int) $order->getStoreId())) {
            return $ids;
        }
        foreach ($order->getAllVisibleItems() as $item) {
            $product = $item->getProduct();
            if (!$this->config->isSubscription($product)) {
                continue;
            }
            $period = $this->config->period($product);
            $start = $this->schedule->start($now, $period);
            $id = $this->store->create([
                'status' => 'active',
                'customer_id' => $order->getCustomerId() ? (int) $order->getCustomerId() : null,
                'email' => (string) $order->getCustomerEmail(),
                'store_id' => (int) $order->getStoreId(),
                'product_id' => (int) $item->getProductId(),
                'sku' => (string) $item->getSku(),
                'name' => (string) $item->getName(),
                'qty' => max(1, (float) $item->getQtyOrdered()),
                'amount' => (float) $item->getPrice(),
                'currency' => strtoupper((string) $order->getOrderCurrencyCode()),
                'period' => $period,
                'length' => $this->config->length($product),
                'parent_order_id' => (int) $order->getId(),
                'parent_item_id' => (int) $item->getId(),
                'started_at' => $now,
            ] + $start);
            if (!$id) {
                continue;
            }
            $this->store->link((int) $order->getId(), $id, 'parent', $now, $now);
            $this->note($order, (string) __(
                'Crypto subscription #%1 started. Next payment: %2.',
                $id,
                $this->mailer->date($start['next'], (int) $order->getStoreId())
            ));
            $ids[] = $id;
        }
        return $ids;
    }

    /**
     * Applies the payment of a renewal order (once).
     *
     * @param int $subId
     * @param Order $order
     * @return void
     */
    public function renewalPaid(int $subId, Order $order): void
    {
        $sub = $this->store->get($subId);
        $now = time();
        if (!$sub || !in_array($sub['status'], ['active', 'suspended', 'expired', 'pending_cancel'], true)
            || !$this->store->markApplied((int) $order->getId(), $subId, $now)
        ) {
            return;
        }
        if ($sub['status'] === 'expired') {
            $sub['status'] = 'suspended'; // Paid late after the expiry: a new period from the payment.
        }
        $dates = $this->schedule->afterPayment($sub, $now);
        $this->store->update($subId, $dates + [
            'status' => $sub['status'] === 'pending_cancel' ? 'pending_cancel' : 'active',
            'renewal' => 0,
            'reminders' => [],
            'suspended' => 0,
            'ended_at' => 0,
        ]);
        $this->note($order, (string) __(
            'Crypto subscription #%1 renewed. Next payment: %2.',
            $subId,
            $this->mailer->date($dates['next'], (int) $order->getStoreId())
        ));
    }

    /**
     * Hourly check of all live subscriptions.
     *
     * @param int|null $now
     * @param int|null $only one subscription only (command line)
     * @return array counts of the actions taken
     */
    public function run(?int $now = null, ?int $only = null): array
    {
        $done = [];
        if (!$this->locks->lock(self::LOCK, 0)) {
            return ['locked' => 1];
        }
        try {
            $now = $now ?? time();
            $checks = 0;
            foreach ($this->store->liveIds() as $id) {
                if ($only !== null && $id !== $only) {
                    continue;
                }
                $sub = $this->store->get($id);
                if (!$sub || !$this->config->isActive($sub['store_id'])) {
                    continue;
                }
                // A renewal paid without webhook: asked to the API (at most 20 per run).
                if ($sub['renewal'] && $checks < self::MAX_CHECKS && $this->checkRenewal($sub['renewal'])) {
                    ++$checks;
                    $sub = $this->store->get($id);
                }
                $cfg = $this->config->renewal($sub['store_id']);
                $decision = $this->schedule->decide($sub, $now, $cfg);
                if ($decision['action'] !== 'none') {
                    $this->apply($sub, $decision, $now, $cfg);
                    $done[$decision['action']] = ($done[$decision['action']] ?? 0) + 1;
                }
            }
        } finally {
            $this->locks->unlock(self::LOCK);
        }
        return $done;
    }

    /**
     * Asks the API about the last payment of an open renewal order and applies it when paid.
     *
     * @param int $orderId
     * @return bool true when the API was asked
     */
    private function checkRenewal(int $orderId): bool
    {
        $order = $this->order($orderId);
        if (!$order || $this->isPaid($order) || $order->getState() !== Order::STATE_PENDING_PAYMENT) {
            return false;
        }
        $ids = (array) ($order->getPayment() ? $order->getPayment()->getAdditionalInformation('blokbay_payment_ids')
            : []);
        $id = (string) end($ids);
        if ($id === '') {
            return false;
        }
        $payment = $this->api->getPayment($id);
        if (($payment['id'] ?? '') === $id && ($payment['status'] ?? '') === 'paid') {
            $this->applier->apply($payment);
        }
        return true;
    }

    /**
     * Carries out one decision of Schedule::decide().
     *
     * @param array $sub
     * @param array $decision
     * @param int $now
     * @param array $cfg
     * @return void
     */
    public function apply(array $sub, array $decision, int $now, array $cfg): void
    {
        $id = (int) $sub['id'];
        switch ($decision['action']) {
            case 'invoice':
                $order = $this->createRenewal($sub);
                if ($order) {
                    $this->mailer->send('invoice', $this->store->get($id) ?? $sub, $order, $cfg);
                }
                break;
            case 'remind':
                $this->store->update($id, ['reminders' => array_merge($sub['reminders'], $decision['mark'])]);
                $order = $this->order($sub['renewal']);
                if ($order && !$this->isPaid($order) && !$order->isCanceled()) {
                    $this->mailer->send('reminder', $sub, $order, $cfg);
                    $this->note($order, (string) __('Payment reminder sent to the customer.'));
                }
                break;
            case 'suspend':
                $this->store->update($id, ['status' => 'suspended', 'suspended' => $now]);
                $sub['status'] = 'suspended';
                $sub['suspended'] = $now;
                $order = $this->order($sub['renewal']);
                $open = $order && !$this->isPaid($order) && !$order->isCanceled() ? $order : null;
                $this->mailer->send('suspended', $sub, $open, $cfg);
                break;
            case 'expire':
                $this->close($sub, 'expired', (string) __('Blokbay: renewal not paid, the crypto subscription has expired.'), $now);
                $this->mailer->send('expired', $sub, null, $cfg);
                break;
            case 'end':
                $this->close($sub, 'ended', '', $now);
                break;
            case 'cancel':
                $this->close($sub, 'cancelled', '', $now);
                break;
        }
    }

    /**
     * Closes a subscription and cancels its unpaid renewal order.
     *
     * @param array $sub
     * @param string $status
     * @param string $note
     * @param int $now
     * @return void
     */
    public function close(array $sub, string $status, string $note, int $now): void
    {
        $this->cancelRenewal($sub, $note);
        $this->store->update((int) $sub['id'], ['status' => $status, 'renewal' => 0, 'ended_at' => $now]);
    }

    /**
     * Cancels the open renewal order of a subscription, if unpaid.
     *
     * @param array $sub
     * @param string $note
     * @return void
     */
    private function cancelRenewal(array $sub, string $note): void
    {
        $order = $sub['renewal'] ? $this->order($sub['renewal']) : null;
        if ($order && !$this->isPaid($order) && $order->canCancel()) {
            $order->cancel();
            $order->addCommentToStatusHistory(
                $note !== '' ? $note : (string) __('Crypto subscription cancelled: renewal no longer due.')
            );
            $this->orders->save($order);
        }
    }

    /**
     * Places the renewal order of a subscription (or returns the one still open).
     *
     * @param array $sub
     * @return Order|null
     */
    public function createRenewal(array $sub): ?Order
    {
        if ($sub['renewal']) {
            $open = $this->order($sub['renewal']);
            if ($open && !$this->isPaid($open) && !$open->isCanceled()) {
                return $open;
            }
        }
        try {
            $order = $this->creator->create($sub);
        } catch (\Throwable $e) {
            $this->logger->error('Blokbay Crypto Subscriptions: renewal of #' . $sub['id'] . ' not created: '
                . $e->getMessage());
            return null;
        }
        $this->store->link((int) $order->getId(), (int) $sub['id'], 'renewal', (int) $sub['next']);
        $this->store->update((int) $sub['id'], ['renewal' => (int) $order->getId(), 'reminders' => []]);
        $this->note($order, (string) __(
            'Renewal order of crypto subscription #%1. Payment link sent to the customer.',
            $sub['id']
        ));
        return $order;
    }

    /**
     * Cancellation by the customer or the store; returns the new status ('' when it cannot be cancelled).
     *
     * @param int $subId
     * @param int|null $now
     * @return string
     */
    public function cancel(int $subId, ?int $now = null): string
    {
        $sub = $this->store->get($subId);
        $now = $now ?? time();
        if (!$sub) {
            return '';
        }
        $status = $this->schedule->statusAfterCancel($sub, $now);
        if ($status === 'cancelled') {
            $this->close($sub, 'cancelled', '', $now);
        } elseif ($status === 'pending_cancel') {
            $this->cancelRenewal($sub, '');
            $this->store->update($subId, ['status' => 'pending_cancel', 'renewal' => 0]);
        }
        return $status;
    }

    /**
     * Order by id, or null.
     *
     * @param int $id
     * @return Order|null
     */
    public function order(int $id): ?Order
    {
        if ($id <= 0) {
            return null;
        }
        try {
            $order = $this->orders->get($id);
        } catch (\Exception $e) {
            return null;
        }
        return $order instanceof Order ? $order : null;
    }

    /**
     * Adds a comment to an order without saving the order again (safe inside the order save event).
     *
     * @param Order $order
     * @param string $text
     * @return void
     */
    private function note(Order $order, string $text): void
    {
        try {
            $h = $this->historyFactory->create();
            $h->setParentId((int) $order->getId())
                ->setComment($text)
                ->setEntityName('order')
                ->setStatus((string) $order->getStatus())
                ->setIsCustomerNotified(0)
                ->setIsVisibleOnFront(0);
            $this->history->save($h);
        } catch (\Exception $e) {
            $this->logger->warning('Blokbay Crypto Subscriptions: ' . $e->getMessage());
        }
    }
}
