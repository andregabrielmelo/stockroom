<?php

declare(strict_types=1);

namespace tests\Functional;

use app\core\enums\Role;
use app\core\models\Category;
use app\core\models\Product;
use app\core\models\StockBalance;
use app\core\models\Workspace;
use tests\Support\ApiTestCase;
use tests\Support\CountsQueries;
use tests\Support\DomainFixtures;
use tests\Support\TestResponse;
use Yii;
use yii\db\StaleObjectException;

/**
 * /api/categories and /api/products: managers change the catalog, clerks read it, and each
 * workspace has its own.
 */
final class CatalogTest extends ApiTestCase
{
    use CountsQueries;
    use DomainFixtures;

    public function testClerksReadTheCatalogButCantChangeIt(): void
    {
        $this->product('KB-01', 'Keyboard');
        $this->signInAs(Role::Clerk);

        $this->get('/api/products')->assertStatus(200);
        $this->post('/api/products', ['sku' => 'X', 'name' => 'X', 'category_id' => 1, 'unit_price' => '1'])->assertStatus(403);
        $this->post('/api/categories', ['name' => 'Cables'])->assertStatus(403);
    }

    public function testPlainUsersCantSeeTheCatalog(): void
    {
        $this->signInAs();

        $this->get('/api/products')->assertStatus(403);
        $this->get('/api/categories')->assertStatus(403);
    }

    public function testANewProductStartsWithNoStock(): void
    {
        $this->signInAs(Role::Manager);
        $category = $this->post('/api/categories', ['name' => 'Peripherals'])->assertStatus(201)->json();

        $response = $this->post('/api/products', [
            'sku' => ' kb-01 ',
            'name' => 'Mechanical keyboard',
            'category_id' => $category['id'],
            'unit_price' => 249.9,
            'min_stock' => 5,
        ])->assertStatus(201);

        $response->assertJsonContains([
            'sku' => 'KB-01',
            'unit_price' => '249.90',
            'min_stock' => 5,
            'on_hand' => 0,
            'reserved' => 0,
            'available' => 0,
            'low_stock' => true,
            'deleted_at' => null,
            'version' => 0,
        ]);
        $this->assertTrue(StockBalance::find()->andWhere(['product_id' => $response->json()['id']])->exists());
    }

    public function testPricesAreExactWithTwoDecimalPlaces(): void
    {
        $this->signInAs(Role::Manager);
        $category = $this->category('Cables');

        foreach (['0', '7', '12.5', '0012.05', '9999999999.99'] as $price) {
            $this->post('/api/products', ['sku' => "P-$price", 'name' => 'Cable', 'category_id' => $category->id, 'unit_price' => $price])
                ->assertStatus(201);
        }
        $prices = Product::find()->select('unit_price')->orderBy('id')->column();
        $this->assertSame(['0.00', '7.00', '12.50', '12.05', '9999999999.99'], $prices);

        foreach (['-1', '1.999', 'abc', '12345678901', ''] as $price) {
            $response = $this->post('/api/products', ['sku' => 'BAD', 'name' => 'Cable', 'category_id' => $category->id, 'unit_price' => $price]);
            $response->assertStatus(422);
            $this->assertArrayHasKey('unit_price', $response->json()['errors'], "price $price");
        }
    }

    public function testASkuIsUniqueInItsWorkspaceOnly(): void
    {
        $this->signInAs(Role::Manager);
        $this->product('KB-01', 'Keyboard');
        $category = $this->category('Other');

        $response = $this->post('/api/products', ['sku' => 'kb-01', 'name' => 'Another', 'category_id' => $category->id, 'unit_price' => '1']);
        $response->assertStatus(422);
        $this->assertArrayHasKey('sku', $response->json()['errors']);

        // A guest's workspace has its own catalog.
        $guest = $this->guestWorkspace();
        Yii::$app->workspace->id = $guest->id;
        $guestCategory = $this->category('Peripherals');
        $guestProduct = $this->product('KB-01', 'Guest keyboard', $guestCategory);
        $this->assertSame($guest->id, $guestProduct->workspace_id);
    }

