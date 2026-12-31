import {
  ChangeDetectionStrategy,
  Component,
  computed,
  inject,
  input,
  linkedSignal,
  numberAttribute,
  signal,
} from '@angular/core';
import { HttpErrorResponse, HttpStatusCode } from '@angular/common/http';
import { rxResource } from '@angular/core/rxjs-interop';
import { FormField, type ReadonlyFieldTree, form, max, min, submit } from '@angular/forms/signals';
import { Router, RouterLink } from '@angular/router';
import { NgIcon, provideIcons } from '@ng-icons/core';
import { lucideArrowLeft, lucidePlus, lucideTrash2 } from '@ng-icons/lucide';
import { toast } from '@spartan-ng/brain/sonner';
import { HlmAlertDialogImports } from '@spartan-ng/helm/alert-dialog';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmFieldImports } from '@spartan-ng/helm/field';
import { HlmInput } from '@spartan-ng/helm/input';
import { HlmSelectImports, selectLabels } from '@spartan-ng/helm/select';
import { HlmTableImports } from '@spartan-ng/helm/table';
import { type Observable, firstValueFrom, of } from 'rxjs';
import { Permission } from '../../../../core/enums/permissions';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { problemMessage, readProblem } from '../../../../core/types/problem';
import { FieldErrors } from '../../../../shared/components/field-errors/field-errors';
import { MoneyPipe, formatMoney } from '../../../../shared/pipes/money';
import { fieldErrorsFrom } from '../../../../shared/validators/server-errors';
import { OrderStatusBadge } from '../../components/order-status-badge/order-status-badge';
import { CustomersService } from '../../services/customers-service';
import { OrdersService } from '../../services/orders-service';
import type {
  Customer,
  Order,
  OrderLine,
  OrderLineRequest,
  OrderProduct,
  OrderTransition,
} from '../../types/orders-model';

interface DraftForm {
  /** 0 until a customer is chosen. */
  customer_id: number;
}

const MAX_LINES = 50;
const MAX_QUANTITY = 1_000_000;

const WHEN = new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'short' });

const DONE: Record<OrderTransition, string> = {
  confirm: 'confirmed: its stock is reserved',
  ship: 'shipped',
  cancel: 'cancelled',
};

/** A line as the add row starts: no product yet. */
const NEW_LINE: OrderLineRequest = { product_id: 0, quantity: 1 };

/** `/orders/:id` as an order id; undefined for `/orders/new`. */
function toOrderId(value: unknown): number | undefined {
  const id = numberAttribute(value, 0);
  return Number.isInteger(id) && id > 0 ? id : undefined;
}

/** A price times a quantity, in cents, so sums stay exact. */
function cents(price: string, quantity: number): number {
  return Math.round(Number(price) * 100) * quantity;
}

/**
 * One order: a new draft (`/orders/new`) or an existing order (`/orders/42`). A new draft is its
 * customer; once saved, its lines are added, changed and removed one at a time, at the products'
 * current prices, then it is confirmed, which reserves its stock. A confirmed order can be shipped
 * or cancelled; shipped and cancelled ones are read-only. If the order changed elsewhere, the page
 * says so and reloads.
 */
@Component({
  selector: 'app-order-page',
  imports: [
    FormField,
    FieldErrors,
    NgIcon,
    RouterLink,
    HlmAlertDialogImports,
    HlmButton,
    HlmFieldImports,
    HlmInput,
    HlmSelectImports,
    HlmTableImports,
    MoneyPipe,
    OrderStatusBadge,
  ],
  providers: [provideIcons({ lucideArrowLeft, lucidePlus, lucideTrash2 })],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './order-page.html',
})
export class OrderPage {
  private readonly ordersService = inject(OrdersService);
  private readonly customersService = inject(CustomersService);
  private readonly currentUser = inject(CurrentUserService);
  private readonly router = inject(Router);

  /** The `:id` route parameter; absent on /orders/new. */
  readonly id = input(undefined, { transform: toOrderId });

  private readonly loaded = rxResource({
    params: () => ({ id: this.id() }),
    stream: ({ params }): Observable<Order | null> =>
      params.id === undefined ? of(null) : this.ordersService.get(params.id),
  });
  /** The order as last loaded or changed; null for a new one. */
  protected readonly order = linkedSignal(() =>
    this.loaded.hasValue() ? this.loaded.value() : null,
  );
  protected readonly lines = computed<OrderLine[]>(() => this.order()?.lines ?? []);
  protected readonly loadError = computed(() => {
    const error = this.loaded.error();
    return error === undefined ? null : problemMessage(error, 'Could not load the order.');
  });

