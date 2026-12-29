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
import { FormField, form, maxLength, required, submit } from '@angular/forms/signals';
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
import { CategoriesService } from '../../services/categories-service';
import type { Category } from '../../types/catalog-model';

interface CategoryForm {
  name: string;
  archived: boolean;
}

/**
 * A category's form, in a dialog: creating one, or renaming or archiving one. It saves itself,
 * keeps a refusal in place, and hands the saved category back through `saved`. A change made
 * elsewhere meanwhile (409) closes nothing: the page reloads and the user decides again.
 */
@Component({
  selector: 'app-category-form-dialog',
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
  templateUrl: './category-form-dialog.html',
})
export class CategoryFormDialog {
  private readonly service = inject(CategoriesService);
  private readonly dialog = viewChild.required(HlmDialog);

  /** A category the dialog created or changed. */
  readonly saved = output<Category>();
  /** A change was refused because the category changed elsewhere: load it again. */
  readonly conflict = output();

  /** The category being changed, or null when creating one. */
  protected readonly editing = signal<Category | null>(null);
  protected readonly title = computed(() =>
    this.editing() === null ? 'New category' : 'Edit category',
  );
  protected readonly error = signal<string | null>(null);

  protected readonly model = signal<CategoryForm>({ name: '', archived: false });
  protected readonly form = form(this.model, (path) => {
    required(path.name, { message: 'Give the category a name.' });
    maxLength(path.name, 100, { message: 'Use at most 100 characters.' });
  });

  openToCreate(): void {
    this.editing.set(null);
    this.open({ name: '', archived: false });
  }

  openToEdit(category: Category): void {
    this.editing.set(category);
    this.open({ name: category.name, archived: category.archived });
  }

  protected onSubmit(event: Event): Promise<boolean> {
    event.preventDefault();
    return submit(this.form, async () => {
      const value = this.model();
      const request = { name: value.name.trim(), archived: value.archived };
      const category = this.editing();
      return category === null
        ? this.send(this.service.create(request), 'Could not create the category.')
        : this.send(
            this.service.update(category.id, { ...request, version: category.version }),
            'Could not save the category.',
          );
    });
  }

  private open(value: CategoryForm): void {
    this.form().reset(value);
    this.error.set(null);
    this.dialog().open();
  }

  /** Sends the save; on success closes and hands the category over, else says why in place. */
  private async send(request: Observable<Category>, fallback: string) {
    this.error.set(null);
    try {
      const category = await firstValueFrom(request);
      this.dialog().close();
      toast.success(`Saved ${category.name}`);
      this.saved.emit(category);
      return undefined;
    } catch (error) {
      if (!(error instanceof HttpErrorResponse)) {
        throw error;
      }
      if (error.status === HttpStatusCode.Conflict.valueOf()) {
        this.error.set(
          problemMessage(error, 'Someone changed this category. Close and try again.'),
        );
        this.conflict.emit();
        return undefined;
      }
      const fieldErrors = fieldErrorsFrom(error, {
        name: this.form.name,
        archived: this.form.archived,
      });
      if (fieldErrors.length === 0) {
        this.error.set(problemMessage(error, fallback));
      }
      return fieldErrors;
    }
  }
}
