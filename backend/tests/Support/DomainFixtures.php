<?php

declare(strict_types=1);

namespace tests\Support;

use app\domain\catalog\models\Category;
use app\domain\catalog\models\Product;
use app\domain\inventory\models\StockBalance;
use app\domain\orders\models\Customer;
use app\domain\workspaces\models\Workspace;

/**
 * Catalog rows and workspaces for the domain tests, saved in the current workspace.
 *
 * @phpstan-require-extends TestCase
 */
trait DomainFixtures
{
    private function category(string $name, bool $deleted = false): Category
    {
        $category = new Category(['name' => $name]);
        $this->assertTrue($category->save(), json_encode($category->errors, JSON_THROW_ON_ERROR));
        $this->assertTrue(!$deleted || $category->softDelete());

        return $category;
    }

    private function product(string $sku, string $name = 'Product', ?Category $category = null, int $minStock = 0, string $price = '10'): Product
    {
        $category ??= $this->category("Category for $sku");
        $product = new Product(['sku' => $sku, 'name' => $name, 'category_id' => $category->id, 'unit_price' => $price, 'min_stock' => $minStock]);
        $this->assertTrue($product->save(), json_encode($product->errors, JSON_THROW_ON_ERROR));

        return $product;
    }

    /**
     * Sets a balance directly, without a movement: only for setting up a test.
     */
    private function setStock(Product $product, int $onHand, int $reserved = 0): void
    {
        StockBalance::updateAll(['on_hand' => $onHand, 'reserved' => $reserved], ['product_id' => $product->id]);
    }

    private function balance(Product $product): StockBalance
    {
        $balance = StockBalance::findOne(['product_id' => $product->id]);
        $this->assertNotNull($balance);

        return $balance;
    }

    private function customer(string $name = 'Acme Ltd.', bool $deleted = false): Customer
    {
        $customer = new Customer(['name' => $name]);
        $this->assertTrue($customer->save(), json_encode($customer->errors, JSON_THROW_ON_ERROR));
        $this->assertTrue(!$deleted || $customer->softDelete());

        return $customer;
    }

    private function guestWorkspace(): Workspace
    {
        $workspace = new Workspace(['name' => 'Guest', 'is_guest' => true, 'expires_at' => '2099-01-01T00:00:00Z']);
        $this->assertTrue($workspace->save());

        return $workspace;
    }
}
