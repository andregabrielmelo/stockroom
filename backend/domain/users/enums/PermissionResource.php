<?php

declare(strict_types=1);

namespace app\domain\users\enums;

use app\core\enums\Values;

/**
 * The `<resource>` part of each Permission, and what an ActiveController's `$resource` takes:
 * `PermissionResource::Products` checks products:read and products:write.
 */
enum PermissionResource: string
{
    use Values;

    case Users = 'users';
    case Categories = 'categories';
    case Products = 'products';
    case Customers = 'customers';
    case Stock = 'stock';
    case Orders = 'orders';
    case Dashboard = 'dashboard';
}
