<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Model;

/**
 * Renewal calendar of a crypto subscription: pure functions, no Magento calls, unit tested on their own.
 *
 * The customer pays one period in advance. "next" is the end of the period already paid (the due date of the next
 * payment). Some days before "next" a renewal order is created and the payment link is emailed; reminders follow after
 * the due date; after the grace period an unpaid subscription is suspended and, after more days, it expires. Nothing is
 * ever charged automatically: every renewal is paid by the customer from the link. All times are Unix timestamps (UTC).
 */
class Schedule
{
    public const DAY = 86400;
    public const PERIODS = ['week', 'month', 'year'];

    /**
     * Statuses whose subscription still needs the hourly check.
     */
    public const LIVE = ['active', 'suspended', 'pending_cancel'];

    /**
     * Default renewal settings.
     */
    public const DEFAULTS = [
        'invoice_days' => 3,
        'reminder_days' => [0, 3],
        'grace_days' => 7,
        'expire_days' => 14,
    ];

    /**
     * Valid billing period ("month" when unknown).
     *
     * @param mixed $period
     * @return string
     */
    public function period($period): string
    {
        return in_array($period, self::PERIODS, true) ? $period : 'month';
    }

    /**
     * Day of the month (1-31) of a timestamp, in UTC.
     *
     * @param int $ts
     * @return int
     */
    public function dayOf(int $ts): int
    {
        return (int) gmdate('j', $ts);
    }

    /**
     * Adds one billing period.
     *
     * Months and years keep the day of the month of the start ($anchor), moved to the last day when the month is
     * shorter (31 January, 28/29 February, 31 March), and keep the time of day.
     *
     * @param int $ts
     * @param string $period
     * @param int $anchor
     * @return int
     */
    public function addPeriod(int $ts, string $period, int $anchor = 0): int
    {
        $period = $this->period($period);
        if ($period === 'week') {
            return $ts + 7 * self::DAY;
        }
        $anchor = ($anchor >= 1 && $anchor <= 31) ? $anchor : $this->dayOf($ts);
        $y = (int) gmdate('Y', $ts);
        $m = (int) gmdate('n', $ts);
        if ($period === 'year') {
            ++$y;
        } else {
            ++$m;
            if ($m > 12) {
                $m = 1;
                ++$y;
            }
        }
        $dim = (int) gmdate('t', gmmktime(0, 0, 0, $m, 1, $y));
        $d = min($anchor, $dim);
        return gmmktime((int) gmdate('G', $ts), (int) gmdate('i', $ts), (int) gmdate('s', $ts), $m, $d, $y);
    }

    /**
     * Cleans the renewal settings (non-negative whole days, reminders sorted and within the grace period).
     *
     * @param array $cfg
     * @return array
     */
    public function config(array $cfg): array
    {
        $out = self::DEFAULTS;
        foreach (['invoice_days', 'grace_days', 'expire_days'] as $k) {
            if (isset($cfg[$k]) && is_numeric($cfg[$k])) {
                $out[$k] = max(0, min(365, (int) $cfg[$k]));
            }
        }
        if (isset($cfg['reminder_days'])) {
            $out['reminder_days'] = $this->daysList($cfg['reminder_days'], $out['grace_days']);
        }
        return $out;
    }

    /**
     * Reminder days from "0, 3, 5" (or an array): unique, sorted, from 0 to the day before the suspension.
     *
     * @param mixed $value
     * @param int $max
     * @return int[]
     */
    public function daysList($value, int $max): array
    {
        $items = is_array($value) ? $value : explode(',', (string) $value);
        $days = [];
        foreach ($items as $v) {
            $v = trim((string) $v);
            if ($v !== '' && ctype_digit($v) && (int) $v < $max) {
                $days[(int) $v] = (int) $v;
            }
        }
        sort($days);
        return array_values($days);
    }

    /**
     * Start of a new subscription paid at $paidAt: the first period is paid, the next payment is due one period later.
     *
     * @param int $paidAt
     * @param string $period
     * @return array next, anchor, payments
     */
    public function start(int $paidAt, string $period): array
    {
        $anchor = $this->dayOf($paidAt);
        return ['next' => $this->addPeriod($paidAt, $period, $anchor), 'anchor' => $anchor, 'payments' => 1];
    }

