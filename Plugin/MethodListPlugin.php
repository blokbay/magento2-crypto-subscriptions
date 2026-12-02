<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Plugin;

use Blokbay\Payment\Model\Blokbay;
use Blokbay\Subscriptions\Model\Config;
use Magento\Payment\Model\MethodList;
use Magento\Quote\Api\Data\CartInterface;

/**
 * A cart with a product in subscription can only be paid with Blokbay: renewals are paid with Blokbay too.
 */
class MethodListPlugin
{
    /**
     * @param Config $config
     */
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Only the Blokbay method for carts with a subscription (when Blokbay is available).
     *
     * @param MethodList $subject
     * @param array $methods
     * @param CartInterface|null $quote
     * @return array
     */
    public function afterGetAvailableMethods(MethodList $subject, $methods, ?CartInterface $quote = null)
    {
        if (!is_array($methods) || !$this->config->quoteHasSubscription($quote)) {
            return $methods;
        }
        $only = array_values(array_filter($methods, static function ($m) {
            return $m->getCode() === Blokbay::CODE;
        }));
        return $only ?: $methods;
    }
}
