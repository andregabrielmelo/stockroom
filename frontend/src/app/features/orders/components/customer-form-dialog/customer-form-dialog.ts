import {
  ChangeDetectionStrategy,
  Component,
  computed,
  inject,
  output,
  signal,
  viewChild,
} from '@angular/core';
import { HttpErrorResponse, HttpStatusCode } from '@angular/common/http';
import { FormField, email, form, maxLength, required, submit } from '@angular/forms/signals';
import { toast } from '@spartan-ng/brain/sonner';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmCheckbox } from '@spartan-ng/helm/checkbox';
import { HlmDialog, HlmDialogImports } from '@spartan-ng/helm/dialog';
import { HlmFieldImports } from '@spartan-ng/helm/field';
import { HlmInput } from '@spartan-ng/helm/input';
import { type Observable, firstValueFrom } from 'rxjs';
import { problemMessage } from '../../../../core/types/problem';
import { FieldErrors } from '../../../../shared/components/field-errors/field-errors';
import { fieldErrorsFrom } from '../../../../shared/validators/server-errors';
import { CustomersService } from '../../services/customers-service';
import type { Customer } from '../../types/orders-model';

interface CustomerForm {
  name: string;
  email: string;
  document: string;
  archived: boolean;
}

/** Empty text is no value: the API stores null. */
function orNull(value: string): string | null {
  const trimmed = value.trim();
  return trimmed === '' ? null : trimmed;
}

/**
 * A customer's form, in a dialog: creating one, or changing or archiving one. A change made
 * elsewhere meanwhile (409) closes nothing: the page reloads and the user decides again.
 */
@Component({
  selector: 'app-customer-form-dialog',
  imports: [
    FormField,
    FieldErrors,
    HlmButton,
    HlmCheckbox,
    HlmDialogImports,
    HlmFieldImports,
    HlmInput,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './customer-form-dialog.html',
})
export class CustomerFormDialog {
  private readonly service = inject(CustomersService);
  private readonly dialog = viewChild.required(HlmDialog);

  readonly saved = output<Customer>();
  readonly conflict = output();

  protected readonly editing = signal<Customer | null>(null);
  protected readonly title = computed(() =>
    this.editing() === null ? 'New customer' : 'Edit customer',
  );
  protected readonly error = signal<string | null>(null);

  protected readonly model = signal<CustomerForm>(this.empty());
  protected readonly form = form(this.model, (path) => {
    required(path.name, { message: 'Give the customer a name.' });
    maxLength(path.name, 150, { message: 'Use at most 150 characters.' });
    email(path.email, { message: 'Use an email address like name@example.com.' });
    maxLength(path.email, 255, { message: 'Use at most 255 characters.' });
    maxLength(path.document, 32, { message: 'Use at most 32 characters.' });
  });

  openToCreate(): void {
    this.editing.set(null);
    this.open(this.empty());
  }

  openToEdit(customer: Customer): void {
    this.editing.set(customer);
    this.open({
      name: customer.name,
      email: customer.email ?? '',
      document: customer.document ?? '',
      archived: customer.archived,
    });
  }

  protected onSubmit(event: Event): Promise<boolean> {
    event.preventDefault();
    return submit(this.form, async () => {
      const value = this.model();
      const request = {
        name: value.name.trim(),
        email: orNull(value.email),
        document: orNull(value.document),
        archived: value.archived,
      };
      const customer = this.editing();
      return customer === null
        ? this.send(this.service.create(request), 'Could not create the customer.')
        : this.send(
            this.service.update(customer.id, { ...request, version: customer.version }),
            'Could not save the customer.',
          );
    });
  }

  private empty(): CustomerForm {
    return { name: '', email: '', document: '', archived: false };
  }

  private open(value: CustomerForm): void {
    this.form().reset(value);
    this.error.set(null);
    this.dialog().open();
  }

  private async send(request: Observable<Customer>, fallback: string) {
    this.error.set(null);
    try {
      const customer = await firstValueFrom(request);
      this.dialog().close();
      toast.success(`Saved ${customer.name}`);
      this.saved.emit(customer);
      return undefined;
    } catch (error) {
      if (!(error instanceof HttpErrorResponse)) {
        throw error;
      }
      if (error.status === HttpStatusCode.Conflict.valueOf()) {
        this.error.set(
          problemMessage(error, 'Someone changed this customer. Close and try again.'),
        );
        this.conflict.emit();
        return undefined;
      }
      const fieldErrors = fieldErrorsFrom(error, {
        name: this.form.name,
        email: this.form.email,
        document: this.form.document,
        archived: this.form.archived,
      });
      if (fieldErrors.length === 0) {
        this.error.set(problemMessage(error, fallback));
      }
      return fieldErrors;
    }
  }
}
