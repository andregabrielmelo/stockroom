<?php

declare(strict_types=1);

namespace tests\Functional;

use app\domain\catalog\models\Product;
use app\domain\inventory\models\StockMovement;
use app\domain\inventory\models\StockReservation;
use app\domain\orders\models\Order;
use app\domain\orders\models\OrderLine;
use app\domain\users\enums\Role;
use app\domain\workspaces\models\Workspace;
use tests\Support\ApiTestCase;
use tests\Support\CountsQueries;
use tests\Support\DomainFixtures;
use tests\Support\TestResponse;
use Yii;
use yii\db\StaleObjectException;

/**
 * /api/v1/orders and /api/v1/orders/{id}/lines: drafts and their lines, and confirm (reserve), ship
 * (stock leaves) and cancel (release), each all-or-nothing and safe to repeat.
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

        $response = $this->post('/api/v1/orders?expand=lines', ['customer_id' => $customer->id])->assertStatus(201);
        $created = $response->json();

        // The new order's own URL, without the request's query string.
        $response->assertHeader('Location', "http://localhost/api/v1/orders/{$created['id']}");
        $this->assertSame(['status' => 'draft', 'total' => '0.00', 'version' => 0, 'lines' => []], array_intersect_key($created, ['status' => 1, 'total' => 1, 'version' => 1, 'lines' => 1]));

        $this->post("/api/v1/orders/{$created['id']}/lines", ['product_id' => $cable->id, 'quantity' => 3])
            ->assertStatus(201)
            ->assertJsonContains(['product_id' => $cable->id, 'quantity' => 3, 'unit_price' => '19.90']);
        $this->post("/api/v1/orders/{$created['id']}/lines", ['product_id' => $clip->id, 'quantity' => 1])->assertStatus(201);
        $order = $this->get("/api/v1/orders/{$created['id']}", ['expand' => 'customer,lines.product'])->json();

        // Each line raised the order's version.
        $this->assertSame(['status' => 'draft', 'total' => '59.75', 'version' => 2], array_intersect_key($order, ['status' => 1, 'total' => 1, 'version' => 1]));
        $this->assertSame('Acme Ltd.', $order['customer']['name']);
        $this->assertSame([['CB-1', 3, '19.90'], ['CL-1', 1, '0.05']], array_map(
            static fn(array $line): array => [$line['product']['sku'], $line['quantity'], $line['unit_price']],
            $order['lines'],
        ));
    }

    public function testADraftsCustomerIsChangedWithTheVersionItWasReadAt(): void
    {
        $acme = $this->customer('Acme Ltd.');
        $globex = $this->customer('Globex');
        $deleted = $this->customer('Gone', deleted: true);
        $this->signInAs(Role::Clerk);
        $order = $this->draft($acme->id, []);

        $this->patch("/api/v1/orders/{$order['id']}", ['customer_id' => $globex->id, 'version' => 0])
            ->assertStatus(200)
            ->assertJsonContains(['customer_id' => $globex->id, 'version' => 1]);
        $this->assertStale(fn(): TestResponse => $this->patch("/api/v1/orders/{$order['id']}", ['customer_id' => $acme->id, 'version' => 0]));
        $this->assertArrayHasKey('version', $this->patch("/api/v1/orders/{$order['id']}", ['customer_id' => $acme->id])->assertStatus(422)->json()['errors']);
        $this->assertArrayHasKey('customer_id', $this->patch("/api/v1/orders/{$order['id']}", ['customer_id' => $deleted->id, 'version' => 1])->assertStatus(422)->json()['errors']);
        // Neither the status nor the total is the client's to set.
        $this->patch("/api/v1/orders/{$order['id']}", ['customer_id' => $acme->id, 'status' => 'shipped', 'total' => '1.00', 'version' => 1])
            ->assertStatus(200)
            ->assertJsonContains(['status' => 'draft', 'total' => '0.00', 'version' => 2]);
    }

    public function testADraftsLinesFollowTheCatalogAndRaiseTheVersion(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1', price: '19.90');
        $clip = $this->product('CL-1', price: '0.05');
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, [$cable->id => 1, $clip->id => 10]);
        [$cableLine, $clipLine] = $order['lines'];
        $this->setPrice($cable, '21.00');

        $this->patch("/api/v1/orders/{$order['id']}/lines/{$cableLine['id']}", ['quantity' => 2, 'product_id' => $clip->id])
            ->assertStatus(200)
            ->assertJsonContains(['product_id' => $cable->id, 'quantity' => 2, 'unit_price' => '21.00']);
        $this->assertSame(['42.50', 3], [$this->order($order['id'])->total, $this->order($order['id'])->version]);

        $this->delete("/api/v1/orders/{$order['id']}/lines/{$clipLine['id']}")->assertStatus(204);
        $this->assertSame(['42.00', 4], [$this->order($order['id'])->total, $this->order($order['id'])->version]);

        // A confirm sent with the version read before the lines changed.
        $this->assertStale(fn(): TestResponse => $this->confirm($order['id'], $order['version']));
    }

    public function testConfirmingReservesTheStockAndFreezesThePrices(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1', price: '19.90');
        $this->setStock($cable, 20);
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, [$cable->id => 5]);
        $this->setPrice($cable, '25.00');

        $this->confirm($order['id'], $order['version'])
            ->assertStatus(200)
            ->assertJsonContains(['status' => 'confirmed', 'total' => '125.00', 'version' => $order['version'] + 1]);
        $this->assertSame(['25.00'], OrderLine::find()->select('unit_price')->column());

        $this->assertSame([20, 5], [$this->balance($cable)->on_hand, $this->balance($cable)->reserved]);
        $this->get("/api/v1/products/$cable->id")->assertJsonContains(['available' => 15]);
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

        $errors = $this->confirm($order['id'], $order['version'])->assertStatus(422)->json()['errors']['lines'];

        $this->assertSame(['Not enough stock to confirm this order.', 'CB-1: 2 available, 3 ordered.'], $errors);
        $this->assertSame(0, $this->balance($clip)->reserved);
        $this->assertSame(['draft', $order['version']], [$this->order($order['id'])->status, $this->order($order['id'])->version]);
        $this->assertFalse(StockReservation::find()->exists());
    }

    public function testAnOrderEmptyOrWithADeletedProductCantBeConfirmed(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1');
        $this->setStock($cable, 10);
        $this->signInAs(Role::Clerk);
        $empty = $this->draft($customer->id, []);
        $order = $this->draft($customer->id, [$cable->id => 1]);
        $this->assertTrue($cable->softDelete());

        $this->assertArrayHasKey('lines', $this->confirm($empty['id'], $empty['version'])->assertStatus(422)->json()['errors']);
        $this->assertArrayHasKey('lines', $this->confirm($order['id'], $order['version'])->assertStatus(422)->json()['errors']);
    }

    public function testConfirmingTwiceConfirmsOnce(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1');
        $this->setStock($cable, 10);
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, [$cable->id => 4]);

        $version = $order['version'];
        $this->confirm($order['id'], $version)->assertStatus(200);
        // A double click (the same version again) or a client that reloaded: the order is no
        // longer a draft.
        foreach ([$version, $version + 1] as $sent) {
            $errors = $this->confirm($order['id'], $sent)->assertStatus(422)->json()['errors'];
            $this->assertSame(['status' => ['Only draft orders can be confirmed; this one is confirmed.']], $errors);
        }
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
        $this->confirm($order['id'], $order['version'])->assertStatus(200);

        $this->post("/api/v1/orders/{$order['id']}/cancel", ['version' => $order['version'] + 1])
            ->assertStatus(200)
            ->assertJsonContains(['status' => 'cancelled', 'version' => $order['version'] + 2]);

        $this->assertSame([20, 0], [$this->balance($cable)->on_hand, $this->balance($cable)->reserved]);
        $this->assertFalse(StockReservation::find()->exists());
        $this->assertFalse(StockMovement::find()->exists());
    }

    public function testReservingAndReleasingStockDatesTheBalance(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1');
        $this->setStock($cable, 20);
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, [$cable->id => 5]);
        $drafted = $this->balance($cable)->updated_at;

        $this->confirm($order['id'], 0)->assertStatus(200);
        $confirmed = $this->balance($cable)->updated_at;
        $this->post("/api/v1/orders/{$order['id']}/cancel", ['version' => 1])->assertStatus(200);

        $this->assertNotSame($drafted, $confirmed);
        $this->assertNotSame($confirmed, $this->balance($cable)->updated_at);
    }

    public function testCancellingADraftTouchesNoStock(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1');
        $this->setStock($cable, 20);
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, [$cable->id => 5]);

        $this->post("/api/v1/orders/{$order['id']}/cancel", ['version' => $order['version']])->assertStatus(200);

        $this->assertSame([20, 0], [$this->balance($cable)->on_hand, $this->balance($cable)->reserved]);
        $version = $order['version'] + 1;
        $this->assertArrayHasKey('status', $this->patch("/api/v1/orders/{$order['id']}", ['customer_id' => $customer->id, 'version' => $version])->assertStatus(422)->json()['errors']);
        $this->assertArrayHasKey('status', $this->post("/api/v1/orders/{$order['id']}/lines", ['product_id' => $this->product('CL-1')->id, 'quantity' => 1])->assertStatus(422)->json()['errors']);
        $this->assertArrayHasKey('status', $this->delete("/api/v1/orders/{$order['id']}/lines/{$order['lines'][0]['id']}")->assertStatus(422)->json()['errors']);
        $this->assertSame($version, $this->order($order['id'])->version);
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
        $this->confirm($order['id'], $order['version'])->assertStatus(200);
        $version = $order['version'] + 1;

        $this->post("/api/v1/orders/{$order['id']}/ship", ['version' => $version])
            ->assertStatus(200)
            ->assertJsonContains(['status' => 'shipped', 'version' => $version + 1]);

        $this->assertSame([15, 2], [$this->balance($cable)->on_hand, $this->balance($cable)->reserved]);
        $this->assertSame([0, 0], [$this->balance($clip)->on_hand, $this->balance($clip)->reserved]);
        $movements = StockMovement::find()->orderBy('product_id')->all();
        $this->assertSame([['shipment', -5, 'order', $order['id']], ['shipment', -7, 'order', $order['id']]], array_map(
            static fn(StockMovement $movement): array => [$movement->type, $movement->quantity_delta, $movement->reference_type, $movement->reference_id],
            $movements,
        ));
        $this->assertFalse(StockReservation::find()->exists());
        $this->post("/api/v1/orders/{$order['id']}/cancel", ['version' => $version + 1])->assertStatus(422);
        $this->post("/api/v1/orders/{$order['id']}/ship", ['version' => $version + 1])->assertStatus(422);
    }

    public function testADraftCantBeShipped(): void
    {
        $customer = $this->customer();
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, []);

        $this->assertArrayHasKey('status', $this->post("/api/v1/orders/{$order['id']}/ship", ['version' => 0])->assertStatus(422)->json()['errors']);
        $this->assertArrayHasKey('version', $this->post("/api/v1/orders/{$order['id']}/ship", [])->assertStatus(422)->json()['errors']);
        // A stale version with a status that allows the move.
        $this->assertStale(fn(): TestResponse => $this->post("/api/v1/orders/{$order['id']}/cancel", ['version' => 7]));
    }

    public function testANewOrderNeedsACustomerThatIsntDeleted(): void
    {
        $deleted = $this->customer('Gone', deleted: true);
        $this->signInAs(Role::Clerk);

        foreach ([[], ['customer_id' => 'x'], ['customer_id' => 999999], ['customer_id' => $deleted->id]] as $body) {
            $response = $this->post('/api/v1/orders', $body)->assertStatus(422);
            $this->assertArrayHasKey('customer_id', $response->json()['errors'], json_encode($body, JSON_THROW_ON_ERROR));
        }
        $this->assertFalse(Order::find()->exists());
    }

    public function testLinesAreChecked(): void
    {
        $customer = $this->customer();
        $cable = $this->product('CB-1');
        $gone = $this->product('GO-1');
        $this->assertTrue($gone->softDelete());
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, [$cable->id => 1]);
        $other = $this->draft($customer->id, []);
        $lines = "/api/v1/orders/{$order['id']}/lines";

        foreach ([
            [['product_id' => $cable->id, 'quantity' => 0], 'quantity'],
            [['product_id' => $cable->id, 'quantity' => StockMovement::MAX_QUANTITY + 1], 'quantity'],
            [['product_id' => $cable->id], 'quantity'],
            [['product_id' => $cable->id, 'quantity' => 2], 'product_id'],
            [['product_id' => $gone->id, 'quantity' => 1], 'product_id'],
            [['product_id' => 999999, 'quantity' => 1], 'product_id'],
            [['quantity' => 1], 'product_id'],
        ] as [$body, $field]) {
            $response = $this->post($lines, $body)->assertStatus(422);
            $this->assertArrayHasKey($field, $response->json()['errors'], json_encode($body, JSON_THROW_ON_ERROR));
        }
        $this->patch("$lines/{$order['lines'][0]['id']}", ['quantity' => 0])->assertStatus(422);
        // A line is reached only through its own order.
        $this->patch("/api/v1/orders/{$other['id']}/lines/{$order['lines'][0]['id']}", ['quantity' => 2])->assertStatus(404);
        $this->delete("/api/v1/orders/{$other['id']}/lines/{$order['lines'][0]['id']}")->assertStatus(404);
        $this->post('/api/v1/orders/999999/lines', ['product_id' => $cable->id, 'quantity' => 1])->assertStatus(404);
        $this->assertSame([$order['version'], '10.00'], [$this->order($order['id'])->version, $this->order($order['id'])->total]);
    }

    public function testAnOrderHasAtMostFiftyLines(): void
    {
        $customer = $this->customer();
        $quantities = [];
        for ($i = 0; $i < Order::MAX_LINES; ++$i) {
            $quantities[$this->product("P-$i")->id] = 1;
        }
        $extra = $this->product('P-X');
        $this->signInAs(Role::Clerk);
        $order = $this->draft($customer->id, $quantities);

        $response = $this->post("/api/v1/orders/{$order['id']}/lines", ['product_id' => $extra->id, 'quantity' => 1])->assertStatus(422);

        $this->assertSame(['product_id' => ['An order has at most 50 lines.']], $response->json()['errors']);
    }

    public function testAnotherWorkspacesOrdersAndCustomersAreOutOfReach(): void
    {
        Yii::$app->workspace->id = $this->guestWorkspace()->id;
        $hiddenCustomer = $this->customer('Hidden');
        $hiddenOrder = new Order(['customer_id' => $hiddenCustomer->id, 'status' => 'draft']);
        $this->assertTrue($hiddenOrder->save(false));
        Yii::$app->workspace->id = Workspace::shared()->id;
        $this->signInAs(Role::Manager);

        $this->get("/api/v1/orders/$hiddenOrder->id")->assertStatus(404);
        $this->post("/api/v1/orders/$hiddenOrder->id/cancel", ['version' => 0])->assertStatus(404);
        $this->post("/api/v1/orders/$hiddenOrder->id/lines", ['product_id' => 1, 'quantity' => 1])->assertStatus(404);
        $this->post('/api/v1/orders', ['customer_id' => $hiddenCustomer->id])->assertStatus(422);
        $this->assertSame([], $this->get('/api/v1/orders')->json()['items']);
    }

    public function testOrdersAreFoundByNumberCustomerAndStatus(): void
    {
        $acme = $this->customer('Acme Ltd.');
        $globex = $this->customer('Globex');
        $this->signInAs(Role::Clerk);
        $first = $this->draft($acme->id, []);
        $second = $this->draft($globex->id, []);
        $this->post("/api/v1/orders/{$second['id']}/cancel", ['version' => 0])->assertStatus(200);

        $ids = static fn(TestResponse $response): array => array_column($response->assertStatus(200)->json()['items'], 'id');

        $this->assertSame([$first['id']], $ids($this->get('/api/v1/orders', ['q' => 'acme'])));
        $this->assertSame([$second['id']], $ids($this->get('/api/v1/orders', ['q' => "#{$second['id']}"])));
        $this->assertSame([$second['id']], $ids($this->get('/api/v1/orders', ['status' => 'cancelled'])));
        $this->assertSame([$second['id'], $first['id']], $ids($this->get('/api/v1/orders')));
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
        $this->get("/api/v1/orders/$small", $expand)->assertStatus(200);

        $this->assertSame(
            $this->countQueries(fn(): TestResponse => $this->get("/api/v1/orders/$small", $expand)->assertStatus(200)),
            $this->countQueries(fn(): TestResponse => $this->get("/api/v1/orders/$large", $expand)->assertStatus(200)),
        );
    }

    public function testOnlyOrderHoldersSeeOrChangeThem(): void
    {
        $customer = $this->customer();
        $this->signInAs();

        $this->get('/api/v1/orders')->assertStatus(403);
        $this->post('/api/v1/orders', ['customer_id' => $customer->id])->assertStatus(403);
        $this->post('/api/v1/orders/1/lines', ['product_id' => 1, 'quantity' => 1])->assertStatus(403);
        $this->signInWith('orders:read');
        $this->delete('/api/v1/orders/1/lines/1')->assertStatus(403);
    }

    /**
     * A draft with a line per product, as its page reads it (its version raised by each line).
     *
     * @param array<int, int> $quantities by product id
     *
     * @return array<string, mixed>
     */
    private function draft(int $customerId, array $quantities): array
    {
        $id = $this->post('/api/v1/orders', ['customer_id' => $customerId])->assertStatus(201)->json()['id'];
        foreach ($quantities as $productId => $quantity) {
            $this->post("/api/v1/orders/$id/lines", ['product_id' => $productId, 'quantity' => $quantity])->assertStatus(201);
        }

        return $this->get("/api/v1/orders/$id", ['expand' => 'lines'])->assertStatus(200)->json();
    }

    /**
     * The test client rethrows Yii's StaleObjectException; ErrorHandlerTest checks it answers a 409.
     *
     * @param callable(): TestResponse $request
     */
    private function assertStale(callable $request): void
    {
        try {
            $request();
            $this->fail('Expected a StaleObjectException.');
        } catch (StaleObjectException) {
        }
    }

    private function confirm(int $id, int $version): TestResponse
    {
        return $this->post("/api/v1/orders/$id/confirm", ['version' => $version]);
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
