<?php

declare(strict_types=1);

namespace tests\Functional;

use app\core\enums\Role;
use app\core\models\Order;
use app\core\models\Product;
use app\core\models\StockMovement;
use app\core\models\StockReservation;
use app\core\models\Workspace;
use tests\Support\ApiTestCase;
use tests\Support\CountsQueries;
use tests\Support\DomainFixtures;
use tests\Support\TestResponse;
use Yii;

/**
 * /api/orders: drafts, and confirm (reserve), ship (stock leaves) and cancel (release), each
 * all-or-nothing and safe to repeat.
 */
final class OrdersTest extends ApiTestCase
{
    use CountsQueries;
    use DomainFixtures;

    public function testADraftCopiesThePricesAndSumsTheTotalExactly(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1', price: '19.90');
        $clip = $this->product('CL-1', price: '0.05');
        $this->signInAs(Role::Clerk);

        $order = $this->post('/api/orders?expand=customer,lines.product', [
            'customer_id' => $customer->id,
            'lines' => [['product_id' => $cable->id, 'quantity' => 3], ['product_id' => $clip->id, 'quantity' => 1]],
        ])->assertStatus(201)->json();

        $this->assertSame(['status' => 'draft', 'total' => '59.75', 'version' => 0], array_intersect_key($order, ['status' => 1, 'total' => 1, 'version' => 1]));
        $this->assertSame('Acme Ltd.', $order['customer']['name']);
        $this->assertSame([['CB-1', 3, '19.90'], ['CL-1', 1, '0.05']], array_map(
            static fn(array $line): array => [$line['product']['sku'], $line['quantity'], $line['unit_price']],
            $order['lines'],
        ));
    }

    public function testADraftIsEditedWithTheVersionItWasReadAt(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1', price: '19.90');
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, [$cable->id => 1]);
        $this->setPrice($cable, '21.00');

