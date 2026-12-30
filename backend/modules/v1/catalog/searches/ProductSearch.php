<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\searches;

use app\core\base\SearchModel;
use app\core\db\ActiveQuery;
use app\domain\catalog\Product;
use app\domain\inventory\StockBalance;
use Override;
use yii\db\Expression;

/**
 * The products list: `q` searches the SKU and name, ignoring case; filters `category_id`,
 * `archived` (true or false) and `low_stock` (true: what's available is under the product's
 * minimum). Each product's stock balance (its stock fields) and category (`?expand=category`)
 * are loaded with the page, one query each.
 *
 * @extends SearchModel<Product>
 */
final class ProductSearch extends SearchModel
{
    public mixed $category_id = null;
    public mixed $archived = null;
    public mixed $low_stock = null;

    public function rules(): array
    {
        return [
            ...parent::rules(),
            [['category_id'], 'integer'],
            [['archived', 'low_stock'], 'in', 'range' => ['true', 'false', '1', '0']],
        ];
    }

    #[Override]
    protected function query(): ActiveQuery
    {
        $productTableName = Product::tableName();
        $stockBalanceTableName = StockBalance::tableName();
        $query = Product::find()->with('category', 'balance');
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere(['or', ['ilike', "$productTableName.sku", $this->q], ['ilike', "$productTableName.name", $this->q]]);
        }
        $query->andFilterWhere(["$productTableName.category_id" => $this->category_id]);
        if (is_string($this->archived) && $this->archived !== '') {
            $query->andWhere(["$productTableName.archived" => filter_var($this->archived, FILTER_VALIDATE_BOOL)]);
        }
        if (is_string($this->low_stock) && $this->low_stock !== '') {
            $low = new Expression("$stockBalanceTableName.on_hand - $stockBalanceTableName.reserved < $productTableName.min_stock");
            $query->innerJoinWith('balance', false)
                ->andWhere(filter_var($this->low_stock, FILTER_VALIDATE_BOOL) ? $low : ['not', $low]);
        }

        return $query;
    }
}
