<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Statuses of a crypto subscription.
 */
class Status implements OptionSourceInterface
{
    /**
     * Label of a status.
     *
     * @param string $status
     * @return string
     */
    public function label(string $status): string
    {
        foreach ($this->toOptionArray() as $o) {
            if ($o['value'] === $status) {
                return (string) $o['label'];
            }
        }
        return $status;
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray()
    {
        return [
            ['value' => 'active', 'label' => __('Active')],
            ['value' => 'pending_cancel', 'label' => __('Cancelled at the end of the period')],
            ['value' => 'suspended', 'label' => __('Suspended')],
            ['value' => 'cancelled', 'label' => __('Cancelled')],
            ['value' => 'expired', 'label' => __('Expired')],
            ['value' => 'ended', 'label' => __('Ended')],
        ];
    }
}
