<?php

declare(strict_types=1);

namespace JamsrPay\Gateway\Controller\Checkout;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;

class ReturnAction extends Action
{
    public function __construct(Context $context, private readonly Session $checkoutSession)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $order = $this->checkoutSession->getLastRealOrder();
        if ($order && $order->getEntityId()) {
            return $this->resultRedirectFactory->create()->setPath('checkout/onepage/success');
        }
        return $this->resultRedirectFactory->create()->setPath('checkout/cart');
    }
}
