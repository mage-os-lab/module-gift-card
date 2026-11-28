<?php
declare(strict_types=1);

namespace MageOS\GiftCard\Test\Unit;

use MageOS\GiftCard\Plugin\ValidateProduct;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type\AbstractType;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * Tests the gift card checks made before the product type drops the attributes that do not apply to it.
 */
#[AllowMockObjectsWithoutExpectations]
class ValidateProductTest extends TestCase
{
    /**
     * A new gift card turned into a simple product by a weight is refused: it has no stored flag to fall back on.
     */
    public function testNewGiftCardWithAWeightIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        $this->validate($this->product(['type_id' => 'simple', 'weight' => 1, 'is_giftcard' => 1]));
    }

    /**
     * A new virtual gift card with a minimum above 0 is accepted.
     */
    public function testNewVirtualGiftCardIsAccepted(): void
    {
        $this->validate($this->product([
            'type_id' => 'virtual',
            'is_giftcard' => 1,
            'giftcard_amount_min' => 20,
            'giftcard_amount_max' => 200,
        ]));

        $this->addToAssertionCount(1);
    }

    /**
     * A new simple product that is not a gift card is left alone.
     */
    public function testNewSimpleProductIsAccepted(): void
    {
        $this->validate($this->product(['type_id' => 'simple', 'weight' => 1]));

        $this->addToAssertionCount(1);
    }

    /**
     * Run the plugin on a product. These cases never query the variants or parents, so the plugin is built without
     * its collection factory (a generated class, missing outside a Magento install).
     *
     * @param Product $product
     */
    private function validate(Product $product): void
    {
        (new \ReflectionClass(ValidateProduct::class))->newInstanceWithoutConstructor()
            ->beforeBeforeSave($this->createStub(AbstractType::class), $product);
    }

    /**
     * A new product holding the data given.
     *
     * @param array<string, mixed> $data
     */
    private function product(array $data): Product
    {
        $product = $this->getMockBuilder(Product::class)->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getTypeId'])->getMock();
        $product->method('getId')->willReturn(null);
        $product->method('getTypeId')->willReturn($data['type_id']);
        $product->setData($data);
        return $product;
    }
}
