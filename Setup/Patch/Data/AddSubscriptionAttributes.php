<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Setup\Patch\Data;

use Blokbay\Subscriptions\Model\Source\Period;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Eav\Model\Entity\Attribute\Source\Boolean;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;

/**
 * Product attributes of a crypto subscription: enabled, billing period, number of payments.
 */
class AddSubscriptionAttributes implements DataPatchInterface, PatchRevertableInterface
{
    public const GROUP = 'Blokbay Crypto Subscription';
    public const ATTRIBUTES = ['blokbay_sub_enabled', 'blokbay_sub_period', 'blokbay_sub_length'];

    /**
     * @param ModuleDataSetupInterface $setup
     * @param EavSetupFactory $eavSetupFactory
     */
    public function __construct(
        private readonly ModuleDataSetupInterface $setup,
        private readonly EavSetupFactory $eavSetupFactory
    ) {
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        $eav = $this->eavSetupFactory->create(['setup' => $this->setup]);
        $types = 'simple,virtual,downloadable';
        $common = [
            'global' => Attribute::SCOPE_GLOBAL,
            'visible' => true,
            'required' => false,
            'user_defined' => true,
            'searchable' => false,
            'filterable' => false,
            'comparable' => false,
            'visible_on_front' => false,
            'used_in_product_listing' => true,
            'unique' => false,
            'apply_to' => $types,
            'group' => self::GROUP,
        ];
        $eav->addAttribute(Product::ENTITY, 'blokbay_sub_enabled', $common + [
            'type' => 'int',
            'label' => 'Sell as a crypto subscription',
            'input' => 'boolean',
            'source' => Boolean::class,
            'default' => '0',
            'sort_order' => 10,
            'note' => 'The price is charged every period: the customer pays each renewal in crypto from a Pay now link.',
        ]);
        $eav->addAttribute(Product::ENTITY, 'blokbay_sub_period', $common + [
            'type' => 'varchar',
            'label' => 'Billing period',
            'input' => 'select',
            'source' => Period::class,
            'default' => 'month',
            'sort_order' => 20,
        ]);
        $eav->addAttribute(Product::ENTITY, 'blokbay_sub_length', $common + [
            'type' => 'int',
            'label' => 'Number of payments',
            'input' => 'text',
            'frontend_class' => 'validate-digits',
            'default' => '0',
            'sort_order' => 30,
            'note' => 'Including the first one. 0 = until cancelled.',
        ]);
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function revert()
    {
        $eav = $this->eavSetupFactory->create(['setup' => $this->setup]);
        foreach (self::ATTRIBUTES as $code) {
            $eav->removeAttribute(Product::ENTITY, $code);
        }
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies()
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases()
    {
        return [];
    }
}
