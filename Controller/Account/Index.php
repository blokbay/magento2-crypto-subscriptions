<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Subscriptions\Controller\Account;

use Magento\Customer\Model\Session;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Result\PageFactory;

/**
 * "Crypto subscriptions" page in the customer account (login required).
 */
class Index implements HttpGetActionInterface
{
    /**
     * @param PageFactory $pageFactory
     * @param Session $session
     * @param RedirectFactory $redirect
     * @param UrlInterface $url
     */
    public function __construct(
        private readonly PageFactory $pageFactory,
        private readonly Session $session,
        private readonly RedirectFactory $redirect,
        private readonly UrlInterface $url
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        if (!$this->session->isLoggedIn()) {
            $this->session->setBeforeAuthUrl($this->url->getUrl('blokbaysubs/account/index'));
            return $this->redirect->create()->setPath('customer/account/login');
        }
        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set(__('Crypto subscriptions'));
        return $page;
    }
}
