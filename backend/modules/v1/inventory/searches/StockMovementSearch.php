<?php

declare(strict_types=1);

namespace app\modules\v1\inventory\searches;

use app\core\base\SearchModel;
use app\core\db\ActiveQuery;
use app\core\enums\StockMovementType;
use app\core\models\StockMovement;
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
            [['type'], 'in', 'range' => array_column(StockMovementType::cases(), 'value')],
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

        return $dataProvider;
    }

    protected function searchColumns(): array
    {
        return ['note'];
    }
}
