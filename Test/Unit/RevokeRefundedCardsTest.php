<?php
declare(strict_types=1);

namespace MageOS\GiftCard\Test\Unit;

use MageOS\GiftCard\Model\GiftCards;
use MageOS\GiftCard\Plugin\RevokeRefundedCards;
use Magento\Directory\Model\Currency;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\RefundAdapterInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * Tests which cards a credit memo disables, and which credit memos are refused.
 */
class RevokeRefundedCardsTest extends TestCase
{
    /**
     * A credit memo disables the cards of the refunded line and notes those already spent.
     */
    public function testCreditMemoDisablesTheCardsOfTheRefundedLine(): void
    {
        $giftCards = $this->createMock(GiftCards::class);
        $giftCards->expects($this->once())->method('revoke')->with(42, 2)
            ->willReturn([['code' => 'ABCDEF1234', 'balance' => 10.0, 'initial_balance' => 25.0]]);
        $giftCards->method('mask')->willReturnCallback(fn (string $code) => '…' . substr($code, -4));
        $order = $this->createStub(Order::class);
        $order->method('getBaseCurrency')->willReturn($this->currency());
        $comments = [];
        $order->method('addCommentToStatusHistory')->willReturnCallback(
            function (string $comment) use (&$comments, $order) {
                $comments[] = $comment;
                return $order;
            }
        );
        $item = new DataObject(['qty' => 2, 'order_item_id' => 42, 'order_item' => new DataObject()]);
        $creditmemo = $this->creditmemo($order);
        $creditmemo->method('getAllItems')->willReturn([$item]);
        $creditmemo->method('getData')->willReturnMap([['base_adjustment_negative', null, 15.0]]);

        $this->refund($giftCards, $creditmemo);

        $this->assertCount(1, $comments);
        $this->assertStringContainsString('…1234', $comments[0]);
    }

    /**
     * Refunding a card the customer already spent is refused, unless the adjustment fee takes the spent part back.
     */
    public function testCreditMemoOfASpentCardNeedsAnAdjustmentFee(): void
    {
        $giftCards = $this->createStub(GiftCards::class);
        $giftCards->method('revoke')
            ->willReturn([['code' => 'ABCDEF1234', 'balance' => 10.0, 'initial_balance' => 25.0]]);
        $order = $this->createStub(Order::class);
        $order->method('getBaseCurrency')->willReturn($this->currency());
        $item = new DataObject(['qty' => 1, 'order_item_id' => 42, 'order_item' => new DataObject()]);
        $creditmemo = $this->creditmemo($order);
        $creditmemo->method('getAllItems')->willReturn([$item]);
        $creditmemo->method('getData')->willReturnMap([['base_adjustment_negative', null, 14.99]]);

        $this->expectException(LocalizedException::class);
        $this->refund($giftCards, $creditmemo);
    }

    /**
     * A refund by adjustment alone, with no quantity, disables no card: it is refused when the customer would
     * keep active cards and money for more than was paid.
     */
    public function testAdjustmentRefundThatLeavesTheCardsActiveIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->refundByAdjustment(50.0, 50.0);
    }

    /**
     * A goodwill adjustment on the rest of the order is still accepted.
     */
    public function testSmallAdjustmentRefundOnAMixedOrderIsAccepted(): void
    {
        $this->refundByAdjustment(80.0, 5.0);
        $this->addToAssertionCount(1);
    }

    /**
     * The earlier credit memos of the order count: one more is refused when together they go too far.
     */
    public function testEarlierRefundsOfTheOrderCount(): void
    {
        $this->refundByAdjustment(80.0, 5.0, 25.0);
        $this->expectException(LocalizedException::class);
        $this->refundByAdjustment(80.0, 5.0, 26.0);
    }

    /**
     * Credit memo without quantities on an order whose 50 gift card is still active.
     *
     * @param float $paid
     * @param float $amount of this credit memo, which core has not added to the order yet
     * @param float $refunded by the earlier credit memos of the order
     */
    private function refundByAdjustment(float $paid, float $amount, float $refunded = 0.0): void
    {
        $giftCards = $this->createStub(GiftCards::class);
        $giftCards->method('getHeldByOrder')->willReturn(50.0);
        $order = $this->createStub(Order::class);
        $order->method('getId')->willReturn(5);
        $order->method('getBaseCurrency')->willReturn($this->currency());
        $order->method('getBaseTotalPaid')->willReturn($paid);
        $order->method('getBaseTotalRefunded')->willReturn($refunded);
        $creditmemo = $this->creditmemo($order);
        $creditmemo->method('getAllItems')->willReturn([]);
        $creditmemo->method('getBaseGrandTotal')->willReturn($amount);

        $this->refund($giftCards, $creditmemo);
    }

    /**
     * Core does not refund a credit memo in another state: no card is disabled either.
     */
    public function testCreditMemoThatCoreIgnoresDisablesNothing(): void
    {
        $giftCards = $this->createMock(GiftCards::class);
        $giftCards->expects($this->never())->method('revoke');

        $this->refund($giftCards, $this->creditmemo($this->createStub(Order::class), Creditmemo::STATE_OPEN));
    }

    /**
     * Run the plugin as core does, before the payment is refunded.
     *
     * @param GiftCards $giftCards
     * @param Creditmemo $creditmemo
     */
    private function refund(GiftCards $giftCards, Creditmemo $creditmemo): void
    {
        (new RevokeRefundedCards($giftCards))
            ->beforeRefund($this->createStub(RefundAdapterInterface::class), $creditmemo);
    }

    /**
     * Credit memo of the order.
     *
     * @param Order $order
     * @param int $state
     * @return Creditmemo&Stub
     */
    private function creditmemo(Order $order, int $state = Creditmemo::STATE_REFUNDED): Creditmemo&Stub
    {
        $creditmemo = $this->createStub(Creditmemo::class);
        $creditmemo->method('getState')->willReturn($state);
        $creditmemo->method('getOrder')->willReturn($order);
        return $creditmemo;
    }

    /**
     * Base currency that formats amounts as plain numbers.
     */
    private function currency(): Currency
    {
        $currency = $this->createStub(Currency::class);
        $currency->method('formatTxt')->willReturnCallback(fn ($amount) => (string) $amount);
        return $currency;
    }
}
