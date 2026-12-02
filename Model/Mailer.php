<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Model;

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;

/**
 * Emails of the renewal cycle: renewal with the Pay now link, reminder, suspension, expiry.
 */
class Mailer
{
    public const TYPES = ['invoice', 'reminder', 'suspended', 'expired'];

    /**
     * @param TransportBuilder $transportBuilder
     * @param Config $config
     * @param PaymentLink $link
     * @param TimezoneInterface $timezone
     * @param PriceCurrencyInterface $priceCurrency
     * @param Store $store
     * @param Schedule $schedule
     * @param ScopeConfigInterface $scope
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly TransportBuilder $transportBuilder,
        private readonly Config $config,
        private readonly PaymentLink $link,
        private readonly TimezoneInterface $timezone,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly Store $store,
        private readonly Schedule $schedule,
        private readonly ScopeConfigInterface $scope,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Date in the locale and time zone of the store.
     *
     * @param int $ts
     * @param int|null $storeId
     * @return string
     */
    public function date(int $ts, ?int $storeId = null): string
    {
        if ($ts <= 0) {
            return '';
        }
        return (string) $this->timezone->formatDateTime(
            new \DateTime('@' . $ts),
            \IntlDateFormatter::MEDIUM,
            \IntlDateFormatter::NONE,
            (string) $this->scope->getValue('general/locale/code', ScopeInterface::SCOPE_STORE, $storeId) ?: null,
            $this->timezone->getConfigTimezone(ScopeInterface::SCOPE_STORE, $storeId)
        );
    }

    /**
     * Sends one email of the cycle; the order is the open renewal (null when there is nothing to pay).
     *
     * @param string $type
     * @param array $sub
     * @param Order|null $order
     * @param array $cfg
     * @return bool
     */
    public function send(string $type, array $sub, ?Order $order, array $cfg): bool
    {
        $storeId = (int) $sub['store_id'];
        if (!in_array($type, self::TYPES, true) || (string) $sub['email'] === '') {
            return false;
        }
        $vars = [
            'subscription_id' => (int) $sub['id'],
            'product_name' => (string) $sub['name'],
            'amount' => $order
                ? $this->priceCurrency->format($order->getGrandTotal(), false, 2, $storeId, $order->getOrderCurrencyCode())
                : '',
            'due_date' => $this->date((int) $sub['next'], $storeId),
            'pay_by' => $this->date($this->schedule->payBy($sub, $cfg), $storeId),
            'expires' => $this->date($this->schedule->expiresAt($sub, $cfg), $storeId),
            'order_number' => $order ? (string) $order->getIncrementId() : '',
            'pay_url' => $order ? $this->link->payUrl($order) : '',
            'account_url' => $this->link->accountUrl($storeId),
            'has_order' => $order ? 1 : 0,
        ];
        try {
            $this->transportBuilder
                ->setTemplateIdentifier($this->config->value($type . '_template', $storeId))
                ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId])
                ->setTemplateVars($vars)
                ->setFromByScope($this->config->value('identity', $storeId) ?: 'sales', $storeId)
                ->addTo((string) $sub['email'])
                ->getTransport()
                ->sendMessage();
        } catch (\Exception $e) {
            $this->logger->warning('Blokbay Crypto Subscriptions: email not sent: ' . $e->getMessage());
            return false;
        }
        $this->store->update((int) $sub['id'], ['last_notice' => $type, 'last_notice_at' => time()]);
        return true;
    }
}
