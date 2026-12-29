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
import { FormField, applyEach, form, max, min, submit } from '@angular/forms/signals';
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
  OrderLineRequest,
  OrderProduct,
  OrderTransition,
} from '../../types/orders-model';

interface DraftForm {
  /** 0 until a customer is chosen. */
  customer_id: number;
  /** product_id is 0 until a product is chosen. */
  lines: OrderLineRequest[];
}

const MAX_LINES = 50;
const MAX_QUANTITY = 1_000_000;

const WHEN = new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'short' });

const DONE: Record<OrderTransition, string> = {
  confirm: 'confirmed: its stock is reserved',
  ship: 'shipped',
  cancel: 'cancelled',
};

/** `/orders/:id` as an order id; undefined for `/orders/new`. */
function toOrderId(value: unknown): number | undefined {
  const id = numberAttribute(value, 0);
  return Number.isInteger(id) && id > 0 ? id : undefined;
}

function toDraft(order: Order | null | undefined): DraftForm {
  return {
    customer_id: order?.customer_id ?? 0,
    lines: (order?.lines ?? []).map(({ product_id, quantity }) => ({ product_id, quantity })),
  };
}

/** A price times a quantity, in cents, so sums stay exact. */
function cents(price: string, quantity: number): number {
  return Math.round(Number(price) * 100) * quantity;
}

/**
 * One order: a new draft (`/orders/new`) or an existing order (`/orders/42`). A draft's customer
 * and lines are edited here, at the products' current prices, then confirmed, which reserves its
 * stock. A confirmed order can be shipped or cancelled; shipped and cancelled ones are read-only.
 * Every change sends the order's version: if it changed elsewhere, the page says so and reloads.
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
  protected readonly loadError = computed(() => {
    const error = this.loaded.error();
    return error === undefined ? null : problemMessage(error, 'Could not load the order.');
  });

  private readonly customerOptions = rxResource({ stream: () => this.customersService.active() });
  private readonly productOptions = rxResource({ stream: () => this.ordersService.products() });
  /** The active customers, and the order's own if it was archived since. */
  protected readonly customers = computed<Customer[]>(() => {
    const active = this.customerOptions.hasValue() ? this.customerOptions.value().items : [];
    const own = this.order()?.customer;
    return own === undefined || active.some((customer) => customer.id === own.id)
      ? active
      : [...active, own];
  });
  /** The active products, and the order's own that were archived since. */
  protected readonly products = computed<OrderProduct[]>(() => {
    const active = this.productOptions.hasValue() ? this.productOptions.value().items : [];
    const own = (this.order()?.lines ?? []).flatMap((line) =>
      line.product === undefined || active.some((product) => product.id === line.product_id)
        ? []
        : [line.product],
    );
    return [...active, ...own];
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

  protected readonly model = linkedSignal<DraftForm>(() => toDraft(this.order()));
  protected readonly form = form(this.model, (path) => {
    min(path.customer_id, 1, { message: 'Choose a customer.' });
    applyEach(path.lines, (line) => {
      min(line.product_id, 1, { message: 'Choose a product.' });
      min(line.quantity, 1, { message: 'Order at least 1.' });
      max(line.quantity, MAX_QUANTITY, { message: `Order at most ${MAX_QUANTITY}.` });
    });
  });
  /** The draft has changes that aren't saved. */
  protected readonly changed = computed(
    () => JSON.stringify(this.model()) !== JSON.stringify(toDraft(this.order())),
  );

  /** What a draft would cost now; a confirmed order's frozen total. */
  protected readonly total = computed(() => {
    const order = this.order();
    if (order !== null && order.status !== 'draft') {
      return formatMoney(order.total);
    }
    const sum = this.model().lines.reduce(
      (total, line) => total + cents(this.priceOf(line.product_id) ?? '0', line.quantity),
      0,
    );
    return formatMoney((sum / 100).toFixed(2));
  });

  protected readonly error = signal<string | null>(null);
  /** Why the lines were refused: a product missing, or not enough stock. */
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

  protected chooseProduct(index: number, id: unknown): void {
    this.form.lines[index].product_id().value.set(typeof id === 'number' ? id : 0);
  }

  protected addLine(): void {
    this.model.update((draft) => ({
      ...draft,
      lines: [...draft.lines, { product_id: 0, quantity: 1 }],
    }));
  }

  protected removeLine(index: number): void {
    this.model.update((draft) => ({
      ...draft,
      lines: draft.lines.filter((_, i) => i !== index),
    }));
  }

  protected save(event: Event): Promise<boolean> {
    event.preventDefault();
    return submit(this.form, async () => {
      const { customer_id } = this.model();
      // Without the item ids Signal Forms keeps on array items.
      const lines = this.model().lines.map(({ product_id, quantity }) => ({
        product_id,
        quantity,
      }));
      const order = this.order();
      this.clearErrors();
      try {
        if (order === null) {
          const created = await firstValueFrom(this.ordersService.create({ customer_id, lines }));
          toast.success(`Draft #${created.id} saved`);
          await this.router.navigate(['/orders', created.id], { replaceUrl: true });
        } else {
          const updated = await firstValueFrom(
            this.ordersService.update(order.id, { customer_id, lines, version: order.version }),
          );
          this.order.set(updated);
          toast.success(`Draft #${updated.id} saved`);
        }
        return undefined;
      } catch (error) {
        return this.refused(error, 'Could not save the draft.');
      }
    });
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

  private clearErrors(): void {
    this.error.set(null);
    this.lineErrors.set([]);
  }

  /** Says why a change was refused; a conflict reloads the order, as it is now. */
  private refused(error: unknown, fallback: string) {
    if (!(error instanceof HttpErrorResponse)) {
      throw error;
    }
    if (error.status === HttpStatusCode.Conflict.valueOf()) {
      this.error.set(problemMessage(error, 'This order changed elsewhere. It has been reloaded.'));
      this.loaded.reload();
      return undefined;
    }
    this.lineErrors.set([...(readProblem(error).errors['lines'] ?? [])]);
    const fieldErrors = fieldErrorsFrom(error, { customer_id: this.form.customer_id });
    if (fieldErrors.length === 0 && this.lineErrors().length === 0) {
      this.error.set(problemMessage(error, fallback));
    }
    return fieldErrors;
  }
}
