<?php
declare(strict_types=1);

namespace MageOS\GiftCard\Test\Integration;

use MageOS\GiftCard\Model\GiftCards;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Item;
use Magento\Sales\Model\Order\Payment;
use Magento\Sales\Model\Order\RefundAdapterInterface;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Tests the refund of bought gift cards through core's refund, which sends the money before its event.
 */
#[DbIsolation(true)]
class RefundTest extends TestCase
{
    private const ORDER_ID = 99005;
    private const ITEM_ID = 99501;

    /**
     * A spent card: the credit memo is refused, and the payment is never refunded.
     */
    public function testSpentCardIsRefusedBeforeThePaymentIsRefunded(): void
    {
        $giftCards = Bootstrap::getObjectManager()->get(GiftCards::class);
        $code = $giftCards->create(50.0, ['order_id' => self::ORDER_ID, 'order_item_id' => self::ITEM_ID]);
        $giftCards->debit($code, 13.0, '000099005');
        $payment = $this->createMock(Payment::class);
        $payment->expects($this->never())->method('refund');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('already spent for $13.00');
        $this->refund($payment);
    }

    /**
     * An unspent card is already disabled when the payment is refunded.
     */
    public function testUnspentCardIsDisabledBeforeThePaymentIsRefunded(): void
    {
        $giftCards = Bootstrap::getObjectManager()->get(GiftCards::class);
        $giftCards->create(50.0, ['order_id' => self::ORDER_ID, 'order_item_id' => self::ITEM_ID]);
        $payment = $this->createMock(Payment::class);
        $payment->expects($this->once())->method('refund')->willReturnCallback(
            function () use ($giftCards, $payment): Payment {
                $this->assertSame(0.0, $giftCards->getHeldByOrder(self::ORDER_ID));
                return $payment;
            }
        );

        $this->refund($payment);
    }

    /**
     * Refund the only line of a paid order, a gift card of 50, online.
     *
     * @param Payment $payment
     */
    private function refund(Payment $payment): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $order = $objectManager->create(Order::class);
        $order->setId(self::ORDER_ID)->setIncrementId('000099006')->setBaseCurrencyCode('USD')
            ->setBaseTotalPaid(50.0);
        $order->setData(Order::PAYMENT, $payment);
        $orderItem = $objectManager->create(Item::class);
        $orderItem->setId(self::ITEM_ID)->setQtyOrdered(1)->setQtyInvoiced(1)->setOrder($order);
        $item = $objectManager->create(Creditmemo\Item::class);
        $item->setOrderItem($orderItem)->setQty(1);
        $creditmemo = $objectManager->create(Creditmemo::class);
        $creditmemo->setOrder($order)->setState(Creditmemo::STATE_REFUNDED)->setBaseGrandTotal(50.0)->setItems([$item]);

        $objectManager->get(RefundAdapterInterface::class)->refund($creditmemo, $order, true);
    }
}