    public function testAnotherWorkspacesProductsAreInvisible(): void
    {
        $guest = $this->guestWorkspace();
        Yii::$app->workspace->id = $guest->id;
        $hidden = $this->product('HID-1', 'Hidden');
        Yii::$app->workspace->id = Workspace::shared()->id;
        $this->product('VIS-1', 'Visible');

        $this->signInAs(Role::Manager);
        $skus = array_column($this->get('/api/products')->assertStatus(200)->json()['items'], 'sku');

        $this->assertSame(['VIS-1'], $skus);
        $this->get("/api/products/$hidden->id")->assertStatus(404);
        $this->patch("/api/products/$hidden->id", ['name' => 'Mine now', 'version' => 0])->assertStatus(404);
    }

    public function testAProductCantGoIntoADeletedCategory(): void
    {
        $this->signInAs(Role::Manager);
        $product = $this->product('KB-01', 'Keyboard');
        $deleted = $this->category('Old stuff', deleted: true);

        $response = $this->patch("/api/products/$product->id", ['category_id' => $deleted->id, 'version' => 0]);
        $response->assertStatus(422);
        $this->assertSame(['Choose a category that exists and isn\'t deleted.'], $response->json()['errors']['category_id']);
        $response = $this->post('/api/products', ['sku' => 'KB-02', 'name' => 'New', 'category_id' => $deleted->id, 'unit_price' => '1']);
        $this->assertArrayHasKey('category_id', $response->assertStatus(422)->json()['errors']);

        // Deleting its own category later doesn't stop the product being edited.
        $this->delete("/api/categories/$product->category_id")->assertStatus(204);
        $this->patch("/api/products/$product->id", ['name' => 'Old keyboard', 'version' => 0])->assertStatus(200);
    }

    public function testProductsAreSoftDeletedAndRestored(): void
    {
        $this->signInAs(Role::Manager);
        $product = $this->product('KB-01', 'Keyboard');
        $this->product('MS-01', 'Mouse');
        $skus = fn(array $filter = []): array => array_column($this->get('/api/products', $filter)->assertStatus(200)->json()['items'], 'sku');

        $this->delete("/api/products/$product->id")->assertStatus(204);

        $this->get("/api/products/$product->id")->assertStatus(404);
        $this->patch("/api/products/$product->id", ['name' => 'Gone', 'version' => 1])->assertStatus(404);
        $this->delete("/api/products/$product->id")->assertStatus(404);
        $this->assertSame(['MS-01'], $skus());
        $this->assertSame(['MS-01'], $skus(['deleted' => 'false']));
        $deleted = $this->get('/api/products', ['deleted' => 'true'])->json()['items'];
        $this->assertSame(['KB-01'], array_column($deleted, 'sku'));
        $this->assertNotNull($deleted[0]['deleted_at']);
        // The row stays, with its stock balance, for the movements and orders that point at it.
        $this->assertTrue(StockBalance::find()->andWhere(['product_id' => $product->id])->exists());

        $this->post("/api/products/$product->id/restore")
            ->assertStatus(200)
            ->assertJsonContains(['sku' => 'KB-01', 'deleted_at' => null, 'version' => 2]);
        $this->post("/api/products/$product->id/restore")->assertStatus(404);
        $this->assertSame(['KB-01', 'MS-01'], $skus());
        $this->assertSame([], $skus(['deleted' => 'true']));
    }

    public function testADeletedProductKeepsItsSku(): void
    {
        $this->signInAs(Role::Manager);
        $product = $this->product('KB-01', 'Keyboard');
        $this->delete("/api/products/$product->id")->assertStatus(204);

        $response = $this->post('/api/products', ['sku' => 'KB-01', 'name' => 'Another', 'category_id' => $product->category_id, 'unit_price' => '1']);

        $this->assertArrayHasKey('sku', $response->assertStatus(422)->json()['errors']);
    }

