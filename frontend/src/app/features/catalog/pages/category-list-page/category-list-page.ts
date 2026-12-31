import type { TemplateRef } from '@angular/core';
import {
  ChangeDetectionStrategy,
  Component,
  booleanAttribute,
  computed,
  inject,
  input,
  linkedSignal,
  viewChild,
  signal,
} from '@angular/core';
import type { HttpErrorResponse } from '@angular/common/http';
import { rxResource } from '@angular/core/rxjs-interop';
import { ActivatedRoute, Router } from '@angular/router';
import { NgIcon, provideIcons } from '@ng-icons/core';
import {
  lucideEllipsis,
  lucidePencil,
  lucidePlus,
  lucideRotateCcw,
  lucideTrash2,
} from '@ng-icons/lucide';
import { toast } from '@spartan-ng/brain/sonner';
import type { HlmAlertDialog } from '@spartan-ng/helm/alert-dialog';
import { HlmAlertDialogImports } from '@spartan-ng/helm/alert-dialog';
import { HlmBadge } from '@spartan-ng/helm/badge';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmDropdownMenuImports } from '@spartan-ng/helm/dropdown-menu';
import { HlmCheckbox } from '@spartan-ng/helm/checkbox';
import { HlmFieldImports } from '@spartan-ng/helm/field';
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
import { isDeleted } from '../../../../shared/types/deletable';
import { CategoryFormDialog } from '../../components/category-form-dialog/category-form-dialog';
import { CategoriesService } from '../../services/categories-service';
import type { Category } from '../../types/catalog-model';

const column = createColumnHelper<DataTableFeatures, Category>();

const SortFieldsByColumn: SortFields = { name: 'name' };

/**
 * The categories. Reaching it requires categories:read; creating, editing and deleting require
 * categories:write, restoring categories:restore. A deleted category is kept (soft delete):
 * `?deleted=true` lists the deleted ones. The table's state lives in the URL.
 */
@Component({
  selector: 'app-category-list-page',
  imports: [
    NgIcon,
    HlmAlertDialogImports,
    HlmBadge,
    HlmButton,
    HlmDropdownMenuImports,
    HlmCheckbox,
    HlmFieldImports,
    DataTable,
    CategoryFormDialog,
  ],
  providers: [
    provideIcons({ lucideEllipsis, lucidePencil, lucidePlus, lucideRotateCcw, lucideTrash2 }),
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './category-list-page.html',
})
export class CategoryListPage {
  private readonly categoriesService = inject(CategoriesService);
  private readonly currentUser = inject(CurrentUserService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);

  readonly page = input(1, { transform: toPage });
  readonly size = input(toPageSize(undefined), { transform: toPageSize });
  readonly sort = input<string | undefined>();
  readonly q = input('', { transform: toSearch });
  /** `?deleted=true`: the deleted categories instead of the others. */
  readonly deleted = input(false, { transform: booleanAttribute });

  private readonly tableQuery = injectTableQuery(
    { page: this.page, size: this.size, sort: this.sort, q: this.q },
    SortFieldsByColumn,
    [{ id: 'name', desc: false }],
  );

  protected readonly categories = rxResource({
    params: () => ({ query: this.tableQuery.query(), deleted: this.deleted() }),
    stream: ({ params }) => this.categoriesService.list(params.query, params.deleted),
  });

  private readonly rows = computed(() =>
    this.categories.hasValue() ? this.categories.value().items : [],
  );
  private readonly totalCount = linkedSignal<number | undefined, number>({
    source: () =>
      this.categories.hasValue() ? this.categories.value()._meta.totalCount : undefined,
    computation: (total, previous) => total ?? previous?.value ?? 0,
  });
  protected readonly loadError = computed(() => {
    const error = this.categories.error();
    return error === undefined ? null : problemMessage(error, 'Could not load categories.');
  });

  protected readonly canWrite = computed(() =>
    this.currentUser.hasPermission(Permission.CategoriesWrite),
  );
  protected readonly canRestore = computed(() =>
    this.currentUser.hasPermission(Permission.CategoriesRestore),
  );
  protected readonly isDeleted = isDeleted;
  /** Why the last delete or restore failed. */
  protected readonly actionError = signal<string | null>(null);
  /** The category the delete confirmation is about. */
  protected readonly deleting = signal<Category | null>(null);
  private readonly deleteDialog = viewChild.required<HlmAlertDialog>('deleteDialog');
  private readonly formDialog = viewChild.required(CategoryFormDialog);
  private readonly actionsCell = viewChild.required<TemplateRef<unknown>>('actionsCell');
  private readonly actionsHeader = viewChild.required<TemplateRef<unknown>>('actionsHeader');

  private readonly readColumns = column.columns([
    column.accessor('name', { header: 'Name', sortFn: 'text', enableHiding: false }),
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
    columns: this.canWrite() || this.canRestore() ? this.writeColumns : this.readColumns,
    data: this.rows(),
    getRowId: (category) => String(category.id),
    rowCount: this.totalCount(),
    ...this.tableQuery.tableOptions(),
  }));

  create(): void {
    this.formDialog().openToCreate();
  }

  edit(category: Category): void {
    this.formDialog().openToEdit(category);
  }

  reload(): void {
    this.categories.reload();
  }

  confirmDelete(category: Category): void {
    this.deleting.set(category);
    this.deleteDialog().open();
  }

  deleteCategory(close: () => void): void {
    const category = this.deleting();
    if (category === null) {
      return;
    }
    this.actionError.set(null);
    this.categoriesService.delete(category.id).subscribe({
      next: () => {
        close();
        toast.success(`Deleted ${category.name}`);
        this.reload();
      },
      error: (error: HttpErrorResponse) => {
        close();
        this.actionError.set(problemMessage(error, `Could not delete ${category.name}.`));
      },
    });
  }

  restore(category: Category): void {
    this.actionError.set(null);
    this.categoriesService.restore(category.id).subscribe({
      next: () => {
        toast.success(`Restored ${category.name}`);
        this.reload();
      },
      error: (error: HttpErrorResponse) => {
        this.actionError.set(problemMessage(error, `Could not restore ${category.name}.`));
      },
    });
  }

  showDeleted(deleted: boolean): void {
    void this.router.navigate([], {
      relativeTo: this.route,
      queryParams: { deleted: deleted ? 'true' : null, page: null },
      queryParamsHandling: 'merge',
    });
  }
}
