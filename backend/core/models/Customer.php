<?php

declare(strict_types=1);

namespace app\core\models;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\WorkspaceRecord;
use app\core\helpers\DateHelper;
use Override;
use Yii;

/**
 * Someone who orders. Never deleted, since orders point at them: archived instead, which keeps
 * them out of the choices for new orders.
 *
 * @property int $id
 * @property int $workspace_id
 * @property string $name
 * @property string|null $email
 * @property string|null $document
 * @property bool $archived
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 */
final class Customer extends WorkspaceRecord
{
    public static function tableName(): string
    {
        return '{{%customer}}';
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
            [['name', 'email', 'document'], 'trim'],
            [['email', 'document'], 'default', 'value' => null],
            [['name'], 'required'],
            [['name'], 'string', 'max' => 150],
            [['email'], 'string', 'max' => 255],
            [['email'], 'email'],
            [['document'], 'string', 'max' => 32],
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
            'email' => Yii::t('app', 'Email'),
            'document' => Yii::t('app', 'Document'),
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
            'email',
            'document',
            'archived',
            'version',
            'created_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->created_at),
            'updated_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->updated_at),
        ];
    }
}
