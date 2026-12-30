<?php

declare(strict_types=1);

namespace app\modules\v1\inventory\searches;

use app\core\base\SearchModel;
use app\core\db\ActiveQuery;
use app\domain\inventory\StockMovement;
use app\domain\inventory\StockMovementType;
use Override;

/**
 * The stock ledger: `q` searches the notes, ignoring case; filters `product_id` (one product's
 * history) and `type` (receipt, shipment, adjustment). The products (`?expand=product`), with
 * their stock, are loaded with the page.
 *
 * @extends SearchModel<StockMovement>
 */
final class StockMovementSearch extends SearchModel
{
    public mixed $product_id = null;
    public mixed $type = null;

    public function rules(): array
    {
        return [
            ...parent::rules(),
            [['product_id'], 'integer'],
            [['type'], 'in', 'range' => StockMovementType::values()],
        ];
    }

    #[Override]
    protected function query(): ActiveQuery
    {
        $stockMovementTableName = StockMovement::tableName();
        // A product's fields include its stock.
        $query = StockMovement::find()->with('product.balance');
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere(['ilike', "$stockMovementTableName.note", $this->q]);
        }
        $query->andFilterWhere(["$stockMovementTableName.product_id" => $this->product_id, "$stockMovementTableName.type" => $this->type]);

        return $query;
    }
}
