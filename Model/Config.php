<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Model;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\ScopeInterface;

/**
 * Settings of the module and subscription data of products.
 */
class Config
{
    private const PATH = 'blokbay_subscriptions/general/';

    /**
     * @param ScopeConfigInterface $scope
     * @param Schedule $schedule
     */
    public function __construct(
        private readonly ScopeConfigInterface $scope,
        private readonly Schedule $schedule
    ) {
    }

    /**
     * Setting value.
     *
     * @param string $key
     * @param int|null $storeId
     * @return string
     */
    public function value(string $key, ?int $storeId = null): string
    {
        return (string) $this->scope->getValue(self::PATH . $key, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * True when the module is enabled.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isActive(?int $storeId = null): bool
    {
        return $this->scope->isSetFlag(self::PATH . 'active', ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Renewal settings, cleaned by Schedule::config().
     *
     * @param int|null $storeId
     * @return array
     */
    public function renewal(?int $storeId = null): array
    {
        return $this->schedule->config([
            'invoice_days' => $this->value('invoice_days', $storeId),
            'reminder_days' => $this->value('reminder_days', $storeId),
            'grace_days' => $this->value('grace_days', $storeId),
            'expire_days' => $this->value('expire_days', $storeId),
        ]);
    }

    /**
     * True when the product is sold as a crypto subscription.
     *
     * @param Product|null $product
     * @return bool
     */
    public function isSubscription($product): bool
    {
        return $product instanceof Product && (int) $product->getData('blokbay_sub_enabled') === 1;
    }

    /**
     * Billing period of a product.
     *
     * @param Product $product
     * @return string
     */
    public function period(Product $product): string
    {
        return $this->schedule->period((string) $product->getData('blokbay_sub_period'));
    }

    /**
     * Number of payments of a product (0 = until cancelled).
     *
     * @param Product $product
     * @return int
     */
    public function length(Product $product): int
    {
        return max(0, min(999, (int) $product->getData('blokbay_sub_length')));
    }

    /**
     * True when the cart holds a product in subscription.
     *
     * @param Quote|null $quote
     * @return bool
     */
    public function quoteHasSubscription($quote): bool
    {
        if (!$quote instanceof Quote || !$this->isActive((int) $quote->getStoreId())) {
            return false;
        }
        foreach ($quote->getAllItems() as $item) {
            if ($this->isSubscription($item->getProduct())) {
                return true;
            }
        }
        return false;
    }
}
