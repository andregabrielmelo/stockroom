<?php

declare(strict_types=1);

namespace app\domain\inventory\enums;

use app\core\enums\Values;

/**
 * Why a product's physical stock changed: goods arrived, an order left, or a count corrected it.
 */
enum StockMovementType: string
{
    use Values;

    case Receipt = 'receipt';
    case Shipment = 'shipment';
    case Adjustment = 'adjustment';
}
