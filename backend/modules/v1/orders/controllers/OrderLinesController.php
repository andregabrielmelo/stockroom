<?php

declare(strict_types=1);

namespace app\modules\v1\orders\controllers;

use app\core\rest\ActiveController;
use app\domain\orders\models\Order;
use app\domain\orders\models\OrderLine;
use app\domain\users\enums\PermissionResource;
use BackedEnum;
use Override;
use Yii;
use yii\db\ActiveQuery;
use yii\web\NotFoundHttpException;

/**
 * A draft's lines, behind orders:write: POST /api/v1/orders/{orderId}/lines adds one (a product and
 * a quantity), PATCH .../lines/{id} changes its quantity, DELETE .../lines/{id} removes it. Each
 * write updates the order's total and raises its version, in the line's transaction; an order
 * that isn't a draft is a 422 on `status` (ADR 020). The lines are read with their order
 * (`?expand=lines`).
 *
 * @extends ActiveController<OrderLine>
 */
final class OrderLinesController extends ActiveController
{
    #[Override]
    public string $modelClass = OrderLine::class;
    #[Override]
    public ?BackedEnum $resource = PermissionResource::Orders;
    #[Override]
    public string $updateScenario = OrderLine::SCENARIO_UPDATE;

    /**
     * @return array<string, array<string, mixed>>
     */
    #[Override]
    public function actions(): array
    {
        $actions = parent::actions();
        unset($actions['index'], $actions['view'], $actions['create']);

        return $actions;
    }

    /**
     * The line belongs to the order in the URL; its product and quantity come from the body.
     *
     * @throws NotFoundHttpException
     */
    public function actionCreate(string $orderId): OrderLine
    {
        $order = Order::find()->andWhere([Order::tableName() . '.id' => (int) $orderId])->one()
            ?? throw new NotFoundHttpException(Yii::t('app/error', 'This item doesn\'t exist.'));
        $line = new OrderLine(['order_id' => $order->id]);
        $line->populateRelation('order', $order);
        $line->load(Yii::$app->request->bodyParams, '');
        if ($line->save()) {
            Yii::$app->response->setStatusCode(201);
        }

        return $line;
    }

    /**
     * Only the lines of the order in the URL.
     *
     * @return ActiveQuery<OrderLine>
     */
    #[Override]
    protected function query(): ActiveQuery
    {
        return OrderLine::find()->andWhere([OrderLine::tableName() . '.order_id' => (int) Yii::$app->request->get('orderId')]);
    }

    /**
     * @return array<string, list<string>>
     */
    #[Override]
    protected function getPermissionActions(): array
    {
        return ['write' => ['create', 'update', 'delete']];
    }

    /**
     * @return array<string, list<string>>
     */
    #[Override]
    protected function verbs(): array
    {
        return [
            'create' => ['POST'],
            'update' => ['PATCH'],
            'delete' => ['DELETE'],
        ];
    }
}
