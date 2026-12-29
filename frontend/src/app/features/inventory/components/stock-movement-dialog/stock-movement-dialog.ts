import {
  ChangeDetectionStrategy,
  Component,
  computed,
  inject,
  output,
  signal,
  viewChild,
} from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { rxResource } from '@angular/core/rxjs-interop';
import {
  FormField,
  form,
  max,
  maxLength,
  min,
  required,
  submit,
  validate,
} from '@angular/forms/signals';
import { toast } from '@spartan-ng/brain/sonner';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmDialog, HlmDialogImports } from '@spartan-ng/helm/dialog';
import { HlmFieldImports } from '@spartan-ng/helm/field';
import { HlmInput } from '@spartan-ng/helm/input';
import { HlmSelectImports, selectLabels } from '@spartan-ng/helm/select';
import { firstValueFrom } from 'rxjs';
import { problemMessage } from '../../../../core/types/problem';
import { FieldErrors } from '../../../../shared/components/field-errors/field-errors';
import { fieldErrorsFrom } from '../../../../shared/validators/server-errors';
import { StockService } from '../../services/stock-service';
import type { StockMovement } from '../../types/inventory-model';

export type StockMovementKind = 'receipt' | 'adjustment';

interface MovementForm {
  /** 0 until a product is chosen. */
  product_id: number;
  /** A receipt's quantity, or an adjustment's signed change. */
  quantity: number;
  note: string;
}

/** The API's limit on one movement. */
const MAX_QUANTITY = 1_000_000;

/**
 * Receiving stock or adjusting it, in a dialog. Each opening gets a new idempotency key, kept
 * while the dialog is open: submitting again after a lost response records nothing twice.
 */
@Component({
  selector: 'app-stock-movement-dialog',
  imports: [
    FormField,
    FieldErrors,
    HlmButton,
    HlmDialogImports,
    HlmFieldImports,
    HlmInput,
    HlmSelectImports,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './stock-movement-dialog.html',
})
export class StockMovementDialog {
  private readonly service = inject(StockService);
  private readonly dialog = viewChild.required(HlmDialog);

  readonly recorded = output<StockMovement>();

  protected readonly kind = signal<StockMovementKind>('receipt');
  protected readonly title = computed(() =>
    this.kind() === 'receipt' ? 'Receive stock' : 'Adjust stock',
  );
  protected readonly error = signal<string | null>(null);
  private idempotencyKey = '';

  private readonly productOptions = rxResource({ stream: () => this.service.products() });
  protected readonly products = computed(() =>
    this.productOptions.hasValue() ? this.productOptions.value().items : [],
  );
  protected readonly productLabel = computed(() =>
    selectLabels(
      this.products(),
      (product) => product.id,
      (product) => `${product.sku} · ${product.name}`,
    ),
  );
  protected readonly chosen = computed(() =>
    this.products().find((product) => product.id === this.model().product_id),
  );

  protected readonly model = signal<MovementForm>({ product_id: 0, quantity: 0, note: '' });
  protected readonly form = form(this.model, (path) => {
    const receipt = () => this.kind() === 'receipt';
    const adjustment = () => this.kind() === 'adjustment';
    min(path.product_id, 1, { message: 'Choose a product.' });
    min(path.quantity, 1, { message: 'Receive at least 1.', when: receipt });
    min(path.quantity, -MAX_QUANTITY, { message: `Use at least -${MAX_QUANTITY}.` });
    max(path.quantity, MAX_QUANTITY, { message: `Use at most ${MAX_QUANTITY}.` });
    validate(path.quantity, ({ value }) =>
      adjustment() && value() === 0
        ? { kind: 'zero', message: 'An adjustment must change the stock.' }
        : null,
    );
    required(path.note, { message: 'Say why the stock changed.', when: adjustment });
    maxLength(path.note, 255, { message: 'Use at most 255 characters.' });
  });

  /** Opens the dialog for one kind of movement, for `productId` when given. */
  open(kind: StockMovementKind, productId?: number): void {
    this.kind.set(kind);
    this.idempotencyKey = crypto.randomUUID();
    this.form().reset({
      product_id: productId ?? 0,
      quantity: kind === 'receipt' ? 1 : 0,
      note: '',
    });
    this.error.set(null);
    this.dialog().open();
  }

  protected chooseProduct(id: unknown): void {
    this.form.product_id().value.set(typeof id === 'number' ? id : 0);
  }

  protected onSubmit(event: Event): Promise<boolean> {
    event.preventDefault();
    return submit(this.form, async () => {
      const { product_id, quantity, note } = this.model();
      const request =
        this.kind() === 'receipt'
          ? this.service.receive(
              { product_id, quantity, ...(note.trim() === '' ? {} : { note: note.trim() }) },
              this.idempotencyKey,
            )
          : this.service.adjust(
              { product_id, quantity_delta: quantity, note: note.trim() },
              this.idempotencyKey,
            );
      this.error.set(null);
      try {
        const movement = await firstValueFrom(request);
        this.dialog().close();
        const sign = movement.quantity_delta > 0 ? '+' : '';
        toast.success(`${sign}${movement.quantity_delta} ${this.chosen()?.sku ?? ''}`.trim());
        this.recorded.emit(movement);
        return undefined;
      } catch (error) {
        if (!(error instanceof HttpErrorResponse)) {
          throw error;
        }
        const fieldErrors = fieldErrorsFrom(error, {
          product_id: this.form.product_id,
          quantity: this.form.quantity,
          quantity_delta: this.form.quantity,
          note: this.form.note,
        });
        if (fieldErrors.length === 0) {
          this.error.set(problemMessage(error, 'Could not record the movement.'));
        }
        return fieldErrors;
      }
    });
  }
}
