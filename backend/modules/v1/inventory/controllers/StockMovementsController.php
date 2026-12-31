<?php

declare(strict_types=1);

namespace app\modules\v1\inventory\controllers;

use app\core\exceptions\ValidationException;
use app\core\rest\ActiveController;
use app\domain\inventory\models\StockMovement;
use app\domain\inventory\services\StockServiceInterface;
use app\domain\users\enums\PermissionResource;
use app\modules\v1\inventory\requests\AdjustmentRequest;
use app\modules\v1\inventory\requests\ReceiptRequest;
use app\modules\v1\inventory\searches\StockMovementSearch;
use BackedEnum;
use Override;
use Yii;
use yii\base\Module;
use yii\helpers\Url;

/**
 * The stock ledger: GET /api/v1/stock-movements (`?product_id=` for one product) and
 * /api/v1/stock-movements/{id} behind stock:read; POST .../receipts and .../adjustments behind
 * stock:write. StockService records the movement and updates the balance in one transaction.
 *
 * @extends ActiveController<StockMovement>
 */
final class StockMovementsController extends ActiveController
{
    #[Override]
    public string $modelClass = StockMovement::class;
    #[Override]
    public ?string $searchModelClass = StockMovementSearch::class;
    #[Override]
    public ?BackedEnum $resource = PermissionResource::Stock;

    public function __construct(
        string $id,
        Module $module,
        private readonly StockServiceInterface $stockService,
        array $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    #[Override]
    public function actions(): array
    {
        $actions = parent::actions();
        unset($actions['create'], $actions['update'], $actions['delete']);

        return $actions;
    }

    /**
     * @throws ValidationException
     */
    public function actionReceive(): StockMovement
    {
        $request = $this->validate(new ReceiptRequest(), Yii::$app->request->bodyParams);

        $movement = $this->stockService->receive(
            (int) $request->product_id,
            (int) $request->quantity,
            is_string($request->note) ? $request->note : null,
        );
        Yii::$app->response->setStatusCode(201);
        Yii::$app->response->getHeaders()->set('Location', Url::toRoute(['view', 'id' => $movement->id], true));

        return $movement;
    }

    /**
     * @throws ValidationException
     */
    public function actionAdjust(): StockMovement
    {
        $request = $this->validate(new AdjustmentRequest(), Yii::$app->request->bodyParams);

        $movement = $this->stockService->adjust(
            (int) $request->product_id,
            (int) $request->quantity_delta,
            (string) $request->note,
        );
        Yii::$app->response->setStatusCode(201);
        Yii::$app->response->getHeaders()->set('Location', Url::toRoute(['view', 'id' => $movement->id], true));

        return $movement;
    }

    /**
     * @return array<string, list<string>>
     */
    #[Override]
    protected function getPermissionActions(): array
    {
        return ['read' => ['index', 'view'], 'write' => ['receive', 'adjust']];
    }

    /**
     * @return array<string, list<string>>
     */
    #[Override]
    protected function verbs(): array
    {
        return [
            'index' => ['GET', 'HEAD'],
            'view' => ['GET', 'HEAD'],
            'receive' => ['POST'],
            'adjust' => ['POST'],
        ];
    }
}
