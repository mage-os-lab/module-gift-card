<?php
declare(strict_types=1);

namespace MageOS\GiftCard\Test\Integration;

use MageOS\GiftCard\Cron\IssueMissing;
use MageOS\GiftCard\Model\Issuer;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Tests which paid invoices the job that issues missing gift cards finds in the database.
 */
#[DbIsolation(true)]
class IssueMissingTest extends TestCase
{
    /**
     * An open invoice captured an hour ago issues the cards of a gift card line last saved eight days ago.
     */
    public function testInvoiceCapturedLateOnAnOldLineIsFound(): void
    {
        $old = gmdate('Y-m-d H:i:s', time() - 8 * 86400);
        $orderId = $this->insert('sales_order', [
            'increment_id' => '000099501',
            'total_item_count' => 1,
            'created_at' => $old,
            'updated_at' => $old,
        ]);
        $itemId = $this->insert('sales_order_item', [
            'order_id' => $orderId,
            'product_type' => 'virtual',
            'is_giftcard' => 1,
            'qty_ordered' => 1,
            'qty_invoiced' => 1,
            'no_discount' => 0,
            'base_price' => 50,
            'row_total' => 50,
            'base_row_total' => 50,
            'row_invoiced' => 50,
            'base_row_invoiced' => 50,
            'created_at' => $old,
            'updated_at' => $old,
        ]);
        $invoiceId = $this->insert('sales_invoice', [
            'order_id' => $orderId,
            'state' => Invoice::STATE_PAID,
            'created_at' => $old,
            'updated_at' => gmdate('Y-m-d H:i:s', time() - 3600),
        ]);
        $this->insert('sales_invoice_item', [
            'parent_id' => $invoiceId,
            'order_item_id' => $itemId,
            'qty' => 1,
            'base_row_total_incl_tax' => 50,
        ]);

        $invoice = $this->createStub(Invoice::class);
        $invoice->method('getState')->willReturn(Invoice::STATE_PAID);
        $order = $this->createStub(Order::class);
        $order->method('getInvoiceCollection')->willReturn([$invoice]);
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('get')->willReturnCallback(
            fn (int $id) => $id === $orderId ? $order : throw new NoSuchEntityException()
        );
        $issuer = $this->createMock(Issuer::class);
        $issuer->expects($this->once())->method('issue')->with($invoice, [$itemId => 1])->willReturn(1);

        Bootstrap::getObjectManager()
            ->create(IssueMissing::class, ['issuer' => $issuer, 'orderRepository' => $orders])
            ->execute();
    }

    /**
     * Insert a row in a sales table and return its ID.
     *
     * @param string $table
     * @param array<string, mixed> $row
     */
    private function insert(string $table, array $row): int
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection('sales');
        $connection->insert($resource->getTableName($table, 'sales'), $row);
        return (int) $connection->lastInsertId($resource->getTableName($table, 'sales'));
    }
}
