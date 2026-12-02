<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Plugin;

use Blokbay\Subscriptions\Model\Config;
use Magento\Checkout\Helper\Data;

/**
 * A subscription needs a customer account (the subscriptions page lives in the account).
 */
class GuestCheckoutPlugin
{
    /**
     * @param Config $config
     */
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * No guest checkout for carts with a subscription.
     *
     * @param Data $subject
     * @param bool $result
     * @param \Magento\Quote\Model\Quote $quote
     * @param int|null $store
     * @return bool
     */
    public function afterIsAllowedGuestCheckout(Data $subject, $result, $quote, $store = null)
    {
        return $result && !$this->config->quoteHasSubscription($quote);
    }
}
