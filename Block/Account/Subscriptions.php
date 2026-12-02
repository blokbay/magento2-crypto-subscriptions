<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Block\Account;

use Blokbay\Subscriptions\Model\Config;
use Blokbay\Subscriptions\Model\Mailer;
use Blokbay\Subscriptions\Model\PaymentLink;
use Blokbay\Subscriptions\Model\Renewals;
use Blokbay\Subscriptions\Model\Schedule;
use Blokbay\Subscriptions\Model\Source\Status;
use Blokbay\Subscriptions\Model\Store;
use Magento\Customer\Model\Session;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Model\Order;

/**
 * List of the subscriptions of the logged-in customer: status, next payment, Pay now, cancel.
 */
class Subscriptions extends Template
{
    /**
     * @param Context $context
     * @param Session $session
     * @param Store $store
     * @param Status $status
     * @param Mailer $mailer
     * @param PaymentLink $link
     * @param Renewals $renewals
     * @param Schedule $schedule
     * @param Config $config
     * @param PriceCurrencyInterface $priceCurrency
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly Session $session,
        private readonly Store $store,
        private readonly Status $status,
        private readonly Mailer $mailer,
        private readonly PaymentLink $link,
        private readonly Renewals $renewals,
        private readonly Schedule $schedule,
        private readonly Config $config,
        private readonly PriceCurrencyInterface $priceCurrency,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Rows ready for the template.
     *
     * @return array[]
     */
    public function getRows(): array
    {
        $out = [];
        $customerId = (int) $this->session->getCustomerId();
        if ($customerId <= 0) {
            return $out;
        }
        foreach ($this->store->forCustomer($customerId) as $sub) {
            $order = $sub['renewal'] ? $this->renewals->order($sub['renewal']) : null;
            $open = $order && !$this->renewals->isPaid($order) && $order->getState() === Order::STATE_PENDING_PAYMENT;
            $storeId = (int) $sub['store_id'];
            $cfg = $this->config->renewal($storeId);
            $next = '';
            if (in_array($sub['status'], ['active', 'suspended'], true) && !$this->schedule->allPaid($sub)) {
                $next = $this->mailer->date((int) $sub['next'], $storeId);
            }
            $out[] = [
                'id' => (int) $sub['id'],
                'name' => (string) $sub['name'],
                'status' => $this->status->label((string) $sub['status']),
                'price' => $this->priceCurrency->format(
                    (float) $sub['amount'] * (float) $sub['qty'],
                    false,
                    2,
                    $storeId,
                    (string) $sub['currency']
                ),
                'period' => (string) $sub['period'],
                'payments' => (int) $sub['payments'],
                'length' => (int) $sub['length'],
                'next' => $next,
                'ends' => $sub['status'] === 'pending_cancel' ? $this->mailer->date((int) $sub['next'], $storeId) : '',
                'pay_url' => $open ? $this->link->payUrl($order) : '',
                'pay_by' => $open ? $this->mailer->date($this->schedule->payBy($sub, $cfg), $storeId) : '',
                'can_cancel' => in_array($sub['status'], ['active', 'suspended'], true),
            ];
        }
        return $out;
    }

    /**
     * Label of the billing period.
     *
     * @param string $period
     * @return string
     */
    public function periodLabel(string $period): string
    {
        $labels = ['week' => __('every week'), 'month' => __('every month'), 'year' => __('every year')];
        return (string) ($labels[$period] ?? $labels['month']);
    }

    /**
     * Address of the cancel form.
     *
     * @return string
     */
    public function getCancelUrl(): string
    {
        return $this->getUrl('blokbaysubs/account/cancel');
    }
}
