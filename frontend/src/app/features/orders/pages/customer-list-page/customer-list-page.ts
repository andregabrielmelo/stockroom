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
import { CustomerFormDialog } from '../../components/customer-form-dialog/customer-form-dialog';
import { CustomersService } from '../../services/customers-service';
import type { Customer } from '../../types/orders-model';

const column = createColumnHelper<DataTableFeatures, Customer>();

const SortFieldsByColumn: SortFields = { name: 'name', email: 'email' };

/**
 * The customers. Reaching it requires customers:read; creating, editing and deleting require
 * customers:write, restoring customers:restore. A deleted customer is kept (soft delete):
 * `?deleted=true` lists the deleted ones. The table's state lives in the URL.
 */
@Component({
  selector: 'app-customer-list-page',
  imports: [
    NgIcon,
    HlmAlertDialogImports,
    HlmBadge,
    HlmButton,
    HlmDropdownMenuImports,
    HlmCheckbox,
    HlmFieldImports,
    DataTable,
    CustomerFormDialog,
  ],
  providers: [
    provideIcons({ lucideEllipsis, lucidePencil, lucidePlus, lucideRotateCcw, lucideTrash2 }),
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './customer-list-page.html',
})
export class CustomerListPage {
  private readonly customersService = inject(CustomersService);
  private readonly currentUser = inject(CurrentUserService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);

  readonly page = input(1, { transform: toPage });
  readonly size = input(toPageSize(undefined), { transform: toPageSize });
  readonly sort = input<string | undefined>();
  readonly q = input('', { transform: toSearch });
  /** `?deleted=true`: the deleted customers instead of the others. */
  readonly deleted = input(false, { transform: booleanAttribute });

  private readonly tableQuery = injectTableQuery(
    { page: this.page, size: this.size, sort: this.sort, q: this.q },
    SortFieldsByColumn,
    [{ id: 'name', desc: false }],
  );

  protected readonly customers = rxResource({
    params: () => ({ query: this.tableQuery.query(), deleted: this.deleted() }),
    stream: ({ params }) => this.customersService.list(params.query, params.deleted),
  });

  private readonly rows = computed(() =>
    this.customers.hasValue() ? this.customers.value().items : [],
  );
  private readonly totalCount = linkedSignal<number | undefined, number>({
    source: () => (this.customers.hasValue() ? this.customers.value()._meta.totalCount : undefined),
    computation: (total, previous) => total ?? previous?.value ?? 0,
  });
  protected readonly loadError = computed(() => {
    const error = this.customers.error();
    return error === undefined ? null : problemMessage(error, 'Could not load customers.');
  });

  protected readonly canWrite = computed(() =>
    this.currentUser.hasPermission(Permission.CustomersWrite),
  );
  protected readonly canRestore = computed(() =>
    this.currentUser.hasPermission(Permission.CustomersRestore),
  );
  protected readonly isDeleted = isDeleted;
  /** Why the last delete or restore failed. */
  protected readonly actionError = signal<string | null>(null);
  /** The customer the delete confirmation is about. */
  protected readonly deleting = signal<Customer | null>(null);
  private readonly deleteDialog = viewChild.required<HlmAlertDialog>('deleteDialog');
  private readonly formDialog = viewChild.required(CustomerFormDialog);
  private readonly actionsCell = viewChild.required<TemplateRef<unknown>>('actionsCell');
  private readonly actionsHeader = viewChild.required<TemplateRef<unknown>>('actionsHeader');

  private readonly readColumns = column.columns([
    column.accessor('name', { header: 'Name', sortFn: 'text', enableHiding: false }),
    column.accessor((customer) => customer.email ?? '', {
      id: 'email',
      header: 'Email',
      sortFn: 'text',
    }),
    column.accessor((customer) => customer.document ?? '', {
      id: 'document',
      header: 'Tax number',
      enableSorting: false,
    }),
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
    getRowId: (customer) => String(customer.id),
    rowCount: this.totalCount(),
    ...this.tableQuery.tableOptions(),
  }));

  create(): void {
    this.formDialog().openToCreate();
  }

  edit(customer: Customer): void {
    this.formDialog().openToEdit(customer);
  }

  reload(): void {
    this.customers.reload();
  }

  confirmDelete(customer: Customer): void {
    this.deleting.set(customer);
    this.deleteDialog().open();
  }

  deleteCustomer(close: () => void): void {
    const customer = this.deleting();
    if (customer === null) {
      return;
    }
    this.actionError.set(null);
    this.customersService.delete(customer.id).subscribe({
      next: () => {
        close();
        toast.success(`Deleted ${customer.name}`);
        this.reload();
      },
      error: (error: HttpErrorResponse) => {
        close();
        this.actionError.set(problemMessage(error, `Could not delete ${customer.name}.`));
      },
    });
  }

  restore(customer: Customer): void {
    this.actionError.set(null);
    this.customersService.restore(customer.id).subscribe({
      next: () => {
        toast.success(`Restored ${customer.name}`);
        this.reload();
      },
      error: (error: HttpErrorResponse) => {
        this.actionError.set(problemMessage(error, `Could not restore ${customer.name}.`));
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
