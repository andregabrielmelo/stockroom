<?php

declare(strict_types=1);

namespace app\domain\users\enums;

use app\core\enums\Values;

/**
 * Every permission, named `<resource>:<action>`. `./yii rbac/sync` writes them to the RBAC
 * tables; an ActiveController with `$resource = PermissionResource::Products` checks products:read
 * and products:write. Each `<resource>` is a PermissionResource case. The frontend's Permission enum mirrors this one.
 */
enum Permission: string
{
    use Values;

    case UsersRead = 'users:read';
    case UsersWrite = 'users:write';
    case CategoriesRead = 'categories:read';
    case CategoriesWrite = 'categories:write';
    case CategoriesRestore = 'categories:restore';
    case ProductsRead = 'products:read';
    case ProductsWrite = 'products:write';
    case ProductsRestore = 'products:restore';
    case CustomersRead = 'customers:read';
    case CustomersWrite = 'customers:write';
    case CustomersRestore = 'customers:restore';
    case StockRead = 'stock:read';
    case StockWrite = 'stock:write';
    case OrdersRead = 'orders:read';
    case OrdersWrite = 'orders:write';
    case DashboardRead = 'dashboard:read';

    public function getDescription(): string
    {
        return match ($this) {
            self::UsersRead => 'See users',
            self::UsersWrite => 'Create, change and delete users',
            self::CategoriesRead => 'See categories',
            self::CategoriesWrite => 'Create, change and delete categories',
            self::CategoriesRestore => 'Restore deleted categories',
            self::ProductsRead => 'See products and their stock',
            self::ProductsWrite => 'Create, change and delete products',
            self::ProductsRestore => 'Restore deleted products',
            self::CustomersRead => 'See customers',
            self::CustomersWrite => 'Create, change and delete customers',
            self::CustomersRestore => 'Restore deleted customers',
            self::StockRead => 'See stock movements',
            self::StockWrite => 'Receive and adjust stock',
            self::OrdersRead => 'See orders',
            self::OrdersWrite => 'Create, confirm, ship and cancel orders',
            self::DashboardRead => 'See the dashboard',
        };
    }
}
