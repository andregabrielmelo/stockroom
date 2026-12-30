<?php

declare(strict_types=1);

namespace tests\Unit;

use app\domain\users\enums\Permission;
use app\domain\users\enums\Role;
use tests\Support\TestCase;

/**
 * What each role may do: admins everything, managers all but the users admin, clerks stock and
 * orders over a catalog they can only read.
 */
final class RoleTest extends TestCase
{
    public function testAdminsHaveEveryPermission(): void
    {
        $this->assertSame(Permission::cases(), Role::Admin->getPermissions());
    }

    public function testManagersCantManageUsers(): void
    {
        $permissions = Role::Manager->getPermissions();

        $this->assertNotContains(Permission::UsersRead, $permissions);
        $this->assertNotContains(Permission::UsersWrite, $permissions);
        $this->assertContains(Permission::ProductsWrite, $permissions);
        $this->assertContains(Permission::OrdersWrite, $permissions);
    }

    public function testClerksReadTheCatalogAndHandleStockAndOrders(): void
    {
        $permissions = Role::Clerk->getPermissions();

        $this->assertContains(Permission::ProductsRead, $permissions);
        $this->assertNotContains(Permission::ProductsWrite, $permissions);
        $this->assertNotContains(Permission::CategoriesWrite, $permissions);
        $this->assertNotContains(Permission::CustomersWrite, $permissions);
        $this->assertContains(Permission::StockWrite, $permissions);
        $this->assertContains(Permission::OrdersWrite, $permissions);
        $this->assertNotContains(Permission::UsersRead, $permissions);
    }

    public function testPlainUsersHaveNone(): void
    {
        $this->assertSame([], Role::User->getPermissions());
    }
}
