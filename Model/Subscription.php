<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Model;

use Magento\Framework\Model\AbstractModel;

/**
 * One crypto subscription (row of blokbay_subscription).
 */
class Subscription extends AbstractModel
{
    /**
     * @inheritdoc
     */
    protected function _construct()
    {
        $this->_init(ResourceModel\Subscription::class);
    }
}
