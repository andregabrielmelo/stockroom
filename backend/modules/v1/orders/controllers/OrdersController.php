<?php

declare(strict_types=1);

namespace app\modules\v1\orders\controllers;

use app\core\exceptions\ValidationException;
use app\core\rest\ActiveController;
use app\domain\orders\models\Order;
use app\domain\orders\services\OrderServiceInterface;
use app\modules\v1\orders\requests\OrderRequest;
use app\modules\v1\orders\requests\VersionRequest;
use app\modules\v1\orders\searches\OrderSearch;
use Override;
use Yii;
use yii\db\StaleObjectException;
use yii\helpers\Url;
use yii\web\ConflictHttpException;
use yii\web\NotFoundHttpException;

/**
 * Orders: GET /api/v1/orders and /api/v1/orders/{id} behind orders:read; creating and changing drafts
 * (POST, PATCH) and POST /api/v1/orders/{id}/confirm, /ship and /cancel behind orders:write.
 * OrderService does the work (ADR 023). Every write takes the order's `version`: a stale one is a
 * 409, and so is a transition the order's status doesn't allow.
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
    public ?string $resource = 'orders';

    public function __construct(
        $id,
        $module,
        private readonly OrderServiceInterface $orders,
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
     */
    public function actionCreate(): Order
    {
        $request = $this->validate(new OrderRequest(), Yii::$app->request->getBodyParams());
        $order = $this->orders->createDraft((int) $request->customer_id, $request->lines() ?? []);
        Yii::$app->response->setStatusCode(201);
        Yii::$app->response->getHeaders()->set('Location', Url::toRoute(['view', 'id' => $order->id], true));

        return $order;
    }

    /**
     * @throws ValidationException
     * @throws NotFoundHttpException
     * @throws ConflictHttpException
     * @throws StaleObjectException
     */
    public function actionUpdate(string $id): Order
    {
        $order = $this->findModel($id);
        $request = $this->validate(new OrderRequest(['scenario' => OrderRequest::SCENARIO_UPDATE]), Yii::$app->request->getBodyParams());

        return $this->orders->updateDraft(
            $order,
            (int) $request->version,
            $request->customer_id === null ? null : (int) $request->customer_id,
            $request->lines(),
        );
    }

    /**
     * @throws ValidationException
     * @throws NotFoundHttpException
     * @throws ConflictHttpException
     * @throws StaleObjectException
     */
    public function actionConfirm(string $id): Order
    {
        return $this->orders->confirm($this->findModel($id), $this->version());
    }

    /**
     * @throws ValidationException
     * @throws NotFoundHttpException
     * @throws ConflictHttpException
     * @throws StaleObjectException
     */
    public function actionShip(string $id): Order
    {
        return $this->orders->ship($this->findModel($id), $this->version());
    }

    /**
     * @throws ValidationException
     * @throws NotFoundHttpException
     * @throws ConflictHttpException
     * @throws StaleObjectException
     */
    public function actionCancel(string $id): Order
    {
        return $this->orders->cancel($this->findModel($id), $this->version());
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

    /**
     * @throws ValidationException
     */
    private function version(): int
    {
        return (int) $this->validate(new VersionRequest(), Yii::$app->request->getBodyParams())->version;
    }
}
