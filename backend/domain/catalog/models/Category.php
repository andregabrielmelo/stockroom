<?php

declare(strict_types=1);

namespace app\domain\catalog\models;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\helpers\DateHelper;
use app\domain\catalog\queries\CategoryQuery;
use app\domain\workspaces\models\WorkspaceRecord;
use Override;
use Throwable;
use Yii;
use yii\base\InvalidConfigException;

/**
 * A product category. Products point at it, so deleting it only soft-deletes it (`deleted_at`
 * set, ADR 027), which keeps it out of the choices for new products; restore() brings it back.
 *
 * @property int $id
 * @property int $workspace_id
 * @property string $name
 * @property string|null $deleted_at
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 *
 * @mixin SoftDeleteBehavior
 */
final class Category extends WorkspaceRecord
{
    public static function tableName(): string
    {
        return '{{%category}}';
    }

    /**
     * @return CategoryQuery<Category>
     *
     * @throws InvalidConfigException
     */
    #[Override]
    public static function find(): CategoryQuery
    {
        /** @var CategoryQuery<Category> */
        return self::inWorkspace(Yii::createObject(CategoryQuery::class, [self::class]));
    }

    public function optimisticLock(): string
    {
        return 'version';
    }

    /**
     * @return array<int|string, mixed>
     */
    #[Override]
    public function behaviors(): array
    {
        return [...parent::behaviors(), SoftDeleteBehavior::NAME => SoftDeleteBehavior::class];
    }

    /**
     * Soft-deletes it: the rows that point at it stay valid, and restore() brings it back.
     *
     * @return false|int 1|false
     *
     * @throws Throwable
     */
    #[Override]
    public function delete(): false|int
    {
        return $this->softDelete() ? 1 : false;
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
            'deleted_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->deleted_at),
            'version',
            'created_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->created_at),
            'updated_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->updated_at),
        ];
    }
}
