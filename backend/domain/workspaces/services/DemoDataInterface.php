<?php

declare(strict_types=1);

namespace app\domain\workspaces\services;

use LogicException;

/**
 * Fictional sample data for a workspace: what a guest finds when they try Stockroom, and what
 * `./yii demo/seed` puts in an empty workspace. Bound to DemoData in config/common.php (ADR 006).
 */
interface DemoDataInterface
{
    /**
     * Fills the current workspace: categories, products with stock received and a few
     * adjustments, customers, and orders in every status, all through StockService, the order
     * models and OrderService, so the ledger and the balances agree.
     *
     * @throws LogicException there is no current workspace, or it already has products
     */
    public function seed(): void;
}