  private readonly customerOptions = rxResource({ stream: () => this.customersService.active() });
  private readonly productOptions = rxResource({ stream: () => this.ordersService.products() });
  /** The active customers, and the order's own if it was deleted since. */
  protected readonly customers = computed<Customer[]>(() => {
    const active = this.customerOptions.hasValue() ? this.customerOptions.value().items : [];
    const own = this.order()?.customer;
    return own === undefined || active.some((customer) => customer.id === own.id)
      ? active
      : [...active, own];
  });
  /** The active products, and the order's own that were deleted since. */
  protected readonly products = computed<OrderProduct[]>(() => {
    const active = this.productOptions.hasValue() ? this.productOptions.value().items : [];
    const own = this.lines().flatMap((line) =>
      line.product === undefined || active.some((product) => product.id === line.product_id)
        ? []
        : [line.product],
    );
    return [...active, ...own];
  });
  /** The active products not on the order yet: each product goes on one line. */
  protected readonly addable = computed<OrderProduct[]>(() => {
    const active = this.productOptions.hasValue() ? this.productOptions.value().items : [];
    return active.filter((product) => !this.lines().some((line) => line.product_id === product.id));
  });
  protected readonly customerLabel = computed(() =>
    selectLabels(
      this.customers(),
      (customer) => customer.id,
      (customer) => customer.name,
    ),
  );
  protected readonly productLabel = computed(() =>
    selectLabels(
      this.products(),
      (product) => product.id,
      (product) => this.optionLabel(product),
    ),
  );

  protected readonly isNew = computed(() => this.id() === undefined);
  protected readonly canWrite = computed(() =>
    this.currentUser.hasPermission(Permission.OrdersWrite),
  );
  protected readonly editable = computed(
    () => this.canWrite() && (this.isNew() || this.order()?.status === 'draft'),
  );

  protected readonly model = linkedSignal<DraftForm>(() => ({
    customer_id: this.order()?.customer_id ?? 0,
  }));
  protected readonly form = form(this.model, (path) => {
    min(path.customer_id, 1, { message: 'Choose a customer.' });
  });
  /** The customer was changed and not saved. */
  protected readonly changed = computed(
    () => this.model().customer_id !== (this.order()?.customer_id ?? 0),
  );

  protected readonly newLine = signal<OrderLineRequest>({ ...NEW_LINE });
  protected readonly lineForm = form(this.newLine, (path) => {
    min(path.product_id, 1, { message: 'Choose a product.' });
    min(path.quantity, 1, { message: 'Order at least 1.' });
    max(path.quantity, MAX_QUANTITY, { message: `Order at most ${MAX_QUANTITY}.` });
  });

  /** What a draft would cost now; a confirmed order's frozen total. */
  protected readonly total = computed(() => {
    const order = this.order();
    if (order !== null && order.status !== 'draft') {
      return formatMoney(order.total);
    }
    const sum = this.lines().reduce(
      (total, line) => total + cents(this.priceOf(line.product_id) ?? '0', line.quantity),
      0,
    );
    return formatMoney((sum / 100).toFixed(2));
  });

  protected readonly error = signal<string | null>(null);
  /** Why a line or the lines were refused: a product missing, a bad quantity, not enough stock. */
  protected readonly lineErrors = signal<string[]>([]);
  protected readonly busy = signal(false);
  protected readonly maxLines = MAX_LINES;

  protected readonly dates = computed(() => {
    const order = this.order();
    if (order === null) {
      return [];
    }
    return [
      { label: 'Created', at: order.created_at },
      { label: 'Confirmed', at: order.confirmed_at },
      { label: 'Shipped', at: order.shipped_at },
      { label: 'Cancelled', at: order.cancelled_at },
    ].flatMap(({ label, at }) => (at === null ? [] : [{ label, at: WHEN.format(new Date(at)) }]));
  });

  protected optionLabel(product: OrderProduct): string {
    return `${product.sku} · ${product.name} (${String(product.available)} available)`;
  }

  protected productFor(id: number): OrderProduct | undefined {
    return this.products().find((product) => product.id === id);
  }

  /** A draft line's price is the product's current one; a confirmed line's is frozen. */
  protected priceOf(productId: number): string | undefined {
    const order = this.order();
    if (order !== null && order.status !== 'draft') {
      return order.lines?.find((line) => line.product_id === productId)?.unit_price;
    }
    return this.productFor(productId)?.unit_price;
  }