    /**
     * Dates after a renewal payment.
     *
     * Paid while active (before the end of the grace period): the new period starts at the old due date, so the
     * calendar never drifts. Paid while suspended: the new period starts at the payment, because the customer had no
     * access in the meantime.
     *
     * @param array $sub
     * @param int $paidAt
     * @return array next, anchor, payments
     */
    public function afterPayment(array $sub, int $paidAt): array
    {
        $period = $this->period($sub['period'] ?? '');
        if (($sub['status'] ?? '') === 'suspended') {
            $base = max($paidAt, (int) $sub['next']);
            $anchor = $this->dayOf($base);
        } else {
            $base = (int) $sub['next'];
            $anchor = !empty($sub['anchor']) ? (int) $sub['anchor'] : $this->dayOf($base);
        }
        return [
            'next' => $this->addPeriod($base, $period, $anchor),
            'anchor' => $anchor,
            'payments' => (int) ($sub['payments'] ?? 0) + 1,
        ];
    }

    /**
     * True when a subscription with a fixed number of payments has received all of them.
     *
     * @param array $sub
     * @return bool
     */
    public function allPaid(array $sub): bool
    {
        $length = (int) ($sub['length'] ?? 0);
        return $length > 0 && (int) ($sub['payments'] ?? 0) >= $length;
    }

    /**
     * What the hourly check must do now for one subscription.
     *
     * Fields used: status, next, renewal (open renewal order id, 0 when none), reminders (offsets already sent),
     * suspended (time of the suspension), payments, length.
     *
     * @param array $sub
     * @param int $now
     * @param array $cfg
     * @return array action (none, invoice, remind, suspend, expire, end, cancel) and, for remind, the offsets to mark
     */
    public function decide(array $sub, int $now, array $cfg): array
    {
        $cfg = $this->config($cfg);
        $status = (string) ($sub['status'] ?? '');
        $next = (int) ($sub['next'] ?? 0);
        $none = ['action' => 'none'];
        if ($status === 'pending_cancel') {
            return $now >= $next ? ['action' => 'cancel'] : $none;
        }
        if ($status === 'suspended') {
            $since = (int) ($sub['suspended'] ?? 0);
            return $now >= $since + $cfg['expire_days'] * self::DAY ? ['action' => 'expire'] : $none;
        }
        if ($status !== 'active' || $next <= 0) {
            return $none;
        }
        if ($this->allPaid($sub)) {
            return $now >= $next ? ['action' => 'end'] : $none;
        }
        if (empty($sub['renewal'])) {
            return $now >= $next - $cfg['invoice_days'] * self::DAY ? ['action' => 'invoice'] : $none;
        }
        if ($now >= $next + $cfg['grace_days'] * self::DAY) {
            return ['action' => 'suspend'];
        }
        $sent = array_map('intval', isset($sub['reminders']) && is_array($sub['reminders']) ? $sub['reminders'] : []);
        $due = [];
        foreach ($cfg['reminder_days'] as $d) {
            if ($now >= $next + $d * self::DAY && !in_array($d, $sent, true)) {
                $due[] = $d;
            }
        }
        // After a pause of the cron several reminders may be due: one email only, all of them marked as sent.
        return $due ? ['action' => 'remind', 'mark' => $due] : $none;
    }

    /**
     * Status after the customer (or the store) cancels.
     *
     * While the paid period is running the subscription stays usable until its end ("pending_cancel"); after the due
     * date, or when it is suspended, it is cancelled at once. Empty string: it cannot be cancelled.
     *
     * @param array $sub
     * @param int $now
     * @return string
     */
    public function statusAfterCancel(array $sub, int $now): string
    {
        $status = (string) ($sub['status'] ?? '');
        if ($status === 'suspended') {
            return 'cancelled';
        }
        if ($status !== 'active') {
            return '';
        }
        return $now < (int) ($sub['next'] ?? 0) ? 'pending_cancel' : 'cancelled';
    }

    /**
     * Last moment on which the open renewal can be paid before the suspension (due date + grace period).
     *
     * @param array $sub
     * @param array $cfg
     * @return int
     */
    public function payBy(array $sub, array $cfg): int
    {
        return (int) $sub['next'] + $this->config($cfg)['grace_days'] * self::DAY;
    }

    /**
     * Moment on which a suspended subscription expires.
     *
     * @param array $sub
     * @param array $cfg
     * @return int
     */
    public function expiresAt(array $sub, array $cfg): int
    {
        return (int) ($sub['suspended'] ?? 0) + $this->config($cfg)['expire_days'] * self::DAY;
    }
}
