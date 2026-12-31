<?php

declare(strict_types=1);

namespace tests\Functional;

use app\domain\inventory\models\StockMovement;
use app\domain\orders\models\Order;
use app\domain\users\enums\Role;
use app\domain\workspaces\models\Workspace;
use tests\Support\ApiTestCase;
use tests\Support\CountsQueries;
use tests\Support\DomainFixtures;
use tests\Support\TestResponse;
use Yii;

/**
 * GET /api/v1/dashboard: the workspace's numbers, in a fixed number of queries.
 */
final class DashboardTest extends ApiTestCase
{
    use CountsQueries;
    use DomainFixtures;

    public function testItCountsProductsOrdersAndShowsTheLatestMovements(): void
    {
        $low = $this->product('LOW-1', minStock: 5);
        $this->setStock($low, 6, 2);
        $fine = $this->product('OK-1', minStock: 1);
        $this->setStock($fine, 3);
        // Exactly at its minimum: not low.
        $atMinimum = $this->product('EDGE-1', minStock: 4);
        $this->setStock($atMinimum, 6, 2);
        $deleted = $this->product('OLD-1', minStock: 10);
        $this->assertTrue($deleted->softDelete());
        $customer = $this->customer();
        foreach (['draft', 'draft', 'cancelled'] as $status) {
            $this->assertTrue(new Order(['customer_id' => $customer->id, 'status' => $status, 'cancelled_at' => $status === 'cancelled' ? '2026-12-29 10:00:00+00' : null])->save(false));
        }
        foreach ([3, 1, 2] as $quantity) {
            $this->assertTrue(new StockMovement(['product_id' => $fine->id, 'type' => 'receipt', 'quantity_delta' => $quantity])->save(false));
        }
        $this->signInAs(Role::Clerk);

        $dashboard = $this->get('/api/v1/dashboard')->assertStatus(200)->json();

        $this->assertSame(['total' => 3, 'low_stock' => 1], $dashboard['products']);
        $this->assertSame(['draft' => 2, 'confirmed' => 0, 'shipped' => 0, 'cancelled' => 1], $dashboard['orders']);
        $this->assertSame([2, 1, 3], array_column($dashboard['recent_movements'], 'quantity_delta'));
        $this->assertSame('OK-1', $dashboard['recent_movements'][0]['product']['sku']);
    }

    public function testItCountsOnlyTheWorkspacesOwn(): void
    {
        Yii::$app->workspace->id = $this->guestWorkspace()->id;
        $this->product('HID-1');
        Yii::$app->workspace->id = Workspace::shared()->id;
        $this->signInAs(Role::Clerk);

        $dashboard = $this->get('/api/v1/dashboard')->assertStatus(200)->json();

        $this->assertSame(0, $dashboard['products']['total']);
    }

    public function testItTakesTheSameQueriesWhateverTheData(): void
    {
        $this->signInAs(Role::Clerk);
        $this->get('/api/v1/dashboard')->assertStatus(200);
        $empty = $this->countQueries(fn(): TestResponse => $this->get('/api/v1/dashboard')->assertStatus(200));
        for ($i = 0; $i < 5; ++$i) {
            $product = $this->product("P-$i");
            $this->assertTrue(new StockMovement(['product_id' => $product->id, 'type' => 'receipt', 'quantity_delta' => 1])->save(false));
        }

        $full = $this->countQueries(fn(): TestResponse => $this->get('/api/v1/dashboard')->assertStatus(200));

        // The movements' products and their balances: two more queries, once there are movements.
        $this->assertSame($empty + 2, $full);
    }

    public function testPlainUsersCantSeeIt(): void
    {
        $this->signInAs();

        $this->get('/api/v1/dashboard')->assertStatus(403);
    }
}
