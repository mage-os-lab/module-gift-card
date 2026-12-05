<?php
declare(strict_types=1);

namespace MageOS\GiftCard\Model\Total;

use MageOS\GiftCard\Model\GiftCards;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Api\Data\ShippingAssignmentInterface;
use Magento\Quote\Model\Quote as QuoteModel;
use Magento\Quote\Model\Quote\Address\Total;
use Magento\Quote\Model\Quote\Address\Total\AbstractTotal;

/**
 * Pays part or all of the quote with the applied gift cards, in the order applied, each capped by its balance
 * and what is left of the grand total. Redeem debits them with the same rule.
 *
 * Gift cards in the cart cannot be paid with a gift card: it would extend a card's expiry or turn a goodwill
 * card into a new one.
 */
class Quote extends AbstractTotal
{
    /**
     * @param GiftCards $giftCards
     * @param PriceCurrencyInterface $priceCurrency
     */
    public function __construct(
        private readonly GiftCards $giftCards,
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
        $this->setCode('giftcard');
    }

    /**
     * The address that carries no items (billing, or shipping of a virtual cart) is skipped.
     *
     * Multi-address checkout places one order per address without the quote submit events Redeem debits on:
     * no gift card is deducted there, or the orders would be reduced with no debit.
     *
     * @param QuoteModel $quote
     * @param ShippingAssignmentInterface $shippingAssignment
     * @param Total $total
     */
    public function collect(QuoteModel $quote, ShippingAssignmentInterface $shippingAssignment, Total $total)
    {
        if ($quote->getIsMultiShipping()) {
            $quote->setData('base_giftcard_amount', 0.0)->setData('giftcard_amount', 0.0);
            return $this;
        }
        if (!$shippingAssignment->getItems()) {
            return $this;
        }
        $payable = (float) $total->getBaseGrandTotal();
        foreach ($quote->getAllVisibleItems() as $item) {
            if ($item->getProduct()->getData('is_giftcard')) {
                // row_total_incl_tax carries the tax before the discount, not what the line weighs in the grand total
                $payable -= (float) $item->getBaseRowTotal() + (float) $item->getBaseTaxAmount()
                    + (float) $item->getBaseDiscountTaxCompensationAmount() - (float) $item->getBaseDiscountAmount();
            }
        }
        $baseAmount = 0.0;
        foreach (array_filter(explode(',', (string) $quote->getData('giftcard_code'))) as $code) {
            $left = $payable - $baseAmount;
            $baseAmount += min((float) $this->giftCards->getBalance($code), max($left, 0.0));
        }
        $amount = min(
            $this->priceCurrency->convertAndRound($baseAmount, $quote->getStore()),
            (float) $total->getGrandTotal()
        );

        $total->setBaseGrandTotal($total->getBaseGrandTotal() - $baseAmount);
        $total->setGrandTotal($total->getGrandTotal() - $amount);
        $quote->setData('base_giftcard_amount', $baseAmount)->setData('giftcard_amount', $amount);
        return $this;
    }

    /**
     * Total segment shown in the cart and checkout summary.
     *
     * @param QuoteModel $quote
     * @param Total $total
     * @return array<string, mixed>
     */
    public function fetch(QuoteModel $quote, Total $total)
    {
        $amount = (float) $quote->getData('giftcard_amount');
        return $amount > 0
            ? ['code' => $this->getCode(), 'title' => __('Gift Card'), 'value' => -$amount]
            : [];
    }
}
