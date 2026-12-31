<?php

declare(strict_types=1);

namespace app\modules\v1\inventory\controllers;

use app\core\exceptions\ValidationException;
use app\core\rest\ActiveController;
use app\domain\inventory\models\StockMovement;
use app\domain\inventory\services\RecordedMovement;
use app\domain\inventory\services\StockServiceInterface;
use app\domain\users\enums\PermissionResource;
use app\modules\v1\inventory\requests\AdjustmentRequest;
use app\modules\v1\inventory\requests\ReceiptRequest;
use app\modules\v1\inventory\searches\StockMovementSearch;
use BackedEnum;
use Override;
use Yii;
use yii\helpers\Url;

/**
 * The stock ledger: GET /api/v1/stock-movements (`?product_id=` for one product) and
 * /api/v1/stock-movements/{id} behind stock:read; POST .../receipts and .../adjustments behind
 * stock:write. StockService records the movement and updates the balance in one transaction.
 *
 * Both POSTs take an optional `Idempotency-Key` header: a retry with the same key answers 200
 * with the movement the first request made (201) and changes nothing.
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
        $id,
        $module,
        private readonly StockServiceInterface $stockService,
        $config = [],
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

        return $this->respond($this->stockService->receive(
            (int) $request->product_id,
            (int) $request->quantity,
            is_string($request->note) ? $request->note : null,
            $this->idempotencyKey(),
        ));
    }

    /**
     * @throws ValidationException
     */
    public function actionAdjust(): StockMovement
    {
        $request = $this->validate(new AdjustmentRequest(), Yii::$app->request->bodyParams);

        return $this->respond($this->stockService->adjust(
            (int) $request->product_id,
            (int) $request->quantity_delta,
            (string) $request->note,
            $this->idempotencyKey(),
        ));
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

    private function respond(RecordedMovement $recorded): StockMovement
    {
        if ($recorded->replayed) {
            // A replay creates nothing, so there's no new resource for a Location to name.
            Yii::$app->response->setStatusCode(200);
        } else {
            Yii::$app->response->setStatusCode(201);
            Yii::$app->response->getHeaders()->set('Location', Url::toRoute(['view', 'id' => $recorded->movement->id], true));
        }

        return $recorded->movement;
    }

    /**
     * @throws ValidationException
     */
    private function idempotencyKey(): ?string
    {
        $key = Yii::$app->request->headers->get('Idempotency-Key');
        if (!is_string($key) || $key === '') {
            return null;
        }
        if (strlen($key) > 64 || preg_match('/^[\x21-\x7e]+$/', $key) !== 1) {
            throw new ValidationException(['idempotency_key' => [Yii::t('app/error', 'The Idempotency-Key header must be 1 to 64 visible ASCII characters.')]]);
        }

        return $key;
    }
}
