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
import { rxResource } from '@angular/core/rxjs-interop';
import { FormField, form, maxLength, min, pattern, required, submit } from '@angular/forms/signals';
import { toast } from '@spartan-ng/brain/sonner';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmCheckbox } from '@spartan-ng/helm/checkbox';
import { HlmDialog, HlmDialogImports } from '@spartan-ng/helm/dialog';
import { HlmFieldImports } from '@spartan-ng/helm/field';
import { HlmInput } from '@spartan-ng/helm/input';
import { HlmSelectImports, selectLabels } from '@spartan-ng/helm/select';
import { type Observable, firstValueFrom } from 'rxjs';
import { problemMessage } from '../../../../core/types/problem';
import { FieldErrors } from '../../../../shared/components/field-errors/field-errors';
import { fieldErrorsFrom } from '../../../../shared/validators/server-errors';
import { CategoriesService } from '../../services/categories-service';
import { ProductsService } from '../../services/products-service';
import type { Category, Product } from '../../types/catalog-model';

interface ProductForm {
  sku: string;
  name: string;
  /** 0 until a category is chosen. */
  category_id: number;
  unit_price: string;
  min_stock: number;
  archived: boolean;
}

/** The API's numeric(12, 2): up to 10 digits, and up to 2 decimal places. Trimmed on save. */
const PRICE = /^\s*\d{1,10}(\.\d{1,2})?\s*$/;
/** Trimmed on save, and upper-cased by the API. */
const SKU = /^\s*[A-Za-z0-9][A-Za-z0-9._-]*\s*$/;

/**
 * A product's form, in a dialog: creating one, or changing one. The categories to choose from are
 * the active ones, plus the product's own when it has been archived since. Stock isn't edited
 * here: it changes only through stock movements and orders.
 */
@Component({
  selector: 'app-product-form-dialog',
  imports: [
    FormField,
    FieldErrors,
    HlmButton,
    HlmCheckbox,
    HlmDialogImports,
    HlmFieldImports,
    HlmInput,
    HlmSelectImports,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './product-form-dialog.html',
})
export class ProductFormDialog {
  private readonly service = inject(ProductsService);
  private readonly categoriesService = inject(CategoriesService);
  private readonly dialog = viewChild.required(HlmDialog);

  readonly saved = output<Product>();
  readonly conflict = output();

  protected readonly editing = signal<Product | null>(null);
  protected readonly title = computed(() =>
    this.editing() === null ? 'New product' : 'Edit product',
  );
  protected readonly error = signal<string | null>(null);

  private readonly activeCategories = rxResource({
    stream: () => this.categoriesService.active(),
  });
  protected readonly categories = computed<Category[]>(() => {
    const active = this.activeCategories.hasValue() ? this.activeCategories.value().items : [];
    const own = this.editing()?.category;
    return own === undefined || active.some((category) => category.id === own.id)
      ? active
      : [...active, own];
  });
  protected readonly categoryLabel = computed(() =>
    selectLabels(
      this.categories(),
      (category) => category.id,
      (category) => category.name,
    ),
  );
  protected readonly noCategories = computed(
    () => this.activeCategories.hasValue() && this.categories().length === 0,
  );

  protected readonly model = signal<ProductForm>(this.empty());
  protected readonly form = form(this.model, (path) => {
    required(path.sku, { message: 'Give the product a SKU.' });
    maxLength(path.sku, 40, { message: 'Use at most 40 characters.' });
    pattern(path.sku, SKU, { message: 'Use letters, digits, dots, dashes and underscores.' });
    required(path.name, { message: 'Give the product a name.' });
    maxLength(path.name, 150, { message: 'Use at most 150 characters.' });
    min(path.category_id, 1, { message: 'Choose a category.' });
    required(path.unit_price, { message: 'Give the product a price.' });
    pattern(path.unit_price, PRICE, { message: 'Use a price like 12.50.' });
    min(path.min_stock, 0, { message: 'Use 0 or more.' });
  });

  openToCreate(): void {
    this.editing.set(null);
    const first = this.categories().at(0);
    this.open({ ...this.empty(), category_id: first?.id ?? 0 });
  }

  openToEdit(product: Product): void {
    this.editing.set(product);
    this.open({
      sku: product.sku,
      name: product.name,
      category_id: product.category_id,
      unit_price: product.unit_price,
      min_stock: product.min_stock,
      archived: product.archived,
    });
  }

  protected chooseCategory(id: unknown): void {
    this.form.category_id().value.set(typeof id === 'number' ? id : 0);
  }

  protected onSubmit(event: Event): Promise<boolean> {
    event.preventDefault();
    return submit(this.form, async () => {
      const value = this.model();
      const request = {
        sku: value.sku.trim(),
        name: value.name.trim(),
        category_id: value.category_id,
        unit_price: value.unit_price.trim(),
        min_stock: value.min_stock,
        archived: value.archived,
      };
      const product = this.editing();
      return product === null
        ? this.send(this.service.create(request), 'Could not create the product.')
        : this.send(
            this.service.update(product.id, { ...request, version: product.version }),
            'Could not save the product.',
          );
    });
  }

  private empty(): ProductForm {
    return { sku: '', name: '', category_id: 0, unit_price: '', min_stock: 0, archived: false };
  }

  private open(value: ProductForm): void {
    this.form().reset(value);
    this.error.set(null);
    this.dialog().open();
  }

  private async send(request: Observable<Product>, fallback: string) {
    this.error.set(null);
    try {
      const product = await firstValueFrom(request);
      this.dialog().close();
      toast.success(`Saved ${product.name}`);
      this.saved.emit(product);
      return undefined;
    } catch (error) {
      if (!(error instanceof HttpErrorResponse)) {
        throw error;
      }
      if (error.status === HttpStatusCode.Conflict.valueOf()) {
        this.error.set(problemMessage(error, 'Someone changed this product. Close and try again.'));
        this.conflict.emit();
        return undefined;
      }
      const fieldErrors = fieldErrorsFrom(error, {
        sku: this.form.sku,
        name: this.form.name,
        category_id: this.form.category_id,
        unit_price: this.form.unit_price,
        min_stock: this.form.min_stock,
        archived: this.form.archived,
      });
      if (fieldErrors.length === 0) {
        this.error.set(problemMessage(error, fallback));
      }
      return fieldErrors;
    }
  }
}
