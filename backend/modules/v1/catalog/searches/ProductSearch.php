<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\searches;

use app\core\base\SearchModel;
use app\domain\catalog\models\Product;
use app\domain\inventory\models\StockBalance;
use Override;
use yii\db\ActiveQuery;
use yii\db\Expression;

/**
 * The products list: `q` searches the SKU and name, ignoring case; filters `category_id` and
 * `low_stock` (true: what's available is under the product's minimum). Deleted products are left
 * out; `deleted=true` lists only them (`true` or `false`, anything else is a 422). Each product's stock balance (its stock fields) and category (`?expand=category`)
 * are loaded with the page, one query each.
 *
 * @extends SearchModel<Product>
 */
final class ProductSearch extends SearchModel
{
    public mixed $category_id = null;
    public mixed $deleted = null;
    public mixed $low_stock = null;

    public function rules(): array
    {
        return [
            ...parent::rules(),
            [['category_id'], 'integer'],
            [['low_stock'], 'in', 'range' => ['true', 'false', '1', '0']],
            [['deleted'], 'boolean', 'trueValue' => 'true', 'falseValue' => 'false', 'strict' => true],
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
        // Deleted rows only when asked for: `deleted=true`.
        if ($this->deleted === 'true') {
            $query->deleted();
        } else {
            $query->notDeleted();
        }
        if (is_string($this->low_stock) && $this->low_stock !== '') {
            $low = new Expression("$stockBalanceTableName.on_hand - $stockBalanceTableName.reserved < $productTableName.min_stock");
            $query->innerJoinWith('balance', false)
                ->andWhere(filter_var($this->low_stock, FILTER_VALIDATE_BOOL) ? $low : ['not', $low]);
        }

        return $query;
    }
}
