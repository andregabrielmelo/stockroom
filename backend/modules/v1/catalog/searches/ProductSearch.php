<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\searches;

use app\core\exceptions\ValidationException;
use app\domain\catalog\Product;
use app\domain\inventory\StockBalance;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\Expression;

/**
 * The products list: `q` searches the SKU and name, ignoring case; filters `category_id`,
 * `archived` (true or false) and `low_stock` (true: what's available is under the product's
 * minimum). Each product's stock balance (its stock fields) and category (`?expand=category`)
 * are loaded with the page, one query each.
 */
final class ProductSearch extends Model
{
    public mixed $q = null;
    public mixed $category_id = null;
    public mixed $archived = null;
    public mixed $low_stock = null;

    public function rules(): array
    {
        return [
            [['q'], 'trim'],
            [['q'], 'string', 'max' => 200],
            [['category_id'], 'integer'],
            [['archived', 'low_stock'], 'in', 'range' => ['true', 'false', '1', '0']],
        ];
    }

    /**
     * @param array<array-key, mixed> $params the request's query parameters
     *
     * @throws ValidationException
     */
    public function search(array $params): ActiveDataProvider
    {
        $this->load($params, '');
        if (!$this->validate()) {
            throw new ValidationException($this->errors);
        }

        $products = Product::tableName();
        $balances = StockBalance::tableName();
        $query = Product::find()->with('category', 'balance');
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere(['or', ['ilike', "$products.sku", $this->q], ['ilike', "$products.name", $this->q]]);
        }
        $query->andFilterWhere(["$products.category_id" => $this->category_id]);
        if (is_string($this->archived) && $this->archived !== '') {
            $query->andWhere(["$products.archived" => filter_var($this->archived, FILTER_VALIDATE_BOOL)]);
        }
        if (is_string($this->low_stock) && $this->low_stock !== '') {
            $low = new Expression("$balances.on_hand - $balances.reserved < $products.min_stock");
            $query->innerJoinWith('balance', false)
                ->andWhere(filter_var($this->low_stock, FILTER_VALIDATE_BOOL) ? $low : ['not', $low]);
        }

        return new ActiveDataProvider(['query' => $query]);
    }
}
