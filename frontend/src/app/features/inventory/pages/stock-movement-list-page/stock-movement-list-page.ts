import type { TemplateRef } from '@angular/core';
import {
  ChangeDetectionStrategy,
  Component,
  computed,
  inject,
  input,
  linkedSignal,
  numberAttribute,
  viewChild,
} from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { ActivatedRoute, Router } from '@angular/router';
import { NgIcon, provideIcons } from '@ng-icons/core';
import { lucidePackagePlus, lucideSlidersHorizontal } from '@ng-icons/lucide';
import { HlmBadge } from '@spartan-ng/helm/badge';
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
import {
  StockMovementDialog,
  type StockMovementKind,
} from '../../components/stock-movement-dialog/stock-movement-dialog';
import { StockService } from '../../services/stock-service';
import type { StockMovement, StockMovementType } from '../../types/inventory-model';

const column = createColumnHelper<DataTableFeatures, StockMovement>();

// Ids grow with time: sorting by id is sorting by when, with no ties.
const SortFieldsByColumn: SortFields = { created_at: 'id', quantity_delta: 'quantity_delta' };

/**
 * The type filter's "All types" value. Not `''`: the select shows an empty value as its
 * placeholder, not as an option's label. `toType` reads it as no type.
 */
const ALL = 'all';

const TYPES: readonly { value: StockMovementType; label: string }[] = [
  { value: 'receipt', label: 'Receipt' },
  { value: 'shipment', label: 'Shipment' },
  { value: 'adjustment', label: 'Adjustment' },
];

const WHEN = new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'short' });

/** `?product=` as a product id, or undefined for every product. */
function toProductId(value: unknown): number | undefined {
  const id = numberAttribute(value, 0);
  return Number.isInteger(id) && id > 0 ? id : undefined;
}

/** `?type=` as a movement type, or undefined for every type. */
function toType(value: unknown): StockMovementType | undefined {
  return TYPES.find((type) => type.value === value)?.value;
}

/** "+20", "−3": a movement's change, signed. */
export function signed(delta: number): string {
  return delta > 0 ? `+${delta}` : `−${Math.abs(delta)}`;
}

/**
 * The stock ledger: every receipt, shipment and adjustment, newest first, and why. Reaching it
 * requires stock:read; receiving and adjusting require stock:write. The table and its filters
 * live in the URL (`/stock?product=7&type=adjustment`), so a product's history can be linked.
 */
@Component({
  selector: 'app-stock-movement-list-page',
  imports: [NgIcon, HlmBadge, HlmButton, HlmSelectImports, DataTable, StockMovementDialog],
  providers: [provideIcons({ lucidePackagePlus, lucideSlidersHorizontal })],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './stock-movement-list-page.html',
})
export class StockMovementListPage {
  private readonly stockService = inject(StockService);
  private readonly currentUser = inject(CurrentUserService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);

  readonly page = input(1, { transform: toPage });
  readonly size = input(toPageSize(undefined), { transform: toPageSize });
  readonly sort = input<string | undefined>();
  readonly q = input('', { transform: toSearch });
  /** `?product=7`: one product's history. */
  readonly product = input(undefined, { transform: toProductId });
  /** `?type=receipt`: one kind of movement. */
  readonly type = input(undefined, { transform: toType });

  protected readonly all = ALL;
  protected readonly types = TYPES;
  protected readonly typeLabel = selectLabels(
    [{ value: ALL, label: 'All types' }, ...TYPES],
    (type) => type.value,
    (type) => type.label,
  );

  private readonly tableQuery = injectTableQuery(
    { page: this.page, size: this.size, sort: this.sort, q: this.q },
    SortFieldsByColumn,
    [{ id: 'created_at', desc: true }],
  );

  protected readonly movements = rxResource({
    params: () => ({
      query: this.tableQuery.query(),
      filters: { productId: this.product(), type: this.type() },
    }),
    stream: ({ params }) => this.stockService.list(params.query, params.filters),
  });
  /** The products to filter by. */
  private readonly productOptions = rxResource({ stream: () => this.stockService.products() });
  protected readonly products = computed(() =>
    this.productOptions.hasValue() ? this.productOptions.value().items : [],
  );
  protected readonly productLabel = computed(() =>
    selectLabels(
      [
        { id: 0, label: 'All products' },
        ...this.products().map((product) => ({
          id: product.id,
          label: `${product.sku} · ${product.name}`,
        })),
      ],
      (option) => option.id,
      (option) => option.label,
    ),
  );

  private readonly rows = computed(() =>
    this.movements.hasValue() ? this.movements.value().items : [],
  );
  private readonly totalCount = linkedSignal<number | undefined, number>({
    source: () => (this.movements.hasValue() ? this.movements.value()._meta.totalCount : undefined),
    computation: (total, previous) => total ?? previous?.value ?? 0,
  });
  protected readonly loadError = computed(() => {
    const error = this.movements.error();
    return error === undefined ? null : problemMessage(error, 'Could not load the stock ledger.');
  });

  protected readonly canWrite = computed(() =>
    this.currentUser.hasPermission(Permission.StockWrite),
  );
  private readonly dialog = viewChild.required(StockMovementDialog);
  private readonly productCell = viewChild.required<TemplateRef<unknown>>('productCell');
  private readonly typeCell = viewChild.required<TemplateRef<unknown>>('typeCell');

  private readonly columns = column.columns([
    column.accessor('created_at', {
      header: 'When',
      sortFn: 'basic',
      cell: (context) => WHEN.format(new Date(context.getValue())),
    }),
    column.accessor((movement) => movement.product?.sku ?? '', {
      id: 'product',
      header: 'Product',
      enableSorting: false,
      enableHiding: false,
      cell: () => this.productCell(),
    }),
    column.accessor('type', { header: 'Type', enableSorting: false, cell: () => this.typeCell() }),
    column.accessor('quantity_delta', {
      header: 'Change',
      sortFn: 'basic',
      cell: (context) => signed(context.getValue()),
      meta: { align: 'end' },
    }),
    column.accessor(
      (movement) =>
        movement.reference_type === null
          ? (movement.note ?? '')
          : `${movement.reference_type} #${String(movement.reference_id)}`,
      { id: 'note', header: 'Note', enableSorting: false },
    ),
  ]);

  protected readonly table = injectTable(() => ({
    features: dataTableFeatures,
    columns: this.columns,
    data: this.rows(),
    getRowId: (movement) => String(movement.id),
    rowCount: this.totalCount(),
    ...this.tableQuery.tableOptions(),
  }));

  open(kind: StockMovementKind): void {
    this.dialog().open(kind, this.product());
  }

  recorded(): void {
    this.movements.reload();
    this.productOptions.reload();
  }

  filterProduct(id: unknown): void {
    this.filter({ product: typeof id === 'number' && id > 0 ? id : null });
  }

  filterType(type: unknown): void {
    this.filter({ type: toType(type) ?? null });
  }

  /** Changes a filter in the URL, back to the first page. */
  private filter(queryParams: Record<string, string | number | null>): void {
    void this.router.navigate([], {
      relativeTo: this.route,
      queryParams: { ...queryParams, page: null },
      queryParamsHandling: 'merge',
    });
  }
}
