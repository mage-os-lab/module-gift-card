<?php
declare(strict_types=1);

namespace MageOS\GiftCard\Test\Unit;

use MageOS\GiftCard\Observer\WarnOnEdit;
use Magento\Directory\Model\Currency;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Message\ManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests that an admin who edits an order is told its gift cards are not carried over.
 */
class WarnOnEditTest extends TestCase
{
    /**
     * Only the edit of an order that used some warns.
     *
     * @param int $used
     * @param bool $reordered
     * @param int $warnings
     */
    #[DataProvider('orders')]
    public function testEditOfAnOrderThatUsedThemWarns(int $used, bool $reordered, int $warnings): void
    {
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects($this->exactly($warnings))->method('addWarningMessage')
            ->with($this->stringContains('30'));
        $currency = $this->createStub(Currency::class);
        $currency->method('formatTxt')->willReturnCallback(fn (float $amount): string => (string) $amount);
        $order = new DataObject([
            'base_giftcard_amount' => $used,
            'reordered' => $reordered,
            'base_currency' => $currency,
        ]);

        (new WarnOnEdit($messages))->execute(new Observer(['order' => $order]));
    }

    /**
     * What the order used, whether it is ordered again rather than edited, and the warnings shown.
     *
     * @return array<string, array{int, bool, int}>
     */
    public static function orders(): array
    {
        return [
            'edited' => [30, false, 1],
            'ordered again' => [30, true, 0],
            'none used' => [0, false, 0],
        ];
    }
}
