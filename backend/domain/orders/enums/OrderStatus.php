<?php

declare(strict_types=1);

namespace app\domain\orders\enums;

use app\core\enums\Values;
use Yii;

/**
 * Where an order is in its life: a draft is edited freely; confirming reserves its stock; shipping
 * takes the stock out; cancelling releases what was reserved (ADR 023).
 */
enum OrderStatus: string
{
    use Values;

    case Draft = 'draft';
    case Confirmed = 'confirmed';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';

    /**
     * The statuses an order may move to this one from; a draft "moves" to draft when it is edited.
     *
     * @return list<self>
     */
    public function reachableFrom(): array
    {
        return match ($this) {
            self::Draft => [self::Draft],
            self::Confirmed => [self::Draft],
            self::Shipped => [self::Confirmed],
            self::Cancelled => [self::Draft, self::Confirmed],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => Yii::t('app', 'draft'),
            self::Confirmed => Yii::t('app', 'confirmed'),
            self::Shipped => Yii::t('app', 'shipped'),
            self::Cancelled => Yii::t('app', 'cancelled'),
        };
    }
}
