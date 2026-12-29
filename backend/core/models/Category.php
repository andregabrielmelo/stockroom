<?php

declare(strict_types=1);

namespace app\core\models;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\WorkspaceRecord;
use app\core\helpers\DateHelper;
use Override;
use Yii;

/**
 * A product category. Never deleted, since products point at it: archived instead, which keeps it
 * out of the choices for new products.
 *
 * @property int $id
 * @property int $workspace_id
 * @property string $name
 * @property bool $archived
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 */
final class Category extends WorkspaceRecord
{
    public static function tableName(): string
    {
        return '{{%category}}';
    }

    /**
     * @return array<int|string, mixed>
     */
    #[Override]
    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        unset($behaviors[SoftDeleteBehavior::NAME]);

        return $behaviors;
    }

    public function optimisticLock(): string
    {
        return 'version';
    }

    /**
     * @return list<array<int|string, mixed>>
     */
    #[Override]
    public function rules(): array
    {
        return [
            [['name'], 'trim'],
            [['name'], 'required'],
            [['name'], 'string', 'max' => 100],
            [['name'], 'unique', 'message' => Yii::t('app/error', 'A category with this name already exists.')],
            [['archived'], 'boolean'],
            [['archived'], 'default', 'value' => false],
            [['version'], 'integer'],
            [['version'], 'default', 'value' => 0],
        ];
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function attributeLabels(): array
    {
        return [
            'name' => Yii::t('app', 'Name'),
            'archived' => Yii::t('app', 'Archived'),
        ];
    }

    /**
     * @return array<int|string, string|callable>
     */
    #[Override]
    public function fields(): array
    {
        return [
            'id',
            'name',
            'archived',
            'version',
            'created_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->created_at),
            'updated_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->updated_at),
        ];
    }
}
