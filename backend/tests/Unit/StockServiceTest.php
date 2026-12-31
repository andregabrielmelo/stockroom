<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\exceptions\ValidationException;
use app\domain\inventory\models\StockMovement;
use app\domain\inventory\models\StockReservation;
use app\domain\inventory\services\StockService;
use app\domain\inventory\services\StockServiceInterface;
use app\domain\orders\models\Order;
use LogicException;
use tests\Support\DomainFixtures;
use tests\Support\TestCase;
use Yii;
use yii\db\Connection;

/**
 * StockService's reservations (ADR 019): it alone writes them and their effect on the balances,
 * for every product of an order or for none. OrdersTest covers the same through the API.
 */
final class StockServiceTest extends TestCase
{
    use DomainFixtures;

    public function testReservingHoldsEveryProductOrNone(): void
    {
        $cable = $this->product('CB-1');
        $clip = $this->product('CL-1');
        $this->setStock($cable, 10);
        $this->setStock($clip, 2);
        $order = $this->order();

        try {
            $this->stock()->reserve($order->id, [$cable->id => 5, $clip->id => 3]);
            $this->fail('Reserved more than is available.');
        } catch (ValidationException $e) {
            $this->assertSame(['lines' => ['Not enough stock to confirm this order.', 'CL-1: 2 available, 3 ordered.']], $e->errors);
        }

        $this->assertSame([0, 0], [$this->balance($cable)->reserved, $this->balance($clip)->reserved]);
        $this->assertFalse(StockReservation::find()->exists());
    }

    public function testReservingRecordsEachProductAndRaisesItsReserved(): void
    {
        $cable = $this->product('CB-1');
        $clip = $this->product('CL-1');
        $this->setStock($cable, 10);
        $this->setStock($clip, 2);
        $order = $this->order();

        $this->stock()->reserve($order->id, [$cable->id => 5, $clip->id => 2]);

        $this->assertSame([[10, 5], [2, 2]], [
            [$this->balance($cable)->on_hand, $this->balance($cable)->reserved],
            [$this->balance($clip)->on_hand, $this->balance($clip)->reserved],
        ]);
        $this->assertSame(
            [$cable->id => 5, $clip->id => 2],
            array_map(intval(...), StockReservation::find()->andWhere(['order_id' => $order->id])->select('quantity')->indexBy('product_id')->column()),
        );
    }

    public function testReleasingGivesTheReservedStockBack(): void
    {
        $cable = $this->product('CB-1');
        $this->setStock($cable, 10, 1);
        $order = $this->order();
        $this->stock()->reserve($order->id, [$cable->id => 5]);

        $this->stock()->release($order->id);

        $this->assertSame([10, 1], [$this->balance($cable)->on_hand, $this->balance($cable)->reserved]);
        $this->assertFalse(StockReservation::find()->exists());
        $this->assertFalse(StockMovement::find()->exists());
    }

    public function testShippingTakesTheReservedUnitsOutThroughTheLedger(): void
    {
        $cable = $this->product('CB-1');
        $this->setStock($cable, 10);
        $order = $this->order();
        $this->stock()->reserve($order->id, [$cable->id => 4]);

        $this->stock()->ship($order->id);

        $this->assertSame([6, 0], [$this->balance($cable)->on_hand, $this->balance($cable)->reserved]);
        $this->assertFalse(StockReservation::find()->exists());
        $movement = StockMovement::find()->one();
        $this->assertNotNull($movement);
        $this->assertSame(['shipment', -4, 'order', $order->id], [$movement->type, $movement->quantity_delta, $movement->reference_type, $movement->reference_id]);
    }

    public function testEveryChangeRunsInsideATransaction(): void
    {
        // A connection with no transaction: the test's own is on Yii::$app->db.
        $stock = new StockService(new Connection());
        $order = $this->order();

        foreach (['reserve' => fn() => $stock->reserve($order->id, []), 'release' => fn() => $stock->release($order->id), 'ship' => fn() => $stock->ship($order->id)] as $method => $call) {
            try {
                $call();
                $this->fail("$method ran outside a transaction.");
            } catch (LogicException $e) {
                $this->assertSame('Lock stock balances inside a transaction.', $e->getMessage(), $method);
            }
        }
    }

    private function stock(): StockServiceInterface
    {
        return Yii::$container->get(StockServiceInterface::class);
    }

    private function order(): Order
    {
        $order = new Order(['customer_id' => $this->customer()->id]);
        $this->assertTrue($order->save(), json_encode($order->errors, JSON_THROW_ON_ERROR));

        return $order;
    }
}
