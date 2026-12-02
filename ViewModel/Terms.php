<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\ViewModel;

use Blokbay\Subscriptions\Model\Config;
use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Subscription terms shown on the product page.
 */
class Terms implements ArgumentInterface
{
    /**
     * @param Config $config
     */
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Terms text, or an empty string when the product is not a subscription.
     *
     * @param Product|null $product
     * @return string
     */
    public function text($product): string
    {
        if (!$product instanceof Product || !$this->config->isSubscription($product)
            || !$this->config->isActive((int) $product->getStoreId())
        ) {
            return '';
        }
        $period = $this->config->period($product);
        $length = $this->config->length($product);
        $every = ['week' => __('Crypto subscription, billed every week.'),
            'month' => __('Crypto subscription, billed every month.'),
            'year' => __('Crypto subscription, billed every year.')][$period];
        $text = (string) $every;
        if ($length > 0) {
            $text .= ' ' . __('%1 payments in total.', $length);
        }
        return $text . ' ' . __('Each renewal is paid in crypto from the Pay now link: nothing is taken from your wallet automatically.');
    }
}
