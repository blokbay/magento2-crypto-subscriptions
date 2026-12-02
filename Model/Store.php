<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Storage of subscriptions as plain arrays (the shape used by Schedule) and of the orders linked to them.
 */
class Store
{
    private const TABLE = 'blokbay_subscription';
    private const LINKS = 'blokbay_subscription_order';

    /**
     * Columns of the table and the keys used by Schedule.
     */
    private const MAP = ['next_at' => 'next', 'renewal_order_id' => 'renewal', 'suspended_at' => 'suspended'];

    /**
     * @param ResourceConnection $resource
     * @param Json $json
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Json $json
    ) {
    }

    /**
     * Subscription as an array, or null.
     *
     * @param int $id
     * @return array|null
     */
    public function get(int $id): ?array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow(
            $db->select()->from($this->resource->getTableName(self::TABLE))->where('entity_id = ?', $id)
        );
        return $row ? $this->toArray($row) : null;
    }

    /**
     * Subscriptions of a customer, newest first.
     *
     * @param int $customerId
     * @return array[]
     */
    public function forCustomer(int $customerId): array
    {
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll(
            $db->select()->from($this->resource->getTableName(self::TABLE))
                ->where('customer_id = ?', $customerId)->order('entity_id DESC')
        );
        return array_map([$this, 'toArray'], $rows);
    }

    /**
     * Ids of the subscriptions that the hourly check must look at.
     *
     * @return int[]
     */
    public function liveIds(): array
    {
        $db = $this->resource->getConnection();
        return array_map('intval', $db->fetchCol(
            $db->select()->from($this->resource->getTableName(self::TABLE), ['entity_id'])
                ->where('status IN (?)', Schedule::LIVE)->order('entity_id ASC')
        ));
    }

    /**
     * Creates a subscription; returns its id (0 when the order item already has one).
     *
     * @param array $data
     * @return int
     */
    public function create(array $data): int
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        if (!empty($data['parent_item_id']) && $db->fetchOne(
            $db->select()->from($table, ['entity_id'])->where('parent_item_id = ?', (int) $data['parent_item_id'])
        )) {
            return 0;
        }
        $db->insert($table, $this->toRow($data));
        return (int) $db->lastInsertId($table);
    }

    /**
     * Updates fields of a subscription.
     *
     * @param int $id
     * @param array $data
     * @return void
     */
    public function update(int $id, array $data): void
    {
        $db = $this->resource->getConnection();
        $db->update($this->resource->getTableName(self::TABLE), $this->toRow($data), ['entity_id = ?' => $id]);
    }

    /**
     * Links an order to a subscription (first order or renewal).
     *
     * @param int $orderId
     * @param int $subId
     * @param string $kind
     * @param int $due
     * @param int $applied
     * @return void
     */
    public function link(int $orderId, int $subId, string $kind, int $due = 0, int $applied = 0): void
    {
        $this->resource->getConnection()->insertOnDuplicate(
            $this->resource->getTableName(self::LINKS),
            ['order_id' => $orderId, 'subscription_id' => $subId, 'kind' => $kind, 'due_at' => $due,
                'applied_at' => $applied],
            ['kind', 'due_at']
        );
    }

    /**
     * Renewal link of an order whose payment is not applied yet: [subscription_id, due_at] or null.
     *
     * @param int $orderId
     * @return array|null
     */
    public function openRenewal(int $orderId): ?array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow(
            $db->select()->from($this->resource->getTableName(self::LINKS))
                ->where('order_id = ?', $orderId)->where('kind = ?', 'renewal')->where('applied_at = 0')
        );
        return $row ?: null;
    }

    /**
     * True when the order is a renewal order of a subscription.
     *
     * @param int $orderId
     * @return bool
     */
    public function isRenewal(int $orderId): bool
    {
        $db = $this->resource->getConnection();
        return (bool) $db->fetchOne(
            $db->select()->from($this->resource->getTableName(self::LINKS), ['subscription_id'])
                ->where('order_id = ?', $orderId)->where('kind = ?', 'renewal')
        );
    }

    /**
     * Marks the payment of a renewal order as applied; false when another process applied it first.
     *
     * @param int $orderId
     * @param int $subId
     * @param int $now
     * @return bool
     */
    public function markApplied(int $orderId, int $subId, int $now): bool
    {
        return $this->resource->getConnection()->update(
            $this->resource->getTableName(self::LINKS),
            ['applied_at' => $now],
            ['order_id = ?' => $orderId, 'subscription_id = ?' => $subId, 'applied_at = ?' => 0]
        ) > 0;
    }

    /**
     * True when subscriptions were already created from this order.
     *
     * @param int $orderId
     * @return bool
     */
    public function hasParent(int $orderId): bool
    {
        $db = $this->resource->getConnection();
        return (bool) $db->fetchOne(
            $db->select()->from($this->resource->getTableName(self::LINKS), ['subscription_id'])
                ->where('order_id = ?', $orderId)->where('kind = ?', 'parent')
        );
    }

    /**
     * Database row as the array used by Schedule.
     *
     * @param array $row
     * @return array
     */
    private function toArray(array $row): array
    {
        $out = [];
        foreach ($row as $k => $v) {
            $out[self::MAP[$k] ?? $k] = $v;
        }
        $out['id'] = (int) $row['entity_id'];
        foreach (['customer_id', 'store_id', 'product_id', 'length', 'payments', 'anchor', 'next', 'renewal',
            'suspended', 'parent_order_id', 'started_at', 'ended_at', 'last_notice_at'] as $k) {
            $out[$k] = (int) ($out[$k] ?? 0);
        }
        try {
            $rem = $this->json->unserialize((string) ($row['reminders'] ?? '[]'));
        } catch (\InvalidArgumentException $e) {
            $rem = [];
        }
        $out['reminders'] = is_array($rem) ? array_map('intval', $rem) : [];
        return $out;
    }

    /**
     * Array of Schedule keys as a database row.
     *
     * @param array $data
     * @return array
     */
    private function toRow(array $data): array
    {
        $flip = array_flip(self::MAP);
        $row = [];
        foreach ($data as $k => $v) {
            if ($k === 'id' || $k === 'entity_id') {
                continue;
            }
            $col = $flip[$k] ?? $k;
            $row[$col] = $col === 'reminders' ? $this->json->serialize(array_values(array_map('intval', (array) $v)))
                : $v;
        }
        return $row;
    }
}
