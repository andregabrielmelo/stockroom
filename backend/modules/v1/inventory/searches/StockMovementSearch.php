<?php

declare(strict_types=1);

namespace app\modules\v1\inventory\searches;

use app\core\exceptions\ValidationException;
use app\domain\inventory\StockMovement;
use app\domain\inventory\StockMovementType;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * The stock ledger: `q` searches the notes, ignoring case; filters `product_id` (one product's
 * history) and `type` (receipt, shipment, adjustment). The products (`?expand=product`), with
 * their stock, are loaded with the page.
 */
final class StockMovementSearch extends Model
{
    public mixed $q = null;
    public mixed $product_id = null;
    public mixed $type = null;

    public function rules(): array
    {
        return [
            [['q'], 'trim'],
            [['q'], 'string', 'max' => 200],
            [['product_id'], 'integer'],
            [['type'], 'in', 'range' => StockMovementType::values()],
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

        $movements = StockMovement::tableName();
        // A product's fields include its stock.
        $query = StockMovement::find()->with('product.balance');
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere(['ilike', "$movements.note", $this->q]);
        }
        $query->andFilterWhere(["$movements.product_id" => $this->product_id, "$movements.type" => $this->type]);

        return new ActiveDataProvider(['query' => $query]);
    }
}
