<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Model;

use Blokbay\Payment\Model\Api;
use Blokbay\Payment\Model\Blokbay;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\UrlInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * "Pay now" link of a renewal order and creation of its Blokbay payment with the client of the Blokbay_Payment module.
 *
 * The link in the email points to the store, never straight to a payment: every click creates (or reuses, through the
 * Idempotency-Key) a payment that is still valid, so an old email always works while the renewal is open.
 */
class PaymentLink
{
    /**
     * @param Api $api
     * @param EncryptorInterface $encryptor
     * @param StoreManagerInterface $storeManager
     * @param ScopeConfigInterface $scope
     * @param OrderRepositoryInterface $orders
     */
    public function __construct(
        private readonly Api $api,
        private readonly EncryptorInterface $encryptor,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scope,
        private readonly OrderRepositoryInterface $orders
    ) {
    }

    /**
     * Base address of the storefront of a store (the same from a web request, the cron or the command line).
     *
     * @param int $storeId
     * @return string
     */
    public function baseUrl(int $storeId): string
    {
        $secure = $this->scope->isSetFlag('web/secure/use_in_frontend', ScopeInterface::SCOPE_STORE, $storeId);
        return rtrim((string) $this->storeManager->getStore($storeId)->getBaseUrl(UrlInterface::URL_TYPE_WEB, $secure), '/')
            . '/';
    }

    /**
     * Storefront address of a route, with query parameters.
     *
     * @param int $storeId
     * @param string $route
     * @param array $query
     * @return string
     */
    public function frontUrl(int $storeId, string $route, array $query = []): string
    {
        $rewrites = $this->scope->isSetFlag('web/seo/use_rewrites', ScopeInterface::SCOPE_STORE, $storeId);
        return $this->baseUrl($storeId) . ($rewrites ? '' : 'index.php/') . trim($route, '/') . '/'
            . ($query ? '?' . http_build_query($query) : '');
    }

    /**
     * Signature of the link of an order (HMAC with the store key, bound to the protect code of the order).
     *
     * @param Order $order
     * @return string
     */
    public function token(Order $order): string
    {
        return substr(
            $this->encryptor->hash('blokbaysubs|' . $order->getId() . '|' . $order->getProtectCode()),
            0,
            40
        );
    }

    /**
     * True when the token belongs to the order.
     *
     * @param Order $order
     * @param string $token
     * @return bool
     */
    public function valid(Order $order, string $token): bool
    {
        return $token !== '' && $order->getId() && hash_equals($this->token($order), $token);
    }

    /**
     * Storefront address of a route of an order, signed.
     *
     * @param Order $order
     * @param string $route
     * @return string
     */
    public function url(Order $order, string $route): string
    {
        return $this->frontUrl((int) $order->getStoreId(), $route, ['order' => (int) $order->getId(),
            't' => $this->token($order)]);
    }

    /**
     * Address of the "Pay now" button.
     *
     * @param Order $order
     * @return string
     */
    public function payUrl(Order $order): string
    {
        return $this->url($order, 'blokbaysubs/pay/index');
    }

    /**
     * Account page with the subscriptions, in a store.
     *
     * @param int $storeId
     * @return string
     */
    public function accountUrl(int $storeId): string
    {
        return $this->frontUrl($storeId, 'blokbaysubs/account/index');
    }

    /**
     * Creates (or reuses) the Blokbay payment of an unpaid order and returns its page, or an error code.
     *
     * Same rules as the checkout of Blokbay_Payment: payment of another order or expired, new key; the payment id is
     * stored on the order, so that the webhook of Blokbay_Payment invoices the order.
     *
     * @param Order $order
     * @return array ['url' => string] or ['error' => string]
     */
    public function create(Order $order): array
    {
        $payment = $order->getPayment();
        if (!$payment instanceof Payment || $payment->getMethod() !== Blokbay::CODE) {
            return ['error' => 'method'];
        }
        $increment = (string) $order->getIncrementId();
        $currency = strtoupper((string) $order->getOrderCurrencyCode());
        if (!Api::supported($currency)) {
            return ['error' => 'currency'];
        }
        $amount = $this->api->amount($order->getGrandTotal(), $currency);
        $fields = [
            'amount' => $amount,
            'currency' => $currency,
            'reference' => $increment,
            'description' => 'Order ' . $increment,
            'customer_email' => (string) $order->getCustomerEmail(),
            'url_success' => $this->url($order, 'blokbaysubs/pay/back'),
            'url_cancel' => $this->accountUrl((int) $order->getStoreId()),
        ];
        $key = $this->api->idempotencyKey(
            $this->baseUrl((int) $order->getStoreId()),
            $increment,
            (string) $order->getCreatedAt(),
            $amount,
            $currency
        );
        $res = $this->api->createPayment($fields, $key);
        $foreign = !empty($res['id']) && !$this->api->matchesOrder($res, $increment, $amount, $currency);
        if ($foreign || ($res['status'] ?? '') === 'expired') {
            $res = $this->api->createPayment($fields, substr($key, 0, 80) . '-' . time());
        }
        if (empty($res['id']) || empty($res['url']) || !$this->api->matchesOrder($res, $increment, $amount, $currency)) {
            return ['error' => is_scalar($res['error'] ?? null) ? (string) $res['error'] : 'error'];
        }
        $ids = (array) $payment->getAdditionalInformation('blokbay_payment_ids');
        $ids[] = (string) $res['id'];
        $payment->setAdditionalInformation('blokbay_payment_ids', array_values(array_unique($ids)));
        $this->orders->save($order);
        return ['url' => (string) $res['url'], 'id' => (string) $res['id']];
    }
}
