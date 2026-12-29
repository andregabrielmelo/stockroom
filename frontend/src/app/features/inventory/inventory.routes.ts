import type { Routes } from '@angular/router';
import { Permission } from '../../core/enums/permissions';
import { permissionGuard } from '../../core/router/permission-guard';

/** The stock ledger (under the app layout, at /stock), for those with stock:read. */
export const INVENTORY_ROUTES: Routes = [
  {
    path: '',
    canActivate: [permissionGuard(Permission.StockRead)],
    loadComponent: () =>
      import('./pages/stock-movement-list-page/stock-movement-list-page').then(
        (m) => m.StockMovementListPage,
      ),
  },
];
