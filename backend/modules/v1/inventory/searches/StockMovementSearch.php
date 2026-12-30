<?php

declare(strict_types=1);

namespace app\modules\v1\inventory\searches;

use app\core\base\SearchModel;
use app\core\db\ActiveQuery;
use app\domain\inventory\StockMovement;
use app\domain\inventory\StockMovementType;
use Override;
use yii\data\ActiveDataProvider;

/**
 * The stock ledger: `q` searches the notes; filters `product_id` (one product's history) and
 * `type` (receipt, shipment, adjustment). `?expand=product` loads the products with the page.
 *
 * @extends SearchModel<StockMovement>
 */
final class StockMovementSearch extends SearchModel
{
    public mixed $product_id = null;
    public mixed $type = null;

    public function modelClass(): string
    {
        return StockMovement::class;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            [['product_id'], 'integer'],
            [['type'], 'in', 'range' => StockMovementType::values()],
        ];
    }

    #[Override]
    public function search(array $params): ActiveDataProvider
    {
        $dataProvider = parent::search($params);
        /** @var ActiveQuery<StockMovement> $query */
        $query = $dataProvider->query;
        $movements = StockMovement::tableName();
        $query->andFilterWhere(["$movements.product_id" => $this->product_id, "$movements.type" => $this->type]);
        if (in_array('product', (array) $this->expand, true)) {
            // A product's fields include its stock.
            $query->with('product.balance');
        }

        return $dataProvider;
    }

    protected function searchColumns(): array
    {
        return ['note'];
    }
}
