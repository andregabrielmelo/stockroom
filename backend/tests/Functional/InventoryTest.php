<?php

declare(strict_types=1);

namespace tests\Functional;

use app\core\enums\Role;
use app\core\models\StockBalance;
use app\core\models\StockMovement;
use app\core\models\Workspace;
use LogicException;
use tests\Support\ApiTestCase;
use tests\Support\CountsQueries;
use tests\Support\DomainFixtures;
use tests\Support\TestResponse;
use Yii;
use yii\db\IntegrityException;

/**
 * /api/stock-movements: receipts and adjustments change a product's on-hand stock through the
 * ledger, never under what's reserved, and a retried request changes it once.
 */
final class InventoryTest extends ApiTestCase
{
    use CountsQueries;
    use DomainFixtures;

    public function testAReceiptAddsToTheStockAndIsRecorded(): void
    {
        $product = $this->product('KB-01');
        $user = $this->signInAs(Role::Clerk);

        $this->post('/api/stock-movements/receipts', ['product_id' => $product->id, 'quantity' => 20, 'note' => ' PO 42 '])
            ->assertStatus(201)
            ->assertJsonContains(['product_id' => $product->id, 'type' => 'receipt', 'quantity_delta' => 20, 'note' => 'PO 42', 'created_by' => $user->id]);

        $this->assertSame([20, 0], [$this->balance($product)->on_hand, $this->balance($product)->reserved]);
        $this->get("/api/products/$product->id")->assertJsonContains(['on_hand' => 20, 'available' => 20]);
    }

    public function testARetriedRequestWithTheSameKeyChangesTheStockOnce(): void
    {
        $product = $this->product('KB-01');
        $this->signInAs(Role::Clerk);
        $this->withHeader('Idempotency-Key', 'c3f1a0e2-receipt');

        $first = $this->post('/api/stock-movements/receipts', ['product_id' => $product->id, 'quantity' => 5])->assertStatus(201)->json();
        $retry = $this->post('/api/stock-movements/receipts', ['product_id' => $product->id, 'quantity' => 5])->assertStatus(200)->json();

        $this->assertSame($first['id'], $retry['id']);
        $this->assertSame(1, (int) StockMovement::find()->count());
        $this->assertSame(5, $this->balance($product)->on_hand);
    }

    public function testAKeyCantBeReusedForADifferentRequest(): void
    {
        $product = $this->product('KB-01');
        $this->signInAs(Role::Clerk);
        $this->withHeader('Idempotency-Key', 'reused');
        $this->post('/api/stock-movements/receipts', ['product_id' => $product->id, 'quantity' => 5])->assertStatus(201);

        $response = $this->post('/api/stock-movements/receipts', ['product_id' => $product->id, 'quantity' => 6])->assertStatus(422);

        $this->assertArrayHasKey('idempotency_key', $response->json()['errors']);
        $this->assertSame(5, $this->balance($product)->on_hand);
    }

    public function testAnInvalidKeyIsRejected(): void
    {
        $product = $this->product('KB-01');
        $this->signInAs(Role::Clerk);
        $this->withHeader('Idempotency-Key', str_repeat('k', 65));

        $this->post('/api/stock-movements/receipts', ['product_id' => $product->id, 'quantity' => 5])->assertStatus(422);
        $this->assertSame(0, $this->balance($product)->on_hand);
    }

    public function testAnAdjustmentChangesTheStockEitherWayAndSaysWhy(): void
    {
        $product = $this->product('KB-01');
        $this->setStock($product, 10);
        $this->signInAs(Role::Clerk);

        $this->post('/api/stock-movements/adjustments', ['product_id' => $product->id, 'quantity_delta' => -3, 'note' => 'Damaged in the warehouse'])
            ->assertStatus(201)
            ->assertJsonContains(['type' => 'adjustment', 'quantity_delta' => -3]);
        $this->post('/api/stock-movements/adjustments', ['product_id' => $product->id, 'quantity_delta' => 1, 'note' => 'Found in the count'])
            ->assertStatus(201);

        $this->assertSame(8, $this->balance($product)->on_hand);
    }

