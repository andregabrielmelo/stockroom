<?php

declare(strict_types=1);

namespace app\domain\catalog\models;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\helpers\DateHelper;
use app\domain\catalog\queries\CategoryQuery;
use app\domain\catalog\queries\ProductQuery;
use app\domain\inventory\models\StockBalance;
use app\domain\workspaces\models\WorkspaceRecord;
use LogicException;
use Override;
use Throwable;
use Yii;
use yii\base\InvalidConfigException;
use yii\db\ActiveQuery;

/**
 * A product: a SKU, unique in its workspace, a category, a unit price (exact, two decimal places,
 * kept as a string so it never passes through a float) and the minimum stock under which it is
 * low. Stock movements and orders point at it, so deleting it only soft-deletes it (`deleted_at`
 * set, ADR 027), which keeps it out of new orders and movements; restore() brings it back.
 *
 * Its stock is a StockBalance, inserted with it in one transaction; `on_hand`, `reserved` and
 * `available` come from there.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $category_id
 * @property string $sku
 * @property string $name
 * @property string $unit_price
 * @property int $min_stock
 * @property string|null $deleted_at
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read Category|null $category
 * @property-read StockBalance|null $balance
 *
 * @mixin SoftDeleteBehavior
 */
final class Product extends WorkspaceRecord
{
    /** Up to 10 digits before the point and 2 after: the column's numeric(12, 2). */
    public const string PRICE_PATTERN = '/^\d{1,10}(\.\d{1,2})?$/';

    public static function tableName(): string
    {
        return '{{%product}}';
    }

    /**
     * @return ProductQuery<Product>
     *
     * @throws InvalidConfigException
     */
    #[Override]
    public static function find(): ProductQuery
    {
        /** @var ProductQuery<Product> */
        return self::inWorkspace(Yii::createObject(ProductQuery::class, [self::class]));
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
     * The insert and its stock balance in one transaction.
     *
     * @return array<string, int>
     */
    #[Override]
    public function transactions(): array
    {
        return [self::SCENARIO_DEFAULT => self::OP_INSERT];
    }

    /**
     * @return list<array<int|string, mixed>>
     */
    #[Override]
    public function rules(): array
    {
        return [
            [['sku', 'name'], 'trim'],
            [['sku'], 'filter', 'filter' => 'mb_strtoupper', 'skipOnEmpty' => true],
            [['sku', 'name', 'category_id', 'unit_price'], 'required'],
            [['sku'], 'string', 'max' => 40],
            [['sku'], 'match', 'pattern' => '/^[A-Z0-9][A-Z0-9._-]*$/', 'message' => Yii::t('app/error', 'Use letters, digits, dots, dashes and underscores.')],
            [['sku'], 'unique', 'message' => Yii::t('app/error', 'A product with this SKU already exists.')],
            [['name'], 'string', 'max' => 150],
            [['unit_price'], 'filter', 'filter' => self::priceToString(...)],
            [['unit_price'], 'match', 'pattern' => self::PRICE_PATTERN, 'message' => Yii::t('app/error', 'Use a price of at least 0, with up to 2 decimal places.')],
            [['unit_price'], 'filter', 'filter' => self::normalizePrice(...)],
            [['category_id'], 'integer'],
            // A product can stay in a category deleted later, but can't move into one.
            [
                ['category_id'],
                'exist',
                'targetClass' => Category::class,
                'targetAttribute' => 'id',
                'filter' => static fn(CategoryQuery $query): CategoryQuery => $query->notDeleted(),
                'when' => static fn(self $model): bool => $model->isAttributeChanged('category_id', false),
                'message' => Yii::t('app/error', 'Choose a category that exists and isn\'t deleted.'),
            ],
            [['min_stock'], 'integer', 'min' => 0, 'max' => 1_000_000],
            [['min_stock'], 'default', 'value' => 0],
            [['version'], 'integer'],
            [['version'], 'default', 'value' => 0],
        ];
    }

    /**
     * A price a client sent as a JSON number (12.5) as the string it reads as; anything else as it
     * is, for the pattern to judge.
     */
    private static function priceToString(mixed $value): mixed
    {
        return is_int($value) || is_float($value) ? (string) $value : $value;
    }

    /** "12.5" as "12.50", "3" as "3.00": how the column returns it. */
    private static function normalizePrice(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }
        [$units, $cents] = [...explode('.', $value, 2), ''];

        return (ltrim($units, '0') ?: '0') . '.' . str_pad($cents, 2, '0');
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function attributeLabels(): array
    {
        return [
            'sku' => Yii::t('app', 'SKU'),
            'name' => Yii::t('app', 'Name'),
            'category_id' => Yii::t('app', 'Category'),
            'unit_price' => Yii::t('app', 'Unit price'),
            'min_stock' => Yii::t('app', 'Minimum stock'),
        ];
    }

    /**
     * @return ActiveQuery<Category>
     */
    public function getCategory(): ActiveQuery
    {
        /** @var ActiveQuery<Category> */
        return $this->hasOne(Category::class, ['id' => 'category_id']);
    }

    /**
     * @return ActiveQuery<StockBalance>
     */
    public function getBalance(): ActiveQuery
    {
        /** @var ActiveQuery<StockBalance> */
        return $this->hasOne(StockBalance::class, ['product_id' => 'id']);
    }

    /**
     * Whether what's available is under the minimum. ProductQuery::lowStock() is the same rule in
     * SQL: change both together.
     */
    public function isLowStock(): bool
    {
        return ($this->balance?->getAvailable() ?? 0) < $this->min_stock;
    }

    /**
     * @param bool $insert
     * @param array<string, mixed> $changedAttributes
     */
    #[Override]
    public function afterSave($insert, $changedAttributes): void
    {
        parent::afterSave($insert, $changedAttributes);
        if ($insert) {
            $balance = new StockBalance(['product_id' => $this->id, 'on_hand' => 0, 'reserved' => 0]);
            if (!$balance->save(false)) {
                throw new LogicException("Product $this->id got no stock balance.");
            }
            $this->populateRelation('balance', $balance);
        }
    }

    /**
     * What clients see. The stock fields read the balance: lists load it with the products
     * (ProductSearch), so they cost no query each.
     *
     * @return array<int|string, string|callable>
     */
    #[Override]
    public function fields(): array
    {
        return [
            'id',
            'sku',
            'name',
            'category_id',
            'unit_price',
            'min_stock',
            'on_hand' => static fn(self $model): int => $model->balance->on_hand ?? 0,
            'reserved' => static fn(self $model): int => $model->balance->reserved ?? 0,
            'available' => static fn(self $model): int => $model->balance?->getAvailable() ?? 0,
            'low_stock' => static fn(self $model): bool => $model->isLowStock(),
            'deleted_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->deleted_at),
            'version',
            'created_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->created_at),
            'updated_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->updated_at),
        ];
    }

    /**
     * @return list<string>
     */
    #[Override]
    public function extraFields(): array
    {
        return ['category'];
    }
}
