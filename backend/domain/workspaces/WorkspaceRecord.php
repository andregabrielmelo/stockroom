<?php

declare(strict_types=1);

namespace app\domain\workspaces;

use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;
use Override;
use Yii;
use yii\base\InvalidConfigException;

/**
 * A model whose rows belong to a workspace (a `workspace_id` column): find() returns only the
 * current workspace's rows, and a new record joins it. The column is never a client's to set or
 * see. Without a current workspace both throw, so no query can reach every workspace by mistake
 * (ADR 021).
 *
 * @property int $workspace_id
 */
abstract class WorkspaceRecord extends ActiveRecord
{
    /**
     * @return ActiveQuery<static>
     * @throws InvalidConfigException
     */
    #[Override]
    public static function find(): ActiveQuery
    {
        return parent::find()->andWhere([static::tableName() . '.workspace_id' => Yii::$app->workspace->requireId()]);
    }

    /**
     * @param bool $insert
     */
    #[Override]
    public function beforeSave($insert): bool
    {
        if ($insert) {
            $this->workspace_id = Yii::$app->workspace->requireId();
        }

        return parent::beforeSave($insert);
    }
}