    public function testAnAdjustmentNeedsANoteAndAChange(): void
    {
        $product = $this->product('KB-01');
        $this->signInAs(Role::Clerk);

        $errors = $this->post('/api/stock-movements/adjustments', ['product_id' => $product->id, 'quantity_delta' => 0, 'note' => '  '])
            ->assertStatus(422)
            ->json()['errors'];

        $this->assertEqualsCanonicalizing(['quantity_delta', 'note'], array_keys($errors));
    }

    public function testStockCantGoUnderWhatIsReserved(): void
    {
        $product = $this->product('KB-01');
        $this->setStock($product, 10, 7);
        $this->signInAs(Role::Manager);

        $response = $this->post('/api/stock-movements/adjustments', ['product_id' => $product->id, 'quantity_delta' => -4, 'note' => 'Lost'])
            ->assertStatus(422);

        $this->assertStringContainsString('Only 3 can be removed', $response->json()['errors']['quantity_delta'][0]);
        $this->assertSame(10, $this->balance($product)->on_hand);
        $this->assertFalse(StockMovement::find()->exists());
        $this->post('/api/stock-movements/adjustments', ['product_id' => $product->id, 'quantity_delta' => -3, 'note' => 'Lost'])->assertStatus(201);
    }

    public function testTheDatabaseRejectsANegativeOrOverReservedBalance(): void
    {
        $product = $this->product('KB-01');

        foreach ([['on_hand' => -1, 'reserved' => 0], ['on_hand' => 2, 'reserved' => 3], ['on_hand' => 2, 'reserved' => -1]] as $values) {
            $this->assertRejectedByTheDatabase(static fn(): int => StockBalance::updateAll($values, ['product_id' => $product->id]));
        }
    }

    public function testTheDatabaseRejectsAMovementOfTheWrongSign(): void
    {
        $product = $this->product('KB-01');

        foreach ([['receipt', -1, null], ['shipment', 1, null], ['adjustment', 0, 'x'], ['adjustment', 1, null]] as [$type, $delta, $note]) {
            $this->assertRejectedByTheDatabase(static fn(): bool => new StockMovement(['product_id' => $product->id, 'type' => $type, 'quantity_delta' => $delta, 'note' => $note])->save(false));
        }
    }

    public function testMovementsAreNeverChanged(): void
    {
        $product = $this->product('KB-01');
        $movement = new StockMovement(['product_id' => $product->id, 'type' => 'receipt', 'quantity_delta' => 1]);
        $this->assertTrue($movement->save(false));

        $movement->quantity_delta = 2;
        $this->expectException(LogicException::class);
        $movement->save(false);
    }

    public function testDeletedProductsTakeNoStockButKeepTheirMovements(): void
    {
        $product = $this->product('KB-01', 'Keyboard');
        $this->signInAs(Role::Manager);
        $this->post('/api/stock-movements/receipts', ['product_id' => $product->id, 'quantity' => 3])->assertStatus(201);
        $this->delete("/api/products/$product->id")->assertStatus(204);

        foreach (['receipts' => ['quantity' => 1], 'adjustments' => ['quantity_delta' => -1, 'note' => 'Lost']] as $kind => $data) {
            $response = $this->post("/api/stock-movements/$kind", ['product_id' => $product->id, ...$data])->assertStatus(422);
            $this->assertSame(['Choose a product that exists and isn\'t deleted.'], $response->json()['errors']['product_id'], $kind);
        }
        $items = $this->get('/api/stock-movements', ['product_id' => $product->id, 'expand' => 'product'])->assertStatus(200)->json()['items'];
        $this->assertSame([['KB-01', 'Keyboard']], array_map(static fn(array $item): array => [$item['product']['sku'], $item['product']['name']], $items));
    }

