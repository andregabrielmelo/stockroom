import type { TemplateRef } from '@angular/core';
import {
  ChangeDetectionStrategy,
  Component,
  booleanAttribute,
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
import { lucidePencil, lucidePlus } from '@ng-icons/lucide';
import { HlmBadge } from '@spartan-ng/helm/badge';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmCheckbox } from '@spartan-ng/helm/checkbox';
import { HlmFieldImports } from '@spartan-ng/helm/field';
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
import { ProductFormDialog } from '../../components/product-form-dialog/product-form-dialog';
import { CategoriesService } from '../../services/categories-service';
import { ProductsService } from '../../services/products-service';
import type { Product } from '../../types/catalog-model';

const column = createColumnHelper<DataTableFeatures, Product>();

const SortFieldsByColumn: SortFields = {
  sku: 'sku',
  name: 'name',
  unit_price: 'unit_price',
  min_stock: 'min_stock',
};

/** `?category=` as a category id, or undefined for every category. */
function toCategoryId(value: unknown): number | undefined {
  const id = numberAttribute(value, 0);
  return Number.isInteger(id) && id > 0 ? id : undefined;
}

/**
 * The products, with their stock: on hand, reserved for confirmed orders, and available (what new
 * orders can take). Reaching it requires products:read; creating and editing require
 * products:write. The table and its filters live in the URL
 * (`/products?category=3&low=true&q=cable`).
 */
@Component({
  selector: 'app-product-list-page',
  imports: [
    NgIcon,
    HlmBadge,
    HlmButton,
    HlmCheckbox,
    HlmFieldImports,
    HlmSelectImports,
    DataTable,
    ProductFormDialog,
  ],
  providers: [provideIcons({ lucidePencil, lucidePlus })],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './product-list-page.html',
})
export class ProductListPage {
  private readonly productsService = inject(ProductsService);
  private readonly categoriesService = inject(CategoriesService);
  private readonly currentUser = inject(CurrentUserService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);

  readonly page = input(1, { transform: toPage });
  readonly size = input(toPageSize(undefined), { transform: toPageSize });
  readonly sort = input<string | undefined>();
  readonly q = input('', { transform: toSearch });
  /** `?category=3`: one category's products. */
  readonly category = input(undefined, { transform: toCategoryId });
  /** `?low=true`: only products under their minimum stock. */
  readonly low = input(false, { transform: booleanAttribute });
  /** `?archived=true`: the archived products instead of the active ones. */
  readonly archived = input(false, { transform: booleanAttribute });

  private readonly tableQuery = injectTableQuery(
    { page: this.page, size: this.size, sort: this.sort, q: this.q },
    SortFieldsByColumn,
    [{ id: 'name', desc: false }],
  );

  protected readonly products = rxResource({
    params: () => ({
      query: this.tableQuery.query(),
      filters: { categoryId: this.category(), lowStock: this.low(), archived: this.archived() },
    }),
    stream: ({ params }) => this.productsService.list(params.query, params.filters),
  });
  /** The categories to filter by. */
  private readonly categoryOptions = rxResource({
    stream: () => this.categoriesService.active(),
  });
  protected readonly categories = computed(() =>
    this.categoryOptions.hasValue() ? this.categoryOptions.value().items : [],
  );
  protected readonly categoryLabel = computed(() =>
    selectLabels(
      [{ id: 0, name: 'All categories' }, ...this.categories()],
      (category) => category.id,
      (category) => category.name,
    ),
  );

  private readonly rows = computed(() =>
    this.products.hasValue() ? this.products.value().items : [],
  );
  private readonly totalCount = linkedSignal<number | undefined, number>({
    source: () => (this.products.hasValue() ? this.products.value()._meta.totalCount : undefined),
    computation: (total, previous) => total ?? previous?.value ?? 0,
  });
  protected readonly loadError = computed(() => {
    const error = this.products.error();
    return error === undefined ? null : problemMessage(error, 'Could not load products.');
  });

  protected readonly canWrite = computed(() =>
    this.currentUser.hasPermission(Permission.ProductsWrite),
  );
  private readonly formDialog = viewChild.required(ProductFormDialog);
  private readonly stockCell = viewChild.required<TemplateRef<unknown>>('stockCell');
  private readonly actionsCell = viewChild.required<TemplateRef<unknown>>('actionsCell');
  private readonly actionsHeader = viewChild.required<TemplateRef<unknown>>('actionsHeader');

  private readonly readColumns = column.columns([
    column.accessor('sku', { header: 'SKU', sortFn: 'text' }),
    column.accessor('name', { header: 'Name', sortFn: 'text', enableHiding: false }),
    column.accessor((product) => product.category?.name ?? '', {
      id: 'category',
      header: 'Category',
      enableSorting: false,
    }),
    column.accessor('unit_price', {
      header: 'Price',
      sortFn: 'basic',
      cell: (context) => formatMoney(context.getValue()),
      meta: { align: 'end' },
    }),
    column.accessor('available', {
      header: 'Available',
      enableSorting: false,
      cell: () => this.stockCell(),
      meta: { align: 'end' },
    }),
    column.accessor('min_stock', { header: 'Min.', sortFn: 'basic', meta: { align: 'end' } }),
  ]);
  private readonly writeColumns = column.columns([
    ...this.readColumns,
    column.display({
      id: 'actions',
      header: () => this.actionsHeader(),
      cell: () => this.actionsCell(),
      enableHiding: false,
      enableSorting: false,
    }),
  ]);

  protected readonly table = injectTable(() => ({
    features: dataTableFeatures,
    columns: this.canWrite() ? this.writeColumns : this.readColumns,
    data: this.rows(),
    getRowId: (product) => String(product.id),
    rowCount: this.totalCount(),
    ...this.tableQuery.tableOptions(),
  }));

  create(): void {
    this.formDialog().openToCreate();
  }

  edit(product: Product): void {
    this.formDialog().openToEdit(product);
  }

  reload(): void {
    this.products.reload();
  }

  filterCategory(id: unknown): void {
    this.filter({ category: typeof id === 'number' && id > 0 ? id : null });
  }

  showLowStock(low: boolean): void {
    this.filter({ low: low ? 'true' : null });
  }

  showArchived(archived: boolean): void {
    this.filter({ archived: archived ? 'true' : null });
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
