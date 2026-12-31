<?php
declare(strict_types=1);

namespace MageOS\GiftCard\Test\Unit;

use MageOS\GiftCard\Model\CartGiftCards;
use MageOS\GiftCard\Model\GiftCards;
use MageOS\GiftCard\Plugin\CheckBalance;
use Magento\Checkout\Api\GuestPaymentInformationManagementInterface;
use Magento\Checkout\Api\PaymentInformationManagementInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests that an order is not placed at a higher price than shown when a gift card was spent meanwhile.
 */
class CheckBalanceTest extends TestCase
{
    /**
     * Cards that still hold what the totals say they pay: nothing is refused nor saved.
     *
     * @param string|null $codes
     * @param float $amount
     */
    #[DataProvider('covered')]
    public function testCartWhoseCardsStillPayIsLeftAlone(?string $codes, float $amount): void
    {
        $quote = $this->quote($codes, $amount);
        $quote->expects($this->never())->method('collectTotals');

        $this->plugin($quote, 0)->beforeSavePaymentInformation(
            $this->createStub(PaymentInformationManagementInterface::class),
            12
        );
    }

    /**
     * Carts covered by cards A (20 left) and B (5 left).
     *
     * @return array<string, array{?string, float}>
     */
    public static function covered(): array
    {
        return [
            'no card' => [null, 0.0],
            'one card' => ['A', 20.0],
            'two cards' => ['A,B', 25.0],
            'a spent card that pays nothing' => ['SPENT', 0.0],
        ];
    }

    /**
     * Cards that hold less than what the totals say, wholly or partly spent: refused, with the new totals saved.
     *
     * @param string $codes
     * @param float $amount
     */
    #[DataProvider('notCovered')]
    public function testCartWhoseCardsWereSpentMeanwhileIsRefused(string $codes, float $amount): void
    {
        $apis = [PaymentInformationManagementInterface::class, GuestPaymentInformationManagementInterface::class];
        foreach ($apis as $api) {
            $quote = $this->quote($codes, $amount);
            $quote->expects($this->once())->method('collectTotals')->willReturnSelf();
            try {
                $this->plugin($quote, 1)->beforeSavePaymentInformation($this->createStub($api), '12');
                $this->fail('The cards no longer cover the amount.');
            } catch (LocalizedException $e) {
                $this->assertStringContainsString('balance has changed', $e->getMessage());
            }
        }
    }

    /**
     * Carts that cards A (20 left) and B (5 left) do not cover.
     *
     * @return array<string, array{string, float}>
     */
    public static function notCovered(): array
    {
        return [
            'spent' => ['SPENT', 20.0],
            'partly spent' => ['A', 20.01],
            'one of two' => ['A,SPENT', 25.0],
        ];
    }

    /**
     * A cart that does not exist, or a customer's cart reached by a guest, is left to core.
     */
    public function testCartThatCoreRefusesIsNotChecked(): void
    {
        $guest = $this->createStub(GuestPaymentInformationManagementInterface::class);
        $quote = $this->quote('SPENT', 20.0);
        $quote->setData('customer_id', 5);
        $quote->expects($this->never())->method('collectTotals');
        $this->plugin($quote, 0)->beforeSavePaymentInformation($guest, 'mask');

        $quote = $this->quote('SPENT', 20.0);
        $quote->expects($this->never())->method('collectTotals');
        $this->plugin($quote, 0, new NoSuchEntityException())->beforeSavePaymentInformation($guest, 'mask');
    }

    /**
     * Plugin on a store where card A holds 20, card B 5 and any other nothing.
     *
     * @param Quote $quote
     * @param int $saves times the cart is saved
     * @param NoSuchEntityException|null $error thrown when the cart is read
     */
    private function plugin(Quote $quote, int $saves, ?NoSuchEntityException $error = null): CheckBalance
    {
        $giftCards = $this->createStub(GiftCards::class);
        $giftCards->method('getBalance')->willReturnMap([['A', 20.0], ['B', 5.0], ['SPENT', null]]);
        $repository = $this->createMock(CartRepositoryInterface::class);
        $repository->expects($this->exactly($saves))->method('save')->with($quote);
        if ($error) {
            $repository->method('getActive')->willThrowException($error);
        } else {
            $repository->method('getActive')->willReturn($quote);
        }
        $masked = $this->createStub(MaskedQuoteIdToQuoteIdInterface::class);
        $masked->method('execute')->willReturn(12);
        return new CheckBalance(
            new CartGiftCards($giftCards, $repository, $masked, $this->createStub(CacheInterface::class)),
            $repository,
            $masked
        );
    }

    /**
     * Cart with cards applied, as its last totals left it.
     *
     * @param string|null $codes
     * @param float $amount
     * @return Quote&\PHPUnit\Framework\MockObject\MockObject
     */
    private function quote(?string $codes, float $amount): Quote
    {
        $quote = $this->getMockBuilder(Quote::class)->disableOriginalConstructor()
            ->onlyMethods(['collectTotals'])->getMock();
        $quote->setData('giftcard_code', $codes);
        $quote->setData('base_giftcard_amount', $amount);
        return $quote;
    }
}
