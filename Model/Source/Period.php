<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Model\Source;

use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Billing periods: week, month, year.
 */
class Period extends AbstractSource implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function getAllOptions()
    {
        return [
            ['value' => 'week', 'label' => __('Every week')],
            ['value' => 'month', 'label' => __('Every month')],
            ['value' => 'year', 'label' => __('Every year')],
        ];
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray()
    {
        return $this->getAllOptions();
    }
}
