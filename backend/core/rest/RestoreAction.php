<?php

declare(strict_types=1);

namespace app\core\rest;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\ActiveRecord;
use LogicException;
use Throwable;
use yii\base\InvalidConfigException;
use yii\rest\Action;

/**
 * Brings a soft-deleted record back and answers it, as UpdateAction does. Its findModel is
 * ActiveController::findDeletedModel(): a record that isn't deleted is a 404, as a second
 * DELETE is.
 */
final class RestoreAction extends Action
{
    /**
     * @throws Throwable a stale `version` (StaleObjectException), or a handler's exception
     */
    public function run(string $id): ActiveRecord
    {
        $model = $this->findModel($id);
        if (!$model instanceof ActiveRecord) {
            throw new InvalidConfigException(self::class . ' needs an ' . ActiveRecord::class . '.');
        }
        if ($this->checkAccess !== null) {
            call_user_func($this->checkAccess, $this->id, $model);
        }
        $softDelete = $model->getBehavior(SoftDeleteBehavior::NAME);
        if (!$softDelete instanceof SoftDeleteBehavior) {
            throw new InvalidConfigException($model::class . ' has no soft delete to restore from.');
        }
        if ($softDelete->restore() === false) {
            throw new LogicException($model::class . ": a handler cancelled the restore of $id.");
        }

        return $model;
    }
}
