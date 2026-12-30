<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\searches;

use app\core\base\SearchModel;
use app\core\db\ActiveQuery;
use app\domain\catalog\Product;
use app\domain\inventory\StockBalance;
use Override;
use yii\data\ActiveDataProvider;
use yii\db\Expression;

/**
 * The products list: `q` searches the SKU and name; filters `category_id`, `archived` (true or
 * false) and `low_stock` (true: what's available is under the product's minimum). Each product's
 * stock balance is loaded with the page, in one query for all of them.
 *
 * @extends SearchModel<Product>
 */
final class ProductSearch extends SearchModel
{
    public mixed $category_id = null;
    public mixed $archived = null;
    public mixed $low_stock = null;

    public function modelClass(): string
    {
        return Product::class;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            [['category_id'], 'integer'],
            [['archived', 'low_stock'], 'in', 'range' => ['true', 'false', '1', '0']],
        ];
    }

    #[Override]
    public function search(array $params): ActiveDataProvider
    {
        $dataProvider = parent::search($params);
        /** @var ActiveQuery<Product> $query */
        $query = $dataProvider->query;
        $products = Product::tableName();
        $balances = StockBalance::tableName();

        $query->with('balance');
        $query->andFilterWhere(["$products.category_id" => $this->category_id]);
        if (is_string($this->archived) && $this->archived !== '') {
            $query->andWhere(["$products.archived" => filter_var($this->archived, FILTER_VALIDATE_BOOL)]);
        }
        if (is_string($this->low_stock) && $this->low_stock !== '') {
            $low = new Expression("$balances.on_hand - $balances.reserved < $products.min_stock");
            $query->innerJoinWith('balance', false)
                ->andWhere(filter_var($this->low_stock, FILTER_VALIDATE_BOOL) ? $low : ['not', $low]);
        }

        return $dataProvider;
    }

    protected function searchColumns(): array
    {
        return ['sku', 'name'];
    }
}
