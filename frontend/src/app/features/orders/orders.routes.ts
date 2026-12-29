import type { Routes } from '@angular/router';
import { Permission } from '../../core/enums/permissions';
import { permissionGuard } from '../../core/router/permission-guard';

/** Orders (under the app layout, at /orders): the list, a new draft, and one order. */
export const ORDERS_ROUTES: Routes = [
  {
    path: '',
    canActivate: [permissionGuard(Permission.OrdersRead)],
    loadComponent: () =>
      import('./pages/order-list-page/order-list-page').then((m) => m.OrderListPage),
  },
  {
    path: 'new',
    canActivate: [permissionGuard(Permission.OrdersWrite)],
    loadComponent: () => import('./pages/order-page/order-page').then((m) => m.OrderPage),
  },
  {
    path: ':id',
    canActivate: [permissionGuard(Permission.OrdersRead)],
    loadComponent: () => import('./pages/order-page/order-page').then((m) => m.OrderPage),
  },
];

/** Customers (under the app layout, at /customers), for those with customers:read. */
export const CUSTOMERS_ROUTES: Routes = [
  {
    path: '',
    canActivate: [permissionGuard(Permission.CustomersRead)],
    loadComponent: () =>
      import('./pages/customer-list-page/customer-list-page').then((m) => m.CustomerListPage),
  },
];
