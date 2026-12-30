<?php

declare(strict_types=1);

namespace app\modules\v1\orders\requests;

use app\domain\inventory\models\StockMovement;
use app\domain\orders\services\OrderServiceInterface;
use Yii;
use yii\base\Model;

/**
 * A draft order (POST /api/v1/orders, PATCH /api/v1/orders/{id}): the customer, and the lines, each a
 * product and a quantity, every product once. On PATCH, `version` is required and a field left
 * out stays as it is.
 */
final class OrderRequest extends Model
{
    public const string SCENARIO_UPDATE = 'update';

    public mixed $customer_id = null;
    public mixed $lines = null;
    public mixed $version = null;

    /** @var list<array{product_id: int, quantity: int}>|null */
    private ?array $validLines = null;

    public function scenarios(): array
    {
        return [
            self::SCENARIO_DEFAULT => ['customer_id', 'lines'],
            self::SCENARIO_UPDATE => ['customer_id', 'lines', 'version'],
        ];
    }

    public function rules(): array
    {
        return [
            [['customer_id'], 'required', 'on' => self::SCENARIO_DEFAULT],
            [['version'], 'required', 'on' => self::SCENARIO_UPDATE],
            [['customer_id', 'version'], 'integer'],
            [['lines'], 'validateLines', 'skipOnEmpty' => false],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'customer_id' => Yii::t('app', 'Customer'),
            'lines' => Yii::t('app', 'Lines'),
        ];
    }

    public function validateLines(): void
    {
        if ($this->lines === null) {
            $this->validLines = null;

            return;
        }
        if (!is_array($this->lines) || !array_is_list($this->lines) || count($this->lines) > OrderServiceInterface::MAX_LINES) {
            $this->addError('lines', Yii::t('app/error', 'Send up to {max} lines, each a product_id and a quantity.', ['max' => OrderServiceInterface::MAX_LINES]));

            return;
        }
        $lines = [];
        foreach ($this->lines as $index => $line) {
            $productId = is_array($line) ? filter_var($line['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            $quantity = is_array($line) ? filter_var($line['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => StockMovement::MAX_QUANTITY]]) : false;
            if ($productId === false || $quantity === false) {
                $this->addError('lines', Yii::t('app/error', 'Line {number}: choose a product and a quantity from 1 to {max}.', ['number' => $index + 1, 'max' => StockMovement::MAX_QUANTITY]));

                continue;
            }
            if (array_key_exists($productId, $lines)) {
                $this->addError('lines', Yii::t('app/error', 'Line {number}: each product goes on one line only.', ['number' => $index + 1]));

                continue;
            }
            $lines[$productId] = ['product_id' => $productId, 'quantity' => $quantity];
        }
        $this->validLines = array_values($lines);
    }

    /**
     * The lines, validated; null when the request left them out.
     *
     * @return list<array{product_id: int, quantity: int}>|null
     */
    public function lines(): ?array
    {
        return $this->validLines;
    }
}
