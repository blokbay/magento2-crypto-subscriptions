<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Plugin;

use Blokbay\Subscriptions\Model\Config;
use Magento\Checkout\Api\GuestPaymentInformationManagementInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;

/**
 * Guest orders (REST or checkout) cannot hold a product in subscription: the customer must sign in.
 */
class GuestPlaceOrderPlugin
{
    /**
     * @param Config $config
     * @param MaskedQuoteIdToQuoteIdInterface $masked
     * @param CartRepositoryInterface $quotes
     */
    public function __construct(
        private readonly Config $config,
        private readonly MaskedQuoteIdToQuoteIdInterface $masked,
        private readonly CartRepositoryInterface $quotes
    ) {
    }

    /**
     * Refuses a guest order with a subscription.
     *
     * @param GuestPaymentInformationManagementInterface $subject
     * @param string $cartId
     * @param string $email
     * @param PaymentInterface $paymentMethod
     * @param AddressInterface|null $billingAddress
     * @return null
     * @throws LocalizedException
     */
    public function beforeSavePaymentInformationAndPlaceOrder(
        GuestPaymentInformationManagementInterface $subject,
        $cartId,
        $email,
        PaymentInterface $paymentMethod,
        ?AddressInterface $billingAddress = null
    ) {
        try {
            $quote = $this->quotes->get($this->masked->execute((string) $cartId));
        } catch (\Exception $e) {
            return null;
        }
        if ($this->config->quoteHasSubscription($quote)) {
            throw new LocalizedException(__('Please sign in or create an account to buy a subscription.'));
        }
        return null;
    }
}
