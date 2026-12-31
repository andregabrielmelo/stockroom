<?php

declare(strict_types=1);

namespace app\domain\workspaces\models;

use app\core\db\ActiveRecord;
use LogicException;
use Override;
use Yii;
use yii\base\InvalidConfigException;
use yii\db\ActiveQuery;

/**
 * A model whose rows belong to a workspace (a `workspace_id` column): find() returns only the
 * current workspace's rows, and a new record joins it. The column is never a client's to set or
 * see. A model with its own query class builds it through inWorkspace(). Without a current workspace both throw, so no query can reach every workspace by mistake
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
        return static::inWorkspace(parent::find());
    }

    /**
     * $query narrowed to the current workspace's rows: what find() returns, for a model whose own
     * find() builds its own query class (`static::inWorkspace(new ProductQuery(static::class))`).
     *
     * @template Q of ActiveQuery
     *
     * @param Q $query
     *
     * @return Q
     *
     * @throws LogicException without a current workspace
     */
    protected static function inWorkspace(ActiveQuery $query): ActiveQuery
    {
        $query->andWhere([static::tableName() . '.workspace_id' => Yii::$app->workspace->requireId()]);

        return $query;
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
