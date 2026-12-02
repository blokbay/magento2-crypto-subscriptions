<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Model;

use Blokbay\Payment\Model\Blokbay;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Creates the renewal order of a subscription through a quote, like a checkout of the customer: same product, quantity,
 * price of the subscription, addresses and shipping method of the first order, payment method Blokbay (pending payment).
 * Stock is not taken again for a renewal.
 */
class OrderCreator
{
    /**
     * @param QuoteFactory $quoteFactory
     * @param CartRepositoryInterface $quotes
     * @param CartManagementInterface $cartManagement
     * @param ProductRepositoryInterface $products
     * @param CustomerRepositoryInterface $customers
     * @param OrderRepositoryInterface $orders
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly QuoteFactory $quoteFactory,
        private readonly CartRepositoryInterface $quotes,
        private readonly CartManagementInterface $cartManagement,
        private readonly ProductRepositoryInterface $products,
        private readonly CustomerRepositoryInterface $customers,
        private readonly OrderRepositoryInterface $orders,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Places the renewal order.
     *
     * @param array $sub
     * @return Order
     * @throws LocalizedException
     */
    public function create(array $sub): Order
    {
        $parent = $this->orders->get((int) $sub['parent_order_id']);
        if (!$parent instanceof Order) {
            throw new LocalizedException(__('The first order of the subscription no longer exists.'));
        }
        $store = $this->storeManager->getStore((int) $sub['store_id']);
        $this->storeManager->setCurrentStore($store->getId());
        /** @var Quote $quote */
        $quote = $this->quoteFactory->create();
        $quote->setStore($store);
        $quote->setIsSuperMode(true); // Renewal of an item already sold: no stock check.
        $quote->setInventoryProcessed(true); // Renewals do not take items out of stock again.
        $customer = null;
        if (!empty($sub['customer_id'])) {
            try {
                $customer = $this->customers->getById((int) $sub['customer_id']);
            } catch (NoSuchEntityException $e) {
                $customer = null;
            }
        }
        if ($customer) {
            $quote->assignCustomer($customer);
        } else {
            $quote->setCustomerIsGuest(true)->setCustomerGroupId(0);
        }
        $quote->setCustomerEmail((string) $sub['email']);
        $product = $this->products->getById((int) $sub['product_id'], false, (int) $store->getId(), true);
        $price = (float) $sub['amount'];
        $item = $quote->addProduct($product, new DataObject(['qty' => (float) $sub['qty']]));
        if (is_string($item)) {
            throw new LocalizedException(__('The product of the subscription cannot be added to the order: %1', $item));
        }
        $item->setCustomPrice($price)->setOriginalCustomPrice($price);
        $item->getProduct()->setIsSuperMode(true);
        $billing = $parent->getBillingAddress();
        if ($billing) {
            $quote->getBillingAddress()->addData($this->address($billing->getData()));
        }
        if (!$quote->isVirtual()) {
            $shipping = $parent->getShippingAddress() ?: $billing;
            $address = $quote->getShippingAddress();
            if ($shipping) {
                $address->addData($this->address($shipping->getData()));
            }
            $address->setCollectShippingRates(true)->collectShippingRates();
            $method = (string) $parent->getShippingMethod();
            if ($method === '' || !$address->getShippingRateByCode($method)) {
                $rates = $address->getAllShippingRates();
                $method = $rates ? (string) reset($rates)->getCode() : '';
            }
            if ($method === '') {
                throw new LocalizedException(__('No shipping method is available for the renewal order.'));
            }
            $address->setShippingMethod($method);
        }
        $quote->collectTotals();
        $this->quotes->save($quote); // The payment of the quote needs the quote id.
        $quote->getPayment()->setQuote($quote)->importData(['method' => Blokbay::CODE]);
        $quote->collectTotals();
        $this->quotes->save($quote);
        $order = $this->cartManagement->submit($quote);
        if (!$order instanceof Order) {
            throw new LocalizedException(__('The renewal order could not be placed.'));
        }
        return $order;
    }

    /**
     * Fields of an order address that can be copied to the quote.
     *
     * @param array $data
     * @return array
     */
    private function address(array $data): array
    {
        $keep = ['firstname', 'middlename', 'lastname', 'prefix', 'suffix', 'company', 'street', 'city', 'region',
            'region_id', 'postcode', 'country_id', 'telephone', 'fax', 'email', 'vat_id'];
        return array_intersect_key($data, array_flip($keep));
    }
}
