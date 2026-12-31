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
import { button, dialog, rowAction } from '../../../../shared/testing/overlay';
import { settle } from '../../../../shared/testing/settle';
import { clearToasts, toastTitles } from '../../../../shared/testing/toasts';

const LIST_URL = 'api/v1/products?page=1&limit=10&expand=category&deleted=false';
const CATEGORIES_URL = 'api/v1/categories?deleted=false&sort=name&limit=100';

describe('ProductListPage', () => {
  afterEach(() => clearToasts());

  async function setup(permissions: string[], items: Product[] = [aProduct(7, 'KB-1')]) {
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
    TestBed.tick();
    httpMock.expectOne(LIST_URL).flush(aPage(items));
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
    expect(button(element, 'Actions for Product KB-1')).toBeUndefined();
  });

  it('puts the low stock filter in the URL', async () => {
    const { element, navigate } = await setup([Permission.ProductsRead]);

    element.querySelector<HTMLButtonElement>('#products-low')!.click();

    expect(navigate).toHaveBeenCalledWith(
      [],
      expect.objectContaining({ queryParams: { low: 'true', page: null } }),
    );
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
    const create = httpMock.expectOne('api/v1/products');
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

  it("names the category in the closed filter and edit dialog's selects, not its id", async () => {
    const { fixture, element } = await setup(
      [Permission.ProductsRead, Permission.ProductsWrite],
      [aProduct(7, 'KB-1', { category_id: 2 })],
    );

    const text = (id: string) => document.querySelector(`[id="${id}"]`)?.textContent.trim();
    expect(text('products-category')).toBe('All categories');
    (await rowAction(element, 'Product KB-1', 'Edit'))!.click();
    await fixture.whenStable();
    expect(text('product-category')).toBe('Cables');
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
    httpMock.expectOne('api/v1/products').flush(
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
