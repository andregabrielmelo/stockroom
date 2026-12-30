<?php

declare(strict_types=1);

namespace app\domain\orders\models;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\helpers\DateHelper;
use app\domain\orders\queries\CustomerQuery;
use app\domain\workspaces\models\WorkspaceRecord;
use Override;
use Throwable;
use Yii;
use yii\base\InvalidConfigException;

/**
 * Someone who orders. Orders point at them, so deleting one only soft-deletes it (`deleted_at`
 * set, ADR 027), which keeps them out of the choices for new orders; restore() brings them back.
 *
 * @property int $id
 * @property int $workspace_id
 * @property string $name
 * @property string|null $email
 * @property string|null $document
 * @property string|null $deleted_at
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 *
 * @mixin SoftDeleteBehavior
 */
final class Customer extends WorkspaceRecord
{
    public static function tableName(): string
    {
        return '{{%customer}}';
    }

    /**
     * @return CustomerQuery<Customer>
     *
     * @throws InvalidConfigException
     */
    #[Override]
    public static function find(): CustomerQuery
    {
        /** @var CustomerQuery<Customer> */
        return self::inWorkspace(Yii::createObject(CustomerQuery::class, [self::class]));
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
            [['name', 'email', 'document'], 'trim'],
            [['email', 'document'], 'default', 'value' => null],
            [['name'], 'required'],
            [['name'], 'string', 'max' => 150],
            [['email'], 'string', 'max' => 255],
            [['email'], 'email'],
            [['document'], 'string', 'max' => 32],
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
            'deleted_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->deleted_at),
            'version',
            'created_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->created_at),
            'updated_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->updated_at),
        ];
    }
}
