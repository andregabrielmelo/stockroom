<?php

declare(strict_types=1);

namespace tests\Functional;

use app\domain\catalog\models\Product;
use app\domain\inventory\models\StockBalance;
use app\domain\users\enums\Role;
use app\domain\workspaces\models\Workspace;
use tests\Support\ApiTestCase;
use tests\Support\CountsQueries;
use tests\Support\DomainFixtures;
use tests\Support\TestResponse;
use Yii;
use yii\db\StaleObjectException;

/**
 * /api/v1/categories and /api/v1/products: managers change the catalog, clerks read it, and each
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

        $this->get('/api/v1/products')->assertStatus(200);
        $this->post('/api/v1/products', ['sku' => 'X', 'name' => 'X', 'category_id' => 1, 'unit_price' => '1'])->assertStatus(403);
        $this->post('/api/v1/categories', ['name' => 'Cables'])->assertStatus(403);
    }

    public function testPlainUsersCantSeeTheCatalog(): void
    {
        $this->signInAs();

        $this->get('/api/v1/products')->assertStatus(403);
        $this->get('/api/v1/categories')->assertStatus(403);
    }

    public function testANewProductStartsWithNoStock(): void
    {
        $this->signInAs(Role::Manager);
        $created = $this->post('/api/v1/categories', ['name' => 'Peripherals'])->assertStatus(201);
        $category = $created->json();
        $created->assertHeader('Location', "http://localhost/api/v1/categories/{$category['id']}");

        $response = $this->post('/api/v1/products', [
            'sku' => ' kb-01 ',
            'name' => 'Mechanical keyboard',
            'category_id' => $category['id'],
            'unit_price' => 249.9,
            'min_stock' => 5,
        ])->assertStatus(201);

        $response->assertHeader('Location', 'http://localhost/api/v1/products/' . $response->json()['id']);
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
            $this->post('/api/v1/products', ['sku' => "P-$price", 'name' => 'Cable', 'category_id' => $category->id, 'unit_price' => $price])
                ->assertStatus(201);
        }
        $prices = Product::find()->select('unit_price')->orderBy('id')->column();
        $this->assertSame(['0.00', '7.00', '12.50', '12.05', '9999999999.99'], $prices);

        foreach (['-1', '1.999', 'abc', '12345678901', ''] as $price) {
            $response = $this->post('/api/v1/products', ['sku' => 'BAD', 'name' => 'Cable', 'category_id' => $category->id, 'unit_price' => $price]);
            $response->assertStatus(422);
            $this->assertArrayHasKey('unit_price', $response->json()['errors'], "price $price");
        }
    }

    public function testASkuIsUniqueInItsWorkspaceOnly(): void
    {
        $this->signInAs(Role::Manager);
        $this->product('KB-01', 'Keyboard');
        $category = $this->category('Other');

        $response = $this->post('/api/v1/products', ['sku' => 'kb-01', 'name' => 'Another', 'category_id' => $category->id, 'unit_price' => '1']);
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
        $skus = array_column($this->get('/api/v1/products')->assertStatus(200)->json()['items'], 'sku');

        $this->assertSame(['VIS-1'], $skus);
        $this->get("/api/v1/products/$hidden->id")->assertStatus(404);
        $this->patch("/api/v1/products/$hidden->id", ['name' => 'Mine now', 'version' => 0])->assertStatus(404);
    }

    public function testAProductCantMoveIntoADeletedCategory(): void
    {
        $this->signInAs(Role::Manager);
        $product = $this->product('KB-01', 'Keyboard');
        $deleted = $this->category('Old stuff', true);

        $response = $this->patch("/api/v1/products/$product->id", ['category_id' => $deleted->id, 'version' => 0]);
        $response->assertStatus(422);
        $this->assertArrayHasKey('category_id', $response->json()['errors']);

        // Deleting its own category later doesn't stop the product being edited.
        $category = $product->category;
        $this->assertNotNull($category);
        $this->delete("/api/v1/categories/$category->id")->assertStatus(204);
        $this->patch("/api/v1/products/$product->id", ['name' => 'Old keyboard', 'version' => 0])->assertStatus(200);
    }

    public function testProductsAreSoftDeletedAndRestored(): void
    {
        $this->signInAs(Role::Manager);
        $product = $this->product('KB-01', 'Keyboard');
        $skus = fn(array $query): array => array_column($this->get('/api/v1/products', $query)->assertStatus(200)->json()['items'], 'sku');

        $this->delete("/api/v1/products/$product->id")->assertStatus(204);
        $this->assertIsString($this->get("/api/v1/products/$product->id")->assertStatus(200)->json()['deleted_at']);
        $this->assertSame([], $skus([]));
        $this->assertSame([], $skus(['deleted' => 'false']));
        $this->assertSame(['KB-01'], $skus(['deleted' => 'true']));
        $this->get('/api/v1/products', ['deleted' => 'yes'])->assertStatus(422);
        $this->assertTrue(Product::find()->andWhere(['id' => $product->id])->exists());

        $this->post("/api/v1/products/$product->id/restore")
            ->assertStatus(200)
            ->assertJsonContains(['sku' => 'KB-01', 'deleted_at' => null, 'version' => 2]);
        $this->assertSame(['KB-01'], $skus([]));
    }

    public function testCategoriesAreSoftDeletedAndRestoredWithTheirPermissions(): void
    {
        $category = $this->category('Cables');

        $this->signInAs(Role::Clerk);
        $this->delete("/api/v1/categories/$category->id")->assertStatus(403);
        $this->signInWith('categories:read', 'categories:write');
        $this->delete("/api/v1/categories/$category->id")->assertStatus(204);
        $this->post("/api/v1/categories/$category->id/restore")->assertStatus(403);
        $this->assertSame(['Cables'], array_column($this->get('/api/v1/categories', ['deleted' => 'true'])->json()['items'], 'name'));
        $this->signInAs(Role::Manager);
        $this->post("/api/v1/categories/$category->id/restore")->assertStatus(200)->assertJsonContains(['deleted_at' => null]);
        $this->post('/api/v1/categories/999999/restore')->assertStatus(404);
    }

    public function testAStaleUpdateIsAConflict(): void
    {
        $this->signInAs(Role::Manager);
        $product = $this->product('KB-01', 'Keyboard');
        $this->patch("/api/v1/products/$product->id", ['name' => 'Keyboard 2', 'version' => 0])->assertStatus(200);

        $this->expectException(StaleObjectException::class);
        $this->patch("/api/v1/products/$product->id", ['name' => 'Keyboard 3', 'version' => 0]);
    }

    public function testFiltersByCategoryAndLowStock(): void
    {
        $this->signInAs(Role::Manager);
        $cables = $this->category('Cables');
        $low = $this->product('LOW-1', 'Low', $cables, 10);
        $this->setStock($low, 12, 5);       // 7 available, under 10
        $fine = $this->product('OK-1', 'Fine', $cables, 2);
        $this->setStock($fine, 3);
        $this->product('OTHER-1', 'Elsewhere');

        $skus = fn(array $query): array => array_column($this->get('/api/v1/products', $query)->assertStatus(200)->json()['items'], 'sku');

        $this->assertSame(['LOW-1', 'OK-1'], $skus(['category_id' => $cables->id, 'sort' => 'sku']));
        // OTHER-1 has nothing and needs nothing: 0 available isn't under a minimum of 0.
        $this->assertSame(['LOW-1'], $skus(['low_stock' => 'true']));
        $this->assertSame(['OK-1', 'OTHER-1'], $skus(['low_stock' => 'false', 'sort' => 'sku']));
        $this->get('/api/v1/products', ['low_stock' => 'maybe'])->assertStatus(422);

        $item = $this->get("/api/v1/products/$low->id", ['expand' => 'category'])->json();
        $this->assertSame(['on_hand' => 12, 'reserved' => 5, 'available' => 7, 'low_stock' => true, 'name' => 'Cables'], [
            'on_hand' => $item['on_hand'], 'reserved' => $item['reserved'], 'available' => $item['available'],
            'low_stock' => $item['low_stock'], 'name' => $item['category']['name'],
        ]);
    }

    public function testSearchIgnoresCaseAndAccents(): void
    {
        $this->signInAs(Role::Manager);
        $sugar = $this->category('Açúcar');
        $this->product('PQ-1', 'Pão de queijo', $sugar);
        $this->product('KB-1', 'Keyboard');

        $skus = fn(string $q): array => array_column($this->get('/api/v1/products', ['q' => $q])->assertStatus(200)->json()['items'], 'sku');
        $categories = fn(string $q): array => array_column($this->get('/api/v1/categories', ['q' => $q])->assertStatus(200)->json()['items'], 'name');

        $this->assertSame(['PQ-1'], $skus('pao'));
        $this->assertSame(['PQ-1'], $skus('pq-'));
        $this->assertSame(['Açúcar'], $categories('ACUCAR'));
        $this->assertSame([], $skus('%'));
    }

    public function testAListWithFewFieldsStillHasWhatTheyNeed(): void
    {
        $this->signInAs(Role::Manager);
        $cables = $this->category('Cables');
        $low = $this->product('LOW-1', 'Low', $cables, 10);
        $this->setStock($low, 12, 5);

        // The list reads every column: low_stock needs min_stock, the category needs category_id.
        $item = $this->get('/api/v1/products', ['fields' => 'id,low_stock', 'expand' => 'category'])->assertStatus(200)->json()['items'][0];
        $this->assertSame(['id' => $low->id, 'low_stock' => true, 'category' => 'Cables'], [
            'id' => $item['id'], 'low_stock' => $item['low_stock'], 'category' => $item['category']['name'] ?? null,
        ]);
    }

    public function testTheListCostsTheSameQueriesForAnyNumberOfProducts(): void
    {
        $this->signInAs(Role::Manager);
        $category = $this->category('Bulk');
        $this->product('A-1', 'A', $category);
        // The first request also loads the user's role assignments, which later ones reuse.
        $this->get('/api/v1/products')->assertStatus(200);
        $few = $this->countQueries(fn(): TestResponse => $this->get('/api/v1/products', ['expand' => 'category'])->assertStatus(200));

        for ($i = 2; $i <= 12; ++$i) {
            $this->product("A-$i", "A $i", $category);
        }
        $many = $this->countQueries(fn(): TestResponse => $this->get('/api/v1/products', ['expand' => 'category'])->assertStatus(200));

        $this->assertSame($few, $many);
    }
}
