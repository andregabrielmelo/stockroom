import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Router, provideRouter } from '@angular/router';
import { vi } from 'vitest';
import { OrderPage } from './order-page';
import type { Order } from '../../types/orders-model';
import { aCustomer, anOrder, anOrderProduct } from '../../testing/orders-fixtures';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { Permission } from '../../../../core/enums/permissions';
import { aPage } from '../../../../shared/testing/page';
import { button, option } from '../../../../shared/testing/overlay';
import { settle } from '../../../../shared/testing/settle';
import { clearToasts, toastTitles } from '../../../../shared/testing/toasts';

const EXPAND = '?expand=customer,lines.product';
const CUSTOMERS_URL = 'api/v1/customers?archived=false&sort=name&limit=100';
const PRODUCTS_URL =
  'api/v1/products?archived=false&sort=sku&limit=100&fields=id,sku,name,unit_price,available';
const WRITER = [Permission.OrdersRead, Permission.OrdersWrite];

describe('OrderPage', () => {
  afterEach(() => clearToasts());

  async function setup(permissions: string[], order?: Order) {
    TestBed.configureTestingModule({
      imports: [OrderPage],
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
    const fixture = TestBed.createComponent(OrderPage);
    if (order !== undefined) {
      fixture.componentRef.setInput('id', String(order.id));
    }
    const httpMock = TestBed.inject(HttpTestingController);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    TestBed.tick();
    if (order !== undefined) {
      httpMock.expectOne(`api/v1/orders/${String(order.id)}${EXPAND}`).flush(order);
    }
    httpMock.expectOne(CUSTOMERS_URL).flush(aPage([aCustomer(1, 'Acme Ltd.')]));
    httpMock
      .expectOne(PRODUCTS_URL)
      .flush(
        aPage([
          anOrderProduct(7, 'KB-1', { unit_price: '12.50', available: 20 }),
          anOrderProduct(8, 'CB-1', { unit_price: '0.05', available: 3 }),
        ]),
      );
    await fixture.whenStable();
    fixture.detectChanges();
    return { fixture, httpMock, navigate, element: fixture.nativeElement as HTMLElement };
  }

  async function choose(fixture: { whenStable(): Promise<unknown> }, id: string, text: string) {
    document.querySelector<HTMLButtonElement>(`[id="${id}"]`)!.click();
    await fixture.whenStable();
    option(text)!.click();
    await fixture.whenStable();
  }

  function fill(id: string, value: string): void {
    const field = document.querySelector<HTMLInputElement>(`[id="${id}"]`)!;
    field.value = value;
    field.dispatchEvent(new Event('input'));
  }

  function errorsOf(response: Record<string, string[]>) {
    return {
      body: {
        name: 'Unprocessable entity',
        message: 'Data validation failed.',
        code: 2,
        status: 422,
        errors: response,
      },
      options: { status: 422, statusText: 'Unprocessable Entity' },
    };
  }

  it('builds a new draft at the current prices and opens it once saved', async () => {
    const { fixture, httpMock, navigate, element } = await setup(WRITER);

    await choose(fixture, 'order-customer', 'Acme Ltd.');
    button(element, 'Add line')!.click();
    button(element, 'Add line')!.click();
    fixture.detectChanges();
    await choose(fixture, 'line-0-product', 'KB-1 · Product KB-1 (20 available)');
    fill('line-0-quantity', '3');
    await choose(fixture, 'line-1-product', 'CB-1 · Product CB-1 (3 available)');
    fixture.detectChanges();
    expect(element.querySelector('tfoot')?.textContent).toContain('$37.55');

    button(element, 'Save draft')!.click();
    const create = httpMock.expectOne(`api/v1/orders${EXPAND}`);
    expect(create.request.body).toEqual({
      customer_id: 1,
      lines: [
        { product_id: 7, quantity: 3 },
        { product_id: 8, quantity: 1 },
      ],
    });
    create.flush(anOrder(12));
    await settle();

    expect(navigate).toHaveBeenCalledWith(['/orders', 12], { replaceUrl: true });
    expect(toastTitles()).toEqual(['Draft #12 saved']);
  });

  it('asks for a customer and a product before saving', async () => {
    const { fixture, httpMock, element } = await setup(WRITER);

    button(element, 'Add line')!.click();
    fixture.detectChanges();
    button(element, 'Save draft')!.click();
    await settle();
    fixture.detectChanges();

    httpMock.expectNone(`api/v1/orders${EXPAND}`);
    expect(element.textContent).toContain('Choose a customer.');
    expect(element.textContent).toContain('Choose a product.');
  });

  it("names a draft's customer and products in their closed selects, not their ids", async () => {
    await setup(WRITER, anOrder(12));

    const text = (id: string) => document.querySelector(`[id="${id}"]`)?.textContent.trim();
    expect(text('order-customer')).toBe('Acme Ltd.');
    expect(text('line-0-product')).toBe('KB-1 · Product KB-1 (20 available)');
  });

  it('confirms a saved draft with its version', async () => {
    const { fixture, httpMock, element } = await setup(WRITER, anOrder(12, { version: 3 }));

    button(element, 'Confirm order')!.click();
    const confirm = httpMock.expectOne(`api/v1/orders/12/confirm${EXPAND}`);
    expect(confirm.request.body).toEqual({ version: 3 });
    confirm.flush(anOrder(12, { status: 'confirmed', version: 4 }));
    await settle();
    fixture.detectChanges();

    expect(toastTitles()).toEqual(['Order #12 confirmed: its stock is reserved']);
    expect(button(element, 'Ship order')).toBeDefined();
    expect(element.querySelector('[aria-label="Line 1 quantity"]')).toBeNull();
  });

  it('lists the products short of stock when confirming is refused', async () => {
    const { fixture, httpMock, element } = await setup(WRITER, anOrder(12));

    button(element, 'Confirm order')!.click();
    const { body, options } = errorsOf({
      lines: ['Not enough stock to confirm this order.', 'KB-1: 2 available, 5 ordered.'],
    });
    httpMock.expectOne(`api/v1/orders/12/confirm${EXPAND}`).flush(body, options);
    await settle();
    fixture.detectChanges();

    const alert = element.querySelector('ul[role="alert"]')!;
    expect(alert.textContent).toContain('KB-1: 2 available, 5 ordered.');
  });

  it('waits for a changed draft to be saved before confirming it', async () => {
    const { fixture, element } = await setup(WRITER, anOrder(12));

    fill('line-0-quantity', '6');
    fixture.detectChanges();

    expect(button(element, 'Confirm order')!.disabled).toBe(true);
    expect(button(element, 'Save draft')!.disabled).toBe(false);
  });

  it('reloads an order that changed elsewhere', async () => {
    const { fixture, httpMock, element } = await setup(WRITER, anOrder(12));

    button(element, 'Confirm order')!.click();
    httpMock.expectOne(`api/v1/orders/12/confirm${EXPAND}`).flush(
      {
        name: 'Conflict',
        message: 'Only draft orders can be confirmed; this one is confirmed.',
        code: 0,
        status: 409,
      },
      { status: 409, statusText: 'Conflict' },
    );
    await settle();
    httpMock
      .expectOne(`api/v1/orders/12${EXPAND}`)
      .flush(anOrder(12, { status: 'confirmed', version: 1 }));
    await settle();
    fixture.detectChanges();

    expect(element.textContent).toContain('this one is confirmed');
    expect(button(element, 'Ship order')).toBeDefined();
  });

  it('shows a shipped order read-only, at its frozen prices', async () => {
    const { element } = await setup(
      WRITER,
      anOrder(12, {
        status: 'shipped',
        total: '45.00',
        confirmed_at: '2026-12-29T11:00:00+00:00',
        shipped_at: '2026-12-29T12:00:00+00:00',
        lines: [
          {
            id: 1,
            product_id: 7,
            quantity: 5,
            unit_price: '9.00',
            product: anOrderProduct(7, 'KB-1'),
          },
        ],
      }),
    );

    expect(element.querySelector('tbody')?.textContent).toContain('$9.00');
    expect(element.querySelector('tfoot')?.textContent).toContain('$45.00');
    expect(element.textContent).toContain('Shipped');
    expect(button(element, 'Ship order')).toBeUndefined();
    expect(button(element, 'Cancel order')).toBeUndefined();
    expect(button(element, 'Add line')).toBeUndefined();
  });

  it('cancels a confirmed order after asking', async () => {
    const { fixture, httpMock, element } = await setup(
      WRITER,
      anOrder(12, { status: 'confirmed', version: 1 }),
    );

    button(element, 'Cancel order')!.click();
    await fixture.whenStable();
    const dialog = document.querySelector<HTMLElement>('[role="alertdialog"]')!;
    expect(dialog.textContent).toContain('reserved stock becomes available again');
    button(dialog, 'Cancel order')!.click();
    httpMock
      .expectOne(`api/v1/orders/12/cancel${EXPAND}`)
      .flush(anOrder(12, { status: 'cancelled', version: 2 }));
    await settle();

    expect(toastTitles()).toEqual(['Order #12 cancelled']);
  });

  it('shows an order without actions to readers', async () => {
    const { element } = await setup([Permission.OrdersRead], anOrder(12));

    expect(button(element, 'Confirm order')).toBeUndefined();
    expect(button(element, 'Save draft')).toBeUndefined();
    expect(element.textContent).toContain('Acme Ltd.');
  });
});
