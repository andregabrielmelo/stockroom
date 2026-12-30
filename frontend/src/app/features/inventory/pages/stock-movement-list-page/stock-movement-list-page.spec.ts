import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Router, provideRouter } from '@angular/router';
import { vi } from 'vitest';
import { StockMovementListPage, signed } from './stock-movement-list-page';
import type { StockMovement } from '../../types/inventory-model';
import { aMovement, aStockProduct } from '../../testing/inventory-fixtures';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { Permission } from '../../../../core/enums/permissions';
import { aPage } from '../../../../shared/testing/page';
import { button, dialog } from '../../../../shared/testing/overlay';
import { settle } from '../../../../shared/testing/settle';
import { clearToasts, toastTitles } from '../../../../shared/testing/toasts';

const LIST_URL = 'api/v1/stock-movements?page=1&limit=10&expand=product';
const PRODUCTS_URL =
  'api/v1/products?archived=false&sort=sku&limit=100&fields=id,sku,name,on_hand,reserved,available';

describe('StockMovementListPage', () => {
  afterEach(() => clearToasts());

  async function setup(
    permissions: string[],
    items: StockMovement[] = [aMovement(1)],
    product?: number,
  ) {
    TestBed.configureTestingModule({
      imports: [StockMovementListPage],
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
    const fixture = TestBed.createComponent(StockMovementListPage);
    if (product !== undefined) {
      fixture.componentRef.setInput('product', product);
    }
    const httpMock = TestBed.inject(HttpTestingController);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    TestBed.tick();
    httpMock
      .expectOne(product === undefined ? LIST_URL : `${LIST_URL}&product_id=${String(product)}`)
      .flush(aPage(items));
    flushProducts(httpMock);
    await fixture.whenStable();
    fixture.detectChanges();
    return { fixture, httpMock, navigate, element: fixture.nativeElement as HTMLElement };
  }

  /** The page's product filter and the dialog's choices. */
  function flushProducts(httpMock: HttpTestingController): void {
    for (const request of httpMock.match(PRODUCTS_URL)) {
      request.flush(aPage([aStockProduct(7, 'KB-1', { on_hand: 12, reserved: 5, available: 7 })]));
    }
  }

  function fill(id: string, value: string): void {
    const field = document.querySelector<HTMLInputElement>(`[id="${id}"]`)!;
    field.value = value;
    field.dispatchEvent(new Event('input'));
  }

  it('signs each change', () => {
    expect([signed(20), signed(-3)]).toEqual(['+20', '−3']);
  });

  it('shows each movement with its product, type, change and reason, without actions for readers', async () => {
    const { element } = await setup(
      [Permission.StockRead],
      [
        aMovement(2, { type: 'adjustment', quantity_delta: -3, note: 'Damaged' }),
        aMovement(1, {
          type: 'shipment',
          quantity_delta: -2,
          reference_type: 'order',
          reference_id: 41,
        }),
      ],
    );

    const rows = [...element.querySelectorAll('table[aria-label="Stock movements"] tbody tr')].map(
      (row) => row.textContent,
    );
    expect(rows[0]).toContain('KB-1');
    expect(rows[0]).toContain('adjustment');
    expect(rows[0]).toContain('−3');
    expect(rows[0]).toContain('Damaged');
    expect(rows[1]).toContain('order #41');
    expect(button(element, 'Receive stock')).toBeUndefined();
    expect(button(element, 'Adjust stock')).toBeUndefined();
  });

  it('puts the type filter in the URL', async () => {
    const { fixture, navigate } = await setup([Permission.StockRead]);

    fixture.componentInstance.filterType('adjustment');

    expect(navigate).toHaveBeenCalledWith(
      [],
      expect.objectContaining({ queryParams: { type: 'adjustment', page: null } }),
    );
  });

  it('receives stock for the filtered product with an idempotency key, then reloads', async () => {
    const { fixture, httpMock, element } = await setup(
      [Permission.StockRead, Permission.StockWrite],
      [],
      7,
    );

    const text = (id: string) => document.querySelector(`[id="${id}"]`)?.textContent.trim();
    expect(text('movements-product')).toBe('KB-1 · Product KB-1');
    button(element, 'Receive stock')!.click();
    await fixture.whenStable();
    expect(text('movement-product')).toBe('KB-1 · Product KB-1');
    expect(dialog('Receive stock')?.textContent).toContain('12 on hand, 5 reserved, 7 available');
    fill('movement-quantity', '20');
    fill('movement-note', ' PO 42 ');
    button(dialog('Receive stock')!, 'Receive')!.click();
    const receive = httpMock.expectOne('api/v1/stock-movements/receipts');
    expect(receive.request.body).toEqual({ product_id: 7, quantity: 20, note: 'PO 42' });
    expect(receive.request.headers.get('Idempotency-Key')).toMatch(/^[0-9a-f-]{36}$/);
    receive.flush(aMovement(3, { quantity_delta: 20 }));
    await settle();
    httpMock.expectOne(`${LIST_URL}&product_id=7`).flush(aPage([aMovement(3)]));
    flushProducts(httpMock);
    await fixture.whenStable();

    expect(dialog('Receive stock')).toBeUndefined();
    expect(toastTitles()).toEqual(['+20 KB-1']);
  });

  it('sends a retry with the same key', async () => {
    const { fixture, httpMock, element } = await setup(
      [Permission.StockRead, Permission.StockWrite],
      [],
      7,
    );

    button(element, 'Receive stock')!.click();
    await fixture.whenStable();
    button(dialog('Receive stock')!, 'Receive')!.click();
    const first = httpMock.expectOne('api/v1/stock-movements/receipts');
    const key = first.request.headers.get('Idempotency-Key');
    first.flush(null, { status: 502, statusText: 'Bad Gateway' });
    await settle();
    fixture.detectChanges();
    expect(dialog('Receive stock')?.textContent).toContain('Could not record the movement.');

    button(dialog('Receive stock')!, 'Receive')!.click();
    const retry = httpMock.expectOne('api/v1/stock-movements/receipts');

    expect(retry.request.headers.get('Idempotency-Key')).toBe(key);
  });

  it('asks an adjustment for a change and a reason before sending it', async () => {
    const { fixture, httpMock, element } = await setup(
      [Permission.StockRead, Permission.StockWrite],
      [],
      7,
    );

    button(element, 'Adjust stock')!.click();
    await fixture.whenStable();
    button(dialog('Adjust stock')!, 'Adjust')!.click();
    await settle();
    fixture.detectChanges();

    httpMock.expectNone('api/v1/stock-movements/adjustments');
    const text = dialog('Adjust stock')?.textContent;
    expect(text).toContain('An adjustment must change the stock.');
    expect(text).toContain('Say why the stock changed.');
  });

  it('shows why stock cannot be removed', async () => {
    const { fixture, httpMock, element } = await setup(
      [Permission.StockRead, Permission.StockWrite],
      [],
      7,
    );

    button(element, 'Adjust stock')!.click();
    await fixture.whenStable();
    fill('movement-quantity', '-8');
    fill('movement-note', 'Lost');
    button(dialog('Adjust stock')!, 'Adjust')!.click();
    const adjust = httpMock.expectOne('api/v1/stock-movements/adjustments');
    expect(adjust.request.body).toEqual({ product_id: 7, quantity_delta: -8, note: 'Lost' });
    adjust.flush(
      {
        name: 'Unprocessable entity',
        message: 'Data validation failed.',
        code: 2,
        status: 422,
        errors: { quantity_delta: ['Only 7 can be removed: 5 of the 12 on hand are reserved.'] },
      },
      { status: 422, statusText: 'Unprocessable Entity' },
    );
    await settle();
    fixture.detectChanges();

    expect(dialog('Adjust stock')?.textContent).toContain('Only 7 can be removed');
  });
});
