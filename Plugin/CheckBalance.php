<?php
declare(strict_types=1);

namespace MageOS\GiftCard\Plugin;

use MageOS\GiftCard\Model\CartGiftCards;
use Magento\Checkout\Api\GuestPaymentInformationManagementInterface;
use Magento\Checkout\Api\PaymentInformationManagementInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Magento\Quote\Model\Quote;

/**
 * Stops the checkout when a gift card was spent, disabled or expired since the customer saw the total.
 *
 * Placing the order starts with saving the payment method, which collects the totals again: the card would then pay
 * less, or nothing, and the order would be placed at a higher price than the one shown. Observer\Redeem only sees the
 * new totals, so the balance is checked before.
 */
class CheckBalance
{
    /**
     * @param CartGiftCards $cartGiftCards
     * @param CartRepositoryInterface $quoteRepository
     * @param MaskedQuoteIdToQuoteIdInterface $maskedQuoteId
     */
    public function __construct(
        private readonly CartGiftCards $cartGiftCards,
        private readonly CartRepositoryInterface $quoteRepository,
        private readonly MaskedQuoteIdToQuoteIdInterface $maskedQuoteId
    ) {
    }

    /**
     * Check the cards of the cart; a cart that cannot be read is left to core, which reports it.
     *
     * @param PaymentInformationManagementInterface|GuestPaymentInformationManagementInterface $subject
     * @param int|string $cartId masked for a guest
     * @throws LocalizedException when the cards no longer cover what they pay
     */
    public function beforeSavePaymentInformation(
        PaymentInformationManagementInterface|GuestPaymentInformationManagementInterface $subject,
        $cartId
    ): void {
        $isGuest = $subject instanceof GuestPaymentInformationManagementInterface;
        try {
            $quote = $this->quoteRepository->getActive(
                $isGuest ? $this->maskedQuoteId->execute((string) $cartId) : (int) $cartId
            );
        } catch (NoSuchEntityException) {
            return;
        }
        // core refuses the cart of a customer reached through its masked ID
        if ($quote instanceof Quote && !($isGuest && $quote->getData('customer_id'))) {
            $this->cartGiftCards->checkBalance($quote);
        }
    }
}