        $this->patch("/api/orders/{$order['id']}?expand=lines", ['lines' => [['product_id' => $cable->id, 'quantity' => 2]], 'version' => 0])
            ->assertStatus(200)
            ->assertJsonContains(['total' => '42.00', 'version' => 1, 'lines' => [['quantity' => 2, 'unit_price' => '21.00']]]);
        $this->patch("/api/orders/{$order['id']}", ['lines' => [], 'version' => 0])->assertStatus(409);
        $this->assertSame('42.00', $this->order($order['id'])->total);
    }

    public function testConfirmingReservesTheStockAndFreezesThePrices(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1', price: '19.90');
        $this->setStock($cable, 20);
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, [$cable->id => 5]);
        $this->setPrice($cable, '25.00');

        $this->confirm($order['id'], 0)
            ->assertStatus(200)
            ->assertJsonContains(['status' => 'confirmed', 'total' => '125.00', 'version' => 1]);

        $this->assertSame([20, 5], [$this->balance($cable)->on_hand, $this->balance($cable)->reserved]);
        $this->get("/api/products/$cable->id")->assertJsonContains(['available' => 15]);
        $this->setPrice($cable, '30.00');
        $this->assertSame('125.00', $this->order($order['id'])->total);
        $this->assertNotNull($this->order($order['id'])->confirmed_at);
    }

    public function testConfirmingWithoutEnoughStockReservesNothing(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1');
        $clip = $this->product('CL-1');
        $this->setStock($cable, 10, 8);
        $this->setStock($clip, 50);
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, [$clip->id => 5, $cable->id => 3]);

        $errors = $this->confirm($order['id'], 0)->assertStatus(422)->json()['errors']['lines'];

        $this->assertSame(['Not enough stock to confirm this order.', 'CB-1: 2 available, 3 ordered.'], $errors);
        $this->assertSame(0, $this->balance($clip)->reserved);
        $this->assertSame(['draft', 0], [$this->order($order['id'])->status, $this->order($order['id'])->version]);
        $this->assertFalse(StockReservation::find()->exists());
    }

    public function testAnEmptyOrderOrOneWithADeletedProductCantBeConfirmed(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1');
        $this->setStock($cable, 10);
        $this->signInAs(Role::Clerk);
        $empty = $this->draft($customer->id, []);
        $order = $this->draft($customer->id, [$cable->id => 1]);
        $this->assertSame(1, $cable->delete());

        $this->assertArrayHasKey('lines', $this->confirm($empty['id'], 0)->assertStatus(422)->json()['errors']);
        $this->assertArrayHasKey('lines', $this->confirm($order['id'], 0)->assertStatus(422)->json()['errors']);
    }

    public function testAConfirmedOrderKeepsItsDeletedProductsAndCustomer(): void
    {
        $customer = $this->customer('Gone Ltd.');
        $cable = $this->product('CB-1', 'Cable');
        $this->setStock($cable, 10);
        $this->signInAs(Role::Manager);
        $order = $this->draft($customer->id, [$cable->id => 2]);
        $this->confirm($order['id'], 0)->assertStatus(200);

        $this->delete("/api/products/$cable->id")->assertStatus(204);
        $this->delete("/api/customers/$customer->id")->assertStatus(204);

        $shown = $this->get("/api/orders/{$order['id']}", ['expand' => 'customer,lines.product'])->assertStatus(200)->json();
        $this->assertSame('Gone Ltd.', $shown['customer']['name']);
        $this->assertNotNull($shown['customer']['deleted_at']);
        $this->assertSame([['CB-1', 'Cable']], array_map(static fn(array $line): array => [$line['product']['sku'], $line['product']['name']], $shown['lines']));
        $this->post("/api/orders/{$order['id']}/ship", ['version' => 1])->assertStatus(200);
        $this->assertSame(8, $this->balance($cable)->on_hand);
    }

    public function testConfirmingTwiceConfirmsOnce(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1');
        $this->setStock($cable, 10);
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, [$cable->id => 4]);

        $this->confirm($order['id'], 0)->assertStatus(200);
        // A double click: the same version again.
        $this->confirm($order['id'], 0)->assertStatus(409);
        // A client that reloaded: the order is no longer a draft.
        $message = $this->confirm($order['id'], 1)->assertStatus(409)->json()['message'];

        $this->assertSame('Only draft orders can be confirmed; this one is confirmed.', $message);
        $this->assertSame(4, $this->balance($cable)->reserved);
        $this->assertSame(1, (int) StockReservation::find()->count());
    }

    public function testCancellingAConfirmedOrderReleasesItsReservation(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1');
        $this->setStock($cable, 20);
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, [$cable->id => 5]);
        $this->confirm($order['id'], 0)->assertStatus(200);

        $this->post("/api/orders/{$order['id']}/cancel", ['version' => 1])
            ->assertStatus(200)
            ->assertJsonContains(['status' => 'cancelled', 'version' => 2]);

        $this->assertSame([20, 0], [$this->balance($cable)->on_hand, $this->balance($cable)->reserved]);
        $this->assertFalse(StockReservation::find()->exists());
        $this->assertFalse(StockMovement::find()->exists());
    }

    public function testCancellingADraftTouchesNoStock(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1');
        $this->setStock($cable, 20);
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, [$cable->id => 5]);

        $this->post("/api/orders/{$order['id']}/cancel", ['version' => 0])->assertStatus(200);

        $this->assertSame([20, 0], [$this->balance($cable)->on_hand, $this->balance($cable)->reserved]);
        $this->patch("/api/orders/{$order['id']}", ['lines' => [], 'version' => 1])->assertStatus(409);
    }

    public function testShippingTakesTheReservedStockOutThroughTheLedger(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1');
        $clip = $this->product('CL-1');
        $this->setStock($cable, 20, 2);
        $this->setStock($clip, 7);
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, [$cable->id => 5, $clip->id => 7]);
        $this->confirm($order['id'], 0)->assertStatus(200);

        $this->post("/api/orders/{$order['id']}/ship", ['version' => 1])
            ->assertStatus(200)
            ->assertJsonContains(['status' => 'shipped', 'version' => 2]);

        $this->assertSame([15, 2], [$this->balance($cable)->on_hand, $this->balance($cable)->reserved]);
        $this->assertSame([0, 0], [$this->balance($clip)->on_hand, $this->balance($clip)->reserved]);
        $movements = StockMovement::find()->orderBy('product_id')->all();
        $this->assertSame([['shipment', -5, 'order', $order['id']], ['shipment', -7, 'order', $order['id']]], array_map(
            static fn(StockMovement $movement): array => [$movement->type, $movement->quantity_delta, $movement->reference_type, $movement->reference_id],
            $movements,
        ));
        $this->assertFalse(StockReservation::find()->exists());
        $this->post("/api/orders/{$order['id']}/cancel", ['version' => 2])->assertStatus(409);
        $this->post("/api/orders/{$order['id']}/ship", ['version' => 2])->assertStatus(409);
    }

    public function testADraftCantBeShipped(): void
    {
        $customer = $this->customer();
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, []);

        $this->post("/api/orders/{$order['id']}/ship", ['version' => 0])->assertStatus(409);
        $this->post("/api/orders/{$order['id']}/ship", [])->assertStatus(422);
    }

    public function testLinesAreChecked(): void
    {
        $customer = $this->customer();
        $deletedCustomer = $this->customer('Gone', deleted: true);
        $cable = $this->product('CB-1');
        $this->signInAs(Role::Clerk);

        foreach ([
            [['product_id' => $cable->id, 'quantity' => 0]],
            [['product_id' => $cable->id, 'quantity' => 1], ['product_id' => $cable->id, 'quantity' => 2]],
            [['product_id' => 999999, 'quantity' => 1]],
            'not a list',
        ] as $lines) {
            $response = $this->post('/api/orders', ['customer_id' => $customer->id, 'lines' => $lines])->assertStatus(422);
            $this->assertArrayHasKey('lines', $response->json()['errors'], json_encode($lines, JSON_THROW_ON_ERROR));
        }
        $response = $this->post('/api/orders', ['customer_id' => $deletedCustomer->id, 'lines' => []])->assertStatus(422);
        $this->assertSame(['Choose a customer that exists and isn\'t deleted.'], $response->json()['errors']['customer_id']);
        $this->assertFalse(Order::find()->exists());
    }

    public function testAnotherWorkspacesOrdersAndCustomersAreOutOfReach(): void
    {
        Yii::$app->workspace->id = $this->guestWorkspace()->id;
        $hiddenCustomer = $this->customer('Hidden');
        $hiddenOrder = new Order(['customer_id' => $hiddenCustomer->id, 'status' => 'draft']);
        $this->assertTrue($hiddenOrder->save(false));
        Yii::$app->workspace->id = Workspace::shared()->id;
        $this->signInAs(Role::Manager);

        $this->get("/api/orders/$hiddenOrder->id")->assertStatus(404);
        $this->post("/api/orders/$hiddenOrder->id/cancel", ['version' => 0])->assertStatus(404);
        $this->post('/api/orders', ['customer_id' => $hiddenCustomer->id])->assertStatus(422);
        $this->assertSame([], $this->get('/api/orders')->json()['items']);
    }

    public function testOrdersAreFoundByNumberCustomerAndStatus(): void
    {
        $acme = $this->customer('Acme Ltd.');
        $globex = $this->customer('Globex');
        $this->signInAs(Role::Clerk);
        $first = $this->draft($acme->id, []);
        $second = $this->draft($globex->id, []);
        $this->post("/api/orders/{$second['id']}/cancel", ['version' => 0])->assertStatus(200);

        $ids = static fn(TestResponse $response): array => array_column($response->assertStatus(200)->json()['items'], 'id');

        $this->assertSame([$first['id']], $ids($this->get('/api/orders', ['q' => 'acme'])));
        $this->assertSame([$second['id']], $ids($this->get('/api/orders', ['q' => "#{$second['id']}"])));
        $this->assertSame([$second['id']], $ids($this->get('/api/orders', ['status' => 'cancelled'])));
        $this->assertSame([$second['id'], $first['id']], $ids($this->get('/api/orders')));
    }

    public function testAnOrdersPageTakesTheSameQueriesWhateverItsLines(): void
    {
        $customer = $this->customer();
        $one = [$this->product('P-0')->id => 1];
        $many = $one;
        for ($i = 1; $i < 6; ++$i) {
            $many[$this->product("P-$i")->id] = 1;
        }
        $this->signInAs(Role::Clerk);
        $small = $this->draft($customer->id, $one)['id'];
        $large = $this->draft($customer->id, $many)['id'];
        $expand = ['expand' => 'customer,lines.product'];
        $this->get("/api/orders/$small", $expand)->assertStatus(200);

        $this->assertSame(
            $this->countQueries(fn(): TestResponse => $this->get("/api/orders/$small", $expand)->assertStatus(200)),
            $this->countQueries(fn(): TestResponse => $this->get("/api/orders/$large", $expand)->assertStatus(200)),
        );
    }

    public function testOnlyOrderHoldersSeeOrChangeThem(): void
    {
        $customer = $this->customer();
        $this->signInAs();

        $this->get('/api/orders')->assertStatus(403);
        $this->post('/api/orders', ['customer_id' => $customer->id])->assertStatus(403);
    }

    /**
     * @param array<int, int> $quantities by product id
     *
     * @return array<string, mixed>
     */
    private function draft(int $customerId, array $quantities): array
    {
        $lines = [];
        foreach ($quantities as $productId => $quantity) {
            $lines[] = ['product_id' => $productId, 'quantity' => $quantity];
        }

        return $this->post('/api/orders', ['customer_id' => $customerId, 'lines' => $lines])->assertStatus(201)->json();
    }

    private function confirm(int $id, int $version): TestResponse
    {
        return $this->post("/api/orders/$id/confirm", ['version' => $version]);
    }

    private function order(int $id): Order
    {
        $order = Order::findOne($id);
        $this->assertNotNull($order);

        return $order;
    }

    private function setPrice(Product $product, string $price): void
    {
        Product::updateAll(['unit_price' => $price], ['id' => $product->id]);
    }
}
