<?php

declare(strict_types=1);

namespace app\modules\v1\inventory\searches;

use app\core\exceptions\ValidationException;
use app\core\rest\SearchModelInterface;
use app\domain\inventory\StockMovement;
use app\domain\inventory\StockMovementType;
use Override;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * The stock ledger: `q` searches the notes, ignoring case; filters `product_id` (one product's
 * history) and `type` (receipt, shipment, adjustment). The products (`?expand=product`), with
 * their stock, are loaded with the page.
 */
final class StockMovementSearch extends Model implements SearchModelInterface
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

    #[Override]
    public function search(array $queryParameters): ActiveDataProvider
    {
        $this->load($queryParameters, '');
        if (!$this->validate()) {
            throw new ValidationException($this->errors);
        }

        $stockMovementTableName = StockMovement::tableName();
        // A product's fields include its stock.
        $query = StockMovement::find()->with('product.balance');
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere(['ilike', "$stockMovementTableName.note", $this->q]);
        }
        $query->andFilterWhere(["$stockMovementTableName.product_id" => $this->product_id, "$stockMovementTableName.type" => $this->type]);

        return new ActiveDataProvider(['query' => $query]);
    }
}
