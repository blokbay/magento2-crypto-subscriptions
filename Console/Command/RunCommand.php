<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Console\Command;

use Blokbay\Subscriptions\Model\Renewals;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Console\Cli;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento blokbay:subscriptions:run [--time=<unix>] [--subscription=<id>]: runs the renewal cycle now (the cron job runs it every hour).
 */
class RunCommand extends Command
{
    /**
     * @param State $state
     * @param Renewals $renewals
     * @param string|null $name
     */
    public function __construct(
        private readonly State $state,
        private readonly Renewals $renewals,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('blokbay:subscriptions:run')
            ->setDescription('Runs the renewal cycle of the Blokbay crypto subscriptions now.')
            ->addOption('time', null, InputOption::VALUE_REQUIRED, 'Unix time to use as "now" (tests).')
            ->addOption('subscription', null, InputOption::VALUE_REQUIRED, 'Check this subscription only.');
        parent::configure();
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->state->setAreaCode(Area::AREA_CRONTAB);
        } catch (\Magento\Framework\Exception\LocalizedException $e) {
            // Area already set.
            unset($e);
        }
        $time = $input->getOption('time');
        $only = $input->getOption('subscription');
        $done = $this->renewals->run(is_numeric($time) ? (int) $time : null, is_numeric($only) ? (int) $only : null);
        $output->writeln('done ' . json_encode($done ?: new \stdClass()));
        return Cli::RETURN_SUCCESS;
    }
}
