import type { TemplateRef } from '@angular/core';
import {
  ChangeDetectionStrategy,
  Component,
  computed,
  inject,
  input,
  linkedSignal,
  viewChild,
} from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { NgIcon, provideIcons } from '@ng-icons/core';
import { lucidePlus } from '@ng-icons/lucide';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmSelectImports, selectLabels } from '@spartan-ng/helm/select';
import { createColumnHelper, injectTable } from '@tanstack/angular-table';
import { Permission } from '../../../../core/enums/permissions';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { problemMessage } from '../../../../core/types/problem';
import {
  DataTable,
  type DataTableFeatures,
  dataTableFeatures,
} from '../../../../shared/components/data-table/data-table';
import {
  type SortFields,
  injectTableQuery,
  toPage,
  toPageSize,
  toSearch,
} from '../../../../shared/components/data-table/table-query';
import { formatMoney } from '../../../../shared/pipes/money';
import { OrderStatusBadge } from '../../components/order-status-badge/order-status-badge';
import { OrdersService } from '../../services/orders-service';
import type { Order, OrderStatus } from '../../types/orders-model';

const column = createColumnHelper<DataTableFeatures, Order>();

// Ids grow with time: sorting by number is sorting by when.
const SortFieldsByColumn: SortFields = { id: 'id', total: 'total', updated_at: 'updated_at' };

/**
 * The filter's "All statuses" value. Not `''`: the select shows an empty value as its placeholder,
 * not as an option's label. `toStatus` reads it as no status.
 */
const ALL = 'all';

const STATUSES: readonly { value: OrderStatus; label: string }[] = [
  { value: 'draft', label: 'Draft' },
  { value: 'confirmed', label: 'Confirmed' },
  { value: 'shipped', label: 'Shipped' },
  { value: 'cancelled', label: 'Cancelled' },
];

const WHEN = new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'short' });

/** `?status=` as an order status, or undefined for every status. */
function toStatus(value: unknown): OrderStatus | undefined {
  return STATUSES.find((status) => status.value === value)?.value;
}

/**
 * The orders, newest first. Reaching it requires orders:read; starting one requires
 * orders:write. Each row opens the order. The table and the status filter live in the URL
 * (`/orders?status=confirmed&q=acme`); the search matches an order number or a customer.
 */
@Component({
  selector: 'app-order-list-page',
  imports: [NgIcon, HlmButton, HlmSelectImports, RouterLink, DataTable, OrderStatusBadge],
  providers: [provideIcons({ lucidePlus })],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './order-list-page.html',
})
export class OrderListPage {
  private readonly ordersService = inject(OrdersService);
  private readonly currentUser = inject(CurrentUserService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);

  readonly page = input(1, { transform: toPage });
  readonly size = input(toPageSize(undefined), { transform: toPageSize });
  readonly sort = input<string | undefined>();
  readonly q = input('', { transform: toSearch });
  /** `?status=confirmed`: orders in one status. */
  readonly status = input(undefined, { transform: toStatus });

  protected readonly all = ALL;
  protected readonly statuses = STATUSES;
  protected readonly statusLabel = selectLabels(
    [{ value: ALL, label: 'All statuses' }, ...STATUSES],
    (status) => status.value,
    (status) => status.label,
  );

  private readonly tableQuery = injectTableQuery(
    { page: this.page, size: this.size, sort: this.sort, q: this.q },
    SortFieldsByColumn,
    [{ id: 'id', desc: true }],
  );

  protected readonly orders = rxResource({
    params: () => ({ query: this.tableQuery.query(), filters: { status: this.status() } }),
    stream: ({ params }) => this.ordersService.list(params.query, params.filters),
  });

  private readonly rows = computed(() => (this.orders.hasValue() ? this.orders.value().items : []));
  private readonly totalCount = linkedSignal<number | undefined, number>({
    source: () => (this.orders.hasValue() ? this.orders.value()._meta.totalCount : undefined),
    computation: (total, previous) => total ?? previous?.value ?? 0,
  });
  protected readonly loadError = computed(() => {
    const error = this.orders.error();
    return error === undefined ? null : problemMessage(error, 'Could not load orders.');
  });

  protected readonly canWrite = computed(() =>
    this.currentUser.hasPermission(Permission.OrdersWrite),
  );
  private readonly numberCell = viewChild.required<TemplateRef<unknown>>('numberCell');
  private readonly statusCell = viewChild.required<TemplateRef<unknown>>('statusCell');

  private readonly columns = column.columns([
    column.accessor('id', {
      header: 'Order',
      sortFn: 'basic',
      enableHiding: false,
      cell: () => this.numberCell(),
    }),
    column.accessor((order) => order.customer?.name ?? '', {
      id: 'customer',
      header: 'Customer',
      enableSorting: false,
    }),
    column.accessor('status', {
      header: 'Status',
      enableSorting: false,
      cell: () => this.statusCell(),
    }),
    column.accessor('total', {
      header: 'Total',
      sortFn: 'basic',
      cell: (context) => formatMoney(context.getValue()),
      meta: { align: 'end' },
    }),
    column.accessor('updated_at', {
      header: 'Updated',
      sortFn: 'basic',
      cell: (context) => WHEN.format(new Date(context.getValue())),
    }),
  ]);

  protected readonly table = injectTable(() => ({
    features: dataTableFeatures,
    columns: this.columns,
    data: this.rows(),
    getRowId: (order) => String(order.id),
    rowCount: this.totalCount(),
    ...this.tableQuery.tableOptions(),
  }));

  filterStatus(status: unknown): void {
    void this.router.navigate([], {
      relativeTo: this.route,
      queryParams: { status: toStatus(status) ?? null, page: null },
      queryParamsHandling: 'merge',
    });
  }
}
