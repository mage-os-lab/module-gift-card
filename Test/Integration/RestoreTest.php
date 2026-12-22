<?php
declare(strict_types=1);

namespace MageOS\GiftCard\Test\Integration;

use MageOS\GiftCard\Model\GiftCards;
use MageOS\GiftCard\Observer\Restore;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Tests the money given back to the gift cards of an order, with core's order and invoices.
 */
#[DbIsolation(true)]
class RestoreTest extends TestCase
{
    /**
     * A payment declined on direct capture: both cards get back what they paid, whatever the unsaved invoice says.
     */
    public function testDeclinedCaptureRefillsTheCards(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $giftCards = $objectManager->get(GiftCards::class);
        $codes = [$giftCards->create(30.0), $giftCards->create(20.0)];
        $giftCards->debit($codes[0], 30.0, '000099016');
        $giftCards->debit($codes[1], 5.0, '000099016');
        $order = $objectManager->create(Order::class);
        $order->setIncrementId('000099016')->addData([
            'giftcard_code' => implode(',', $codes),
            'base_giftcard_amount' => 35.0,
        ]);
        $order->getInvoiceCollection()->addItem(
            $objectManager->create(Invoice::class)->setData('base_giftcard_amount', 35.0)
        );

        $objectManager->get(Restore::class)->execute(new Observer(['order' => $order, 'quote' => new DataObject()]));

        $this->assertSame([30.0, 20.0], array_map([$giftCards, 'getBalance'], $codes));
    }
}