    public function testClerksCantDeleteOrRestore(): void
    {
        $product = $this->product('KB-01', 'Keyboard');
        $category = $this->category('Old stuff', deleted: true);
        $this->signInAs(Role::Clerk);

        $this->delete("/api/products/$product->id")->assertStatus(403);
        $this->post("/api/categories/$category->id/restore")->assertStatus(403);
        // Reading the deleted ones is reading.
        $this->assertSame(['Old stuff'], array_column($this->get('/api/categories', ['deleted' => 'true'])->assertStatus(200)->json()['items'], 'name'));
    }

    public function testCategoriesAreSoftDeletedAndRestored(): void
    {
        $this->signInAs(Role::Manager);
        $category = $this->category('Cables');
        $names = fn(array $filter = []): array => array_column($this->get('/api/categories', $filter)->assertStatus(200)->json()['items'], 'name');

        $this->delete("/api/categories/$category->id")->assertStatus(204);
        $this->assertSame([], $names());
        $this->assertSame(['Cables'], $names(['deleted' => 'true']));
        $this->get('/api/categories', ['deleted' => 'maybe'])->assertStatus(422);

        $this->post("/api/categories/$category->id/restore")->assertStatus(200)->assertJsonContains(['deleted_at' => null]);
        $this->assertSame(['Cables'], $names());
        $this->post('/api/products', ['sku' => 'CB-01', 'name' => 'Cable', 'category_id' => $category->id, 'unit_price' => '1'])->assertStatus(201);
    }

    public function testAStaleUpdateIsAConflict(): void
    {
        $this->signInAs(Role::Manager);
        $product = $this->product('KB-01', 'Keyboard');
        $this->patch("/api/products/$product->id", ['name' => 'Keyboard 2', 'version' => 0])->assertStatus(200);

        $this->expectException(StaleObjectException::class);
        $this->patch("/api/products/$product->id", ['name' => 'Keyboard 3', 'version' => 0]);
    }

    public function testFiltersByCategoryAndLowStock(): void
    {
        $this->signInAs(Role::Manager);
        $cables = $this->category('Cables');
        $low = $this->product('LOW-1', 'Low', $cables, 10);
        $this->setStock($low, 12, 5);       // 7 available, under 10
        $fine = $this->product('OK-1', 'Fine', $cables, 2);
        $this->setStock($fine, 3, 0);
        $this->product('OTHER-1', 'Elsewhere');

        $skus = fn(array $query): array => array_column($this->get('/api/products', $query)->assertStatus(200)->json()['items'], 'sku');

        $this->assertSame(['LOW-1', 'OK-1'], $skus(['category_id' => $cables->id, 'sort' => 'sku']));
        // OTHER-1 has nothing and needs nothing: 0 available isn't under a minimum of 0.
        $this->assertSame(['LOW-1'], $skus(['low_stock' => 'true']));
        $this->assertSame(['OK-1', 'OTHER-1'], $skus(['low_stock' => 'false', 'sort' => 'sku']));
        $this->get('/api/products', ['low_stock' => 'maybe'])->assertStatus(422);

        $item = $this->get("/api/products/$low->id", ['expand' => 'category'])->json();
        $this->assertSame(['on_hand' => 12, 'reserved' => 5, 'available' => 7, 'low_stock' => true, 'name' => 'Cables'], [
            'on_hand' => $item['on_hand'], 'reserved' => $item['reserved'], 'available' => $item['available'],
            'low_stock' => $item['low_stock'], 'name' => $item['category']['name'],
        ]);
    }

    public function testTheListCostsTheSameQueriesForAnyNumberOfProducts(): void
    {
        $this->signInAs(Role::Manager);
        $category = $this->category('Bulk');
        $this->product('A-1', 'A', $category);
        // The first request also loads the user's role assignments, which later ones reuse.
        $this->get('/api/products')->assertStatus(200);
        $few = $this->countQueries(fn(): TestResponse => $this->get('/api/products', ['expand' => 'category'])->assertStatus(200));

        for ($i = 2; $i <= 12; ++$i) {
            $this->product("A-$i", "A $i", $category);
        }
        $many = $this->countQueries(fn(): TestResponse => $this->get('/api/products', ['expand' => 'category'])->assertStatus(200));

        $this->assertSame($few, $many);
    }
}
