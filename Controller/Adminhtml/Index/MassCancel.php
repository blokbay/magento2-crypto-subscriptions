<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Controller\Adminhtml\Index;

use Blokbay\Subscriptions\Model\Renewals;
use Blokbay\Subscriptions\Model\ResourceModel\Subscription\CollectionFactory;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Ui\Component\MassAction\Filter;

/**
 * Mass action of the grid: cancel the selected subscriptions (at the end of the paid period when still running).
 */
class MassCancel extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Blokbay_Subscriptions::subscriptions';

    /**
     * @param Context $context
     * @param Filter $filter
     * @param CollectionFactory $collectionFactory
     * @param Renewals $renewals
     */
    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly CollectionFactory $collectionFactory,
        private readonly Renewals $renewals
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $collection = $this->filter->getCollection($this->collectionFactory->create());
        $done = 0;
        foreach ($collection->getAllIds() as $id) {
            if ($this->renewals->cancel((int) $id) !== '') {
                ++$done;
            }
        }
        $this->messageManager->addSuccessMessage(__('%1 subscription(s) cancelled.', $done));
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
