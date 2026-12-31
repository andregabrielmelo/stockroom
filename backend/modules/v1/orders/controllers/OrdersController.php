<?php

declare(strict_types=1);

namespace app\modules\v1\orders\controllers;

use app\core\exceptions\ValidationException;
use app\core\rest\ActiveController;
use app\domain\orders\models\Order;
use app\domain\orders\services\OrderServiceInterface;
use app\domain\users\enums\PermissionResource;
use app\modules\v1\orders\requests\CancelRequest;
use app\modules\v1\orders\requests\ConfirmRequest;
use app\modules\v1\orders\requests\ShipRequest;
use app\modules\v1\orders\searches\OrderSearch;
use BackedEnum;
use Override;
use Yii;
use yii\base\Module;
use yii\db\StaleObjectException;
use yii\web\NotFoundHttpException;

/**
 * Orders: GET /api/v1/orders and /api/v1/orders/{id} behind orders:read; creating a draft (POST,
 * its customer), changing a draft's customer (PATCH, with `version`) and POST
 * /api/v1/orders/{id}/confirm, /ship and /cancel behind orders:write. A draft's lines are
 * OrderLinesController's. Order's rules check each write: a change its status doesn't allow is a
 * 422 on `status`, and a stale `version` a 409. OrderService moves the stock (ADR 023, ADR 029).
 *
 * @extends ActiveController<Order>
 */
final class OrdersController extends ActiveController
{
    #[Override]
    public string $modelClass = Order::class;
    #[Override]
    public ?string $searchModelClass = OrderSearch::class;
    #[Override]
    public ?BackedEnum $resource = PermissionResource::Orders;

    public function __construct(
        string $id,
        Module $module,
        private readonly OrderServiceInterface $orders,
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
        unset($actions['delete']);

        return $actions;
    }

    /**
     * With its customer and lines loaded, for `?expand=customer,lines.product`.
     *
     * @throws NotFoundHttpException
     */
    #[Override]
    public function findModel(string $id): Order
    {
        return Order::find()->with(['customer', 'lines.product.balance'])->andWhere([Order::tableName() . '.id' => (int) $id])->one()
            ?? throw new NotFoundHttpException(Yii::t('app/error', 'This item doesn\'t exist.'));
    }

    /**
     * @throws ValidationException
     * @throws NotFoundHttpException
     * @throws StaleObjectException
     */
    public function actionConfirm(string $id): Order
    {
        $order = $this->findModel($id);
        $request = $this->validate(new ConfirmRequest(), Yii::$app->request->bodyParams);

        return $this->orders->confirm($order, (int) $request->version);
    }

    /**
     * @throws ValidationException
     * @throws NotFoundHttpException
     * @throws StaleObjectException
     */
    public function actionShip(string $id): Order
    {
        $order = $this->findModel($id);
        $request = $this->validate(new ShipRequest(), Yii::$app->request->bodyParams);

        return $this->orders->ship($order, (int) $request->version);
    }

    /**
     * @throws ValidationException
     * @throws NotFoundHttpException
     * @throws StaleObjectException
     */
    public function actionCancel(string $id): Order
    {
        $order = $this->findModel($id);
        $request = $this->validate(new CancelRequest(), Yii::$app->request->bodyParams);

        return $this->orders->cancel($order, (int) $request->version);
    }

    /**
     * @return array<string, list<string>>
     */
    #[Override]
    protected function getPermissionActions(): array
    {
        return ['read' => ['index', 'view'], 'write' => ['create', 'update', 'confirm', 'ship', 'cancel']];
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
            'create' => ['POST'],
            'update' => ['PATCH'],
            'confirm' => ['POST'],
            'ship' => ['POST'],
            'cancel' => ['POST'],
        ];
    }
}
