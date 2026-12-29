import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Router, provideRouter } from '@angular/router';
import { vi } from 'vitest';
import { ProductListPage } from './product-list-page';
import type { Product } from '../../types/catalog-model';
import { aCategory, aProduct } from '../../testing/catalog-fixtures';
import { aPage } from '../../../../shared/testing/page';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { Permission } from '../../../../core/enums/permissions';
import { button, dialog } from '../../../../shared/testing/overlay';
import { settle } from '../../../../shared/testing/settle';
import { clearToasts, toastTitles } from '../../../../shared/testing/toasts';

const LIST_URL = 'api/products?page=1&limit=10&expand=category';
const DELETED_URL = `${LIST_URL}&deleted=true`;
const CATEGORIES_URL = 'api/categories?sort=name&limit=100';

describe('ProductListPage', () => {
  afterEach(() => clearToasts());

  async function setup(
    permissions: string[],
    items: Product[] = [aProduct(7, 'KB-1')],
    deleted = false,
  ) {
    TestBed.configureTestingModule({
      imports: [ProductListPage],
      providers: [
        provideRouter([]),
        provideHttpClient(),
        provideHttpClientTesting(),
        {
          provide: CurrentUserService,
          useValue: {
            hasPermission: (p: string) => permissions.includes(p),
            profile: signal({ id: 1 }),
          },
        },
      ],
    });
    const fixture = TestBed.createComponent(ProductListPage);
    const httpMock = TestBed.inject(HttpTestingController);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    if (deleted) {
      fixture.componentRef.setInput('deleted', true);
    }
    TestBed.tick();
    httpMock.expectOne(deleted ? DELETED_URL : LIST_URL).flush(aPage(items));
    // The page's category filter and the dialog's choices.
    for (const request of httpMock.match(CATEGORIES_URL)) {
      request.flush(aPage([aCategory(1, 'Peripherals'), aCategory(2, 'Cables')]));
    }
    await fixture.whenStable();
    fixture.detectChanges();
    return { fixture, httpMock, navigate, element: fixture.nativeElement as HTMLElement };
  }

  function fill(id: string, value: string): void {
    const field = document.querySelector<HTMLInputElement>(`[id="${id}"]`)!;
    field.value = value;
    field.dispatchEvent(new Event('input'));
  }

  it('shows each product with its price, stock and category, without actions for clerks', async () => {
    const { element } = await setup(
      [Permission.ProductsRead],
      [
        aProduct(7, 'KB-1', { unit_price: '1249.90', on_hand: 12, reserved: 5, available: 7 }),
        aProduct(8, 'CB-1', { available: 1, min_stock: 4, low_stock: true }),
      ],
    );

    const table = element.querySelector('table[aria-label="Products"]')!;
    const rows = [...table.querySelectorAll('tbody tr')].map((row) => row.textContent);
    expect(rows[0]).toContain('$1,249.90');
    expect(rows[0]).toContain('7');
    expect(rows[0]).toContain('Peripherals');
    expect(rows[1]).toContain('Low');
    expect(table.querySelector('[title="12 on hand, 5 reserved"]')).not.toBeNull();
    expect(button(element, 'New product')).toBeUndefined();
    expect(button(element, 'Edit Product KB-1')).toBeUndefined();
  });

  it('puts the low stock filter in the URL', async () => {
    const { element, navigate } = await setup([Permission.ProductsRead]);

    element.querySelector<HTMLButtonElement>('#products-low')!.click();

    expect(navigate).toHaveBeenCalledWith(
      [],
      expect.objectContaining({ queryParams: { low: 'true', page: null } }),
    );
  });

  it('puts the deleted filter in the URL', async () => {
    const { element, navigate } = await setup([Permission.ProductsRead]);

    element.querySelector<HTMLButtonElement>('#products-deleted')!.click();

    expect(navigate).toHaveBeenCalledWith(
      [],
      expect.objectContaining({ queryParams: { deleted: 'true', page: null } }),
    );
  });

  it('deletes a product once confirmed, then reloads the list', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.ProductsRead,
      Permission.ProductsWrite,
    ]);

    button(element, 'Delete Product KB-1')!.click();
    await fixture.whenStable();
    httpMock.expectNone('api/products/7');
    button(dialog('Delete Product KB-1?')!, 'Delete')!.click();
    const remove = httpMock.expectOne('api/products/7');
    expect(remove.request.method).toBe('DELETE');
    remove.flush(null, { status: 204, statusText: 'No Content' });
    await settle();
    httpMock.expectOne(LIST_URL).flush(aPage([]));
    await fixture.whenStable();
    fixture.detectChanges();

    expect(element.textContent).toContain('No products yet.');
    expect(toastTitles()).toEqual(['Deleted Product KB-1']);
  });

  it('lists the deleted products with Restore instead of Edit and Delete', async () => {
    const { fixture, httpMock, element } = await setup(
      [Permission.ProductsRead, Permission.ProductsWrite],
      [aProduct(7, 'KB-1', { deleted_at: '2026-12-29T11:00:00+00:00' })],
      true,
    );

    expect(button(element, 'Edit Product KB-1')).toBeUndefined();
    expect(button(element, 'Delete Product KB-1')).toBeUndefined();
    button(element, 'Restore Product KB-1')!.click();
    const restore = httpMock.expectOne('api/products/7/restore');
    expect(restore.request.method).toBe('POST');
    restore.flush(aProduct(7, 'KB-1', { version: 2 }));
    await settle();
    httpMock.expectOne(DELETED_URL).flush(aPage([]));
    await fixture.whenStable();
    fixture.detectChanges();

    expect(element.textContent).toContain('No deleted products.');
    expect(toastTitles()).toEqual(['Restored Product KB-1']);
  });

  it('explains a failed delete above the list', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.ProductsRead,
      Permission.ProductsWrite,
    ]);

    button(element, 'Delete Product KB-1')!.click();
    await fixture.whenStable();
    button(dialog('Delete Product KB-1?')!, 'Delete')!.click();
    httpMock
      .expectOne('api/products/7')
      .flush({ message: "This item doesn't exist." }, { status: 404, statusText: 'Not Found' });
    await fixture.whenStable();
    fixture.detectChanges();

    expect(element.querySelector('[role="alert"]')?.textContent).toContain(
      "This item doesn't exist.",
    );
    expect(toastTitles()).toEqual([]);
  });

  it('creates a product in the first category, then reloads the list', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.ProductsRead,
      Permission.ProductsWrite,
    ]);

    button(element, 'New product')!.click();
    await fixture.whenStable();
    fill('product-sku', 'cb-2 ');
    fill('product-name', ' USB-C cable');
    fill('product-price', '19.9');
    button(dialog('New product')!, 'Create product')!.click();
    const create = httpMock.expectOne('api/products');
    expect(create.request.body).toEqual({
      sku: 'cb-2',
      name: 'USB-C cable',
      category_id: 1,
      unit_price: '19.9',
      min_stock: 0,
    });
    create.flush(aProduct(9, 'CB-2', { name: 'USB-C cable' }));
    await settle();
    httpMock.expectOne(LIST_URL).flush(aPage([aProduct(9, 'CB-2', { name: 'USB-C cable' })]));
    await fixture.whenStable();

    expect(dialog('New product')).toBeUndefined();
    expect(toastTitles()).toEqual(['Saved USB-C cable']);
  });

  it('shows the API field errors under their fields', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.ProductsRead,
      Permission.ProductsWrite,
    ]);

    button(element, 'New product')!.click();
    await fixture.whenStable();
    fill('product-sku', 'KB-1');
    fill('product-name', 'Keyboard');
    fill('product-price', '10');
    button(dialog('New product')!, 'Create product')!.click();
    httpMock.expectOne('api/products').flush(
      {
        name: 'Unprocessable entity',
        message: 'Data validation failed.',
        code: 2,
        status: 422,
        errors: { sku: ['A product with this SKU already exists.'] },
      },
      { status: 422, statusText: 'Unprocessable Entity' },
    );
    await settle();
    fixture.detectChanges();

    expect(dialog('New product')?.textContent).toContain('A product with this SKU already exists.');
  });
});
