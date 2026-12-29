import type { Routes } from '@angular/router';
import { Permission } from '../../core/enums/permissions';
import { permissionGuard } from '../../core/router/permission-guard';

/** Products (under the app layout, at /products), for those with products:read. */
export const PRODUCTS_ROUTES: Routes = [
  {
    path: '',
    canActivate: [permissionGuard(Permission.ProductsRead)],
    loadComponent: () =>
      import('./pages/product-list-page/product-list-page').then((m) => m.ProductListPage),
  },
];

/** Categories (under the app layout, at /categories), for those with categories:read. */
export const CATEGORIES_ROUTES: Routes = [
  {
    path: '',
    canActivate: [permissionGuard(Permission.CategoriesRead)],
    loadComponent: () =>
      import('./pages/category-list-page/category-list-page').then((m) => m.CategoryListPage),
  },
];
