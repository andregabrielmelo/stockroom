<?php

declare(strict_types=1);

namespace app\domain\users\enums;

use app\core\enums\Values;

/**
 * The roles, each a set of permissions. A user has one or more roles, and the permissions of
 * all of them. Changing this enum and running `./yii rbac/sync` updates the RBAC tables.
 *
 * Admins run the workspace and its users; managers run the catalog, the stock and the orders;
 * clerks receive stock and handle orders. A new account is a plain user until an admin gives it a
 * role.
 */
enum Role: string
{
    use Values;

    case Admin = 'admin';
    case Manager = 'manager';
    case Clerk = 'clerk';
    case User = 'user';

    /**
     * @return list<Permission>
     */
    public function getPermissions(): array
    {
        return match ($this) {
            self::Admin => Permission::cases(),
            self::Manager => array_values(array_filter(
                Permission::cases(),
                static fn(Permission $permission): bool => !in_array($permission, [Permission::UsersRead, Permission::UsersWrite], true),
            )),
            self::Clerk => [
                Permission::CategoriesRead,
                Permission::ProductsRead,
                Permission::CustomersRead,
                Permission::StockRead,
                Permission::StockWrite,
                Permission::OrdersRead,
                Permission::OrdersWrite,
                Permission::DashboardRead,
            ],
            self::User => [],
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Admin => 'Administrator: every permission',
            self::Manager => 'Manager: the catalog, customers, stock and orders',
            self::Clerk => 'Clerk: receives stock and handles orders',
            self::User => 'User: their own account only',
        };
    }
}