    public function testAnotherWorkspacesStockIsOutOfReach(): void
    {
        Yii::$app->workspace->id = $this->guestWorkspace()->id;
        $hidden = $this->product('HID-1');
        $this->setStock($hidden, 5);
        $hiddenMovement = new StockMovement(['product_id' => $hidden->id, 'type' => 'receipt', 'quantity_delta' => 5]);
        $this->assertTrue($hiddenMovement->save(false));
        Yii::$app->workspace->id = Workspace::shared()->id;
        $this->signInAs(Role::Manager);

        $this->post('/api/stock-movements/receipts', ['product_id' => $hidden->id, 'quantity' => 1])->assertStatus(422);
        $this->post('/api/stock-movements/adjustments', ['product_id' => $hidden->id, 'quantity_delta' => -5, 'note' => 'x'])->assertStatus(422);
        $this->assertSame([], $this->get('/api/stock-movements')->assertStatus(200)->json()['items']);
        $this->get("/api/stock-movements/$hiddenMovement->id")->assertStatus(404);
    }

    public function testTheLedgerListsOneProductsHistory(): void
    {
        $keyboard = $this->product('KB-01', 'Keyboard');
        $mouse = $this->product('MS-01', 'Mouse');
        $this->signInAs(Role::Clerk);
        $this->post('/api/stock-movements/receipts', ['product_id' => $keyboard->id, 'quantity' => 3])->assertStatus(201);
        $this->post('/api/stock-movements/receipts', ['product_id' => $mouse->id, 'quantity' => 4])->assertStatus(201);
        $this->post('/api/stock-movements/adjustments', ['product_id' => $keyboard->id, 'quantity_delta' => -1, 'note' => 'Broken'])->assertStatus(201);

        $items = $this->get('/api/stock-movements', ['product_id' => $keyboard->id, 'expand' => 'product'])->assertStatus(200)->json()['items'];

        $this->assertSame([-1, 3], array_column($items, 'quantity_delta'));
        $this->assertSame(['KB-01', 'KB-01'], array_column(array_column($items, 'product'), 'sku'));
        $this->assertSame(['adjustment'], array_column($this->get('/api/stock-movements', ['type' => 'adjustment'])->json()['items'], 'type'));
    }

    public function testTheLedgerTakesTheSameQueriesWhateverItsRows(): void
    {
        $this->signInAs(Role::Clerk);
        $list = fn(): TestResponse => $this->get('/api/stock-movements', ['expand' => 'product'])->assertStatus(200);
        $receive = function (): void {
            $product = $this->product('P-' . StockMovement::find()->count());
            $this->post('/api/stock-movements/receipts', ['product_id' => $product->id, 'quantity' => 1])->assertStatus(201);
        };
        $receive();
        $list();
        $few = $this->countQueries($list);
        for ($i = 0; $i < 5; ++$i) {
            $receive();
        }

        $this->assertSame($few, $this->countQueries($list));
    }

    public function testOnlyStockHoldersSeeOrChangeIt(): void
    {
        $product = $this->product('KB-01');
        $this->signInAs();

        $this->get('/api/stock-movements')->assertStatus(403);
        $this->post('/api/stock-movements/receipts', ['product_id' => $product->id, 'quantity' => 1])->assertStatus(403);
        $this->put('/api/stock-movements/1', [])->assertStatus(405);
    }

    /**
     * Runs $write in a savepoint, which it rolls back, and checks a constraint stopped it.
     */
    private function assertRejectedByTheDatabase(callable $write): void
    {
        $transaction = Yii::$app->db->beginTransaction();

        try {
            $write();
        } catch (IntegrityException) {
            $this->addToAssertionCount(1);

            return;
        } finally {
            $transaction->rollBack();
        }
        $this->fail('The database accepted the write.');
    }
}