  protected subtotal(productId: number, quantity: number): string {
    const price = this.priceOf(productId);
    return price === undefined ? '' : formatMoney((cents(price, quantity) / 100).toFixed(2));
  }

  protected chooseCustomer(id: unknown): void {
    this.form.customer_id().value.set(typeof id === 'number' ? id : 0);
  }

  protected chooseProduct(id: unknown): void {
    this.lineForm.product_id().value.set(typeof id === 'number' ? id : 0);
  }

  /** Creates the draft, or saves its new customer. */
  protected save(): Promise<boolean> {
    return submit(this.form, async () => {
      const { customer_id } = this.model();
      const order = this.order();
      this.clearErrors();
      try {
        if (order === null) {
          const created = await firstValueFrom(this.ordersService.create({ customer_id }));
          toast.success(`Draft #${created.id} saved`);
          await this.router.navigate(['/orders', created.id], { replaceUrl: true });
        } else {
          const updated = await firstValueFrom(
            this.ordersService.update(order.id, { customer_id, version: order.version }),
          );
          this.order.set(updated);
          toast.success(`Draft #${updated.id} saved`);
        }
        return undefined;
      } catch (error) {
        return this.refused(error, 'Could not save the draft.', {
          customer_id: this.form.customer_id,
        });
      }
    });
  }

  protected addLine(): Promise<boolean> {
    return submit(this.lineForm, async () => {
      const order = this.order();
      if (order === null) {
        return undefined;
      }
      this.clearErrors();
      try {
        await firstValueFrom(this.ordersService.addLine(order.id, this.newLine()));
        this.newLine.set({ ...NEW_LINE });
        this.loaded.reload();
        return undefined;
      } catch (error) {
        return this.refused(error, 'Could not add the line.', {
          product_id: this.lineForm.product_id,
          quantity: this.lineForm.quantity,
        });
      }
    });
  }

  protected changeQuantity(line: OrderLine, quantity: number): Promise<void> {
    return this.changeLine((orderId) =>
      this.ordersService.updateLine(orderId, line.id, { quantity }),
    );
  }

  protected removeLine(line: OrderLine): Promise<void> {
    return this.changeLine((orderId) => this.ordersService.removeLine(orderId, line.id));
  }

  protected async transition(transition: OrderTransition, close?: () => void): Promise<void> {
    const order = this.order();
    if (order === null || this.busy()) {
      return;
    }
    this.busy.set(true);
    this.clearErrors();
    try {
      const changed = await firstValueFrom(
        this.ordersService.transition(order.id, transition, order.version),
      );
      this.order.set(changed);
      toast.success(`Order #${changed.id} ${DONE[transition]}`);
    } catch (error) {
      this.refused(error, `Could not ${transition} the order.`);
    } finally {
      this.busy.set(false);
      close?.();
    }
  }

  /** Writes one line, then reloads the order: its total and version changed. */
  private async changeLine(request: (orderId: number) => Observable<unknown>): Promise<void> {
    const order = this.order();
    if (order === null || this.busy()) {
      return;
    }
    this.busy.set(true);
    this.clearErrors();
    try {
      await firstValueFrom(request(order.id));
      this.loaded.reload();
    } catch (error) {
      this.refused(error, 'Could not change the line.');
    } finally {
      this.busy.set(false);
    }
  }

  private clearErrors(): void {
    this.error.set(null);
    this.lineErrors.set([]);
  }

  /**
   * Says why a change was refused. A conflict (409), or a status that no longer allows it (a 422
   * on `status`), reloads the order as it is now. Errors on `fields` go under them; the other
   * line errors are listed above the lines.
   */
  private refused(
    error: unknown,
    fallback: string,
    fields: Partial<Record<string, ReadonlyFieldTree<unknown>>> = {},
  ) {
    if (!(error instanceof HttpErrorResponse)) {
      throw error;
    }
    const problem = readProblem(error);
    const statusError = (problem.errors['status'] ?? []).at(0);
    if (error.status === HttpStatusCode.Conflict.valueOf() || statusError !== undefined) {
      this.error.set(
        statusError ?? problemMessage(error, 'This order changed elsewhere. It has been reloaded.'),
      );
      this.loaded.reload();
      return undefined;
    }
    this.lineErrors.set(
      ['lines', 'product_id', 'quantity']
        .filter((name) => fields[name] === undefined)
        .flatMap((name) => problem.errors[name] ?? []),
    );
    const fieldErrors = fieldErrorsFrom(error, fields);
    if (fieldErrors.length === 0 && this.lineErrors().length === 0) {
      this.error.set(problemMessage(error, fallback));
    }
    return fieldErrors;
  }
}
