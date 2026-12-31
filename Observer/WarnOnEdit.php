<?php
declare(strict_types=1);

namespace MageOS\GiftCard\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface;

/**
 * Tells the admin who edits an order that the gift cards used on it are not carried over.
 *
 * Editing an order places a new one and cancels the old one, which gives the money back, but only after the new
 * order is placed: it cannot use them.
 */
class WarnOnEdit implements ObserverInterface
{
    /**
     * @param ManagerInterface $messageManager
     */
    public function __construct(private readonly ManagerInterface $messageManager)
    {
    }

    /**
     * Warn when an edit starts; a reorder leaves the old order as it is.
     *
     * @param Observer $observer
     */
    public function execute(Observer $observer): void
    {
        $order = $observer->getData('order');
        $used = (float) $order->getData('base_giftcard_amount');
        if ($used > 0 && !$order->getData('reordered')) {
            $this->messageManager->addWarningMessage((string) __(
                '%1 of this order was paid with gift cards. The new order will not use them: '
                . 'when you submit it, this order is canceled and the amount goes back to the cards.',
                $order->getBaseCurrency()->formatTxt($used)
            ));
        }
    }
}
