<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Cron;

use Blokbay\Subscriptions\Model\Renewals;

/**
 * Hourly check of the crypto subscriptions.
 */
class Run
{
    /**
     * @param Renewals $renewals
     */
    public function __construct(private readonly Renewals $renewals)
    {
    }

    /**
     * Runs the renewal cycle.
     *
     * @return void
     */
    public function execute(): void
    {
        $this->renewals->run();
    }
}
