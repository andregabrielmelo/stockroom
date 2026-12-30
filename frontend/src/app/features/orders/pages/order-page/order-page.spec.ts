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
const CUSTOMERS_URL = 'api/v1/customers?deleted=false&sort=name&limit=100';
const PRODUCTS_URL =
  'api/v1/products?deleted=false&sort=sku&limit=100&fields=id,sku,name,unit_price,available';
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
    httpMock
      .expectOne(CUSTOMERS_URL)
      .flush(aPage([aCustomer(1, 'Acme Ltd.'), aCustomer(2, 'Globex')]));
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

  function fill(id: string, value: string, event = 'input'): void {
    const field = document.querySelector<HTMLInputElement>(`[id="${id}"]`)!;
    field.value = value;
    field.dispatchEvent(new Event(event));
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

  it('creates a new draft for its customer and opens it to add lines', async () => {
    const { fixture, httpMock, navigate, element } = await setup(WRITER);

    expect(element.querySelector('tbody')?.textContent).toContain('Save the draft to add lines.');
    expect(button(element, 'Add line')).toBeUndefined();
    await choose(fixture, 'order-customer', 'Acme Ltd.');
    button(element, 'Save draft')!.click();
    const create = httpMock.expectOne(`api/v1/orders${EXPAND}`);
    expect(create.request.body).toEqual({ customer_id: 1 });
    create.flush(anOrder(12, { lines: [] }));
    await settle();

    expect(navigate).toHaveBeenCalledWith(['/orders', 12], { replaceUrl: true });
    expect(toastTitles()).toEqual(['Draft #12 saved']);
  });

  it('asks for a customer before saving', async () => {
    const { fixture, httpMock, element } = await setup(WRITER);

    button(element, 'Save draft')!.click();
    await settle();
    fixture.detectChanges();

    httpMock.expectNone(`api/v1/orders${EXPAND}`);
    expect(element.textContent).toContain('Choose a customer.');
  });

  it("names a draft's customer and its lines' products, not their ids", async () => {
    const { element } = await setup(WRITER, anOrder(12));

    expect(document.querySelector('[id="order-customer"]')?.textContent.trim()).toBe('Acme Ltd.');
    expect(element.querySelector('tbody')?.textContent).toContain('KB-1 · Product KB-1');
  });

  it('adds a line at the current price, then reloads the order', async () => {
    const { fixture, httpMock, element } = await setup(WRITER, anOrder(12));

    // KB-1 is on the order already: each product goes on one line.
    document.querySelector<HTMLButtonElement>('[id="new-line-product"]')!.click();
    await fixture.whenStable();
    expect(option('KB-1 · Product KB-1 (20 available)')).toBeUndefined();
    option('CB-1 · Product CB-1 (3 available)')!.click();
    await fixture.whenStable();
    fill('new-line-quantity', '2');
    fixture.detectChanges();
    expect(element.querySelector('tfoot')?.textContent).toContain('$62.50');

    button(element, 'Add line')!.click();
    await settle();
    const add = httpMock.expectOne('api/v1/orders/12/lines');
    expect(add.request.body).toEqual({ product_id: 8, quantity: 2 });
    add.flush({ id: 2, product_id: 8, quantity: 2, unit_price: '0.05' });
    await settle();
    // The reload starts on the next change detection.
    TestBed.tick();
    const withTwo = anOrder(12, { version: 1 });
    withTwo.lines = [
      ...(withTwo.lines ?? []),
      { id: 2, product_id: 8, quantity: 2, unit_price: '0.05', product: anOrderProduct(8, 'CB-1') },
    ];
    httpMock.expectOne(`api/v1/orders/12${EXPAND}`).flush(withTwo);
    await settle();
    fixture.detectChanges();

    expect(element.querySelector('tbody')?.textContent).toContain('CB-1 · Product CB-1');
    expect(document.querySelector<HTMLInputElement>('[id="new-line-quantity"]')?.value).toBe('1');
  });

  it('asks for a product before adding a line', async () => {
    const { fixture, httpMock, element } = await setup(WRITER, anOrder(12));

    button(element, 'Add line')!.click();
    await settle();
    fixture.detectChanges();

    httpMock.expectNone('api/v1/orders/12/lines');
    expect(element.textContent).toContain('Choose a product.');
  });

  it("changes a line's quantity and removes a line, reloading the order each time", async () => {
    const { fixture, httpMock, element } = await setup(WRITER, anOrder(12));

    fill('line-0-quantity', '6', 'change');
    const change = httpMock.expectOne('api/v1/orders/12/lines/1');
    expect(change.request.method).toBe('PATCH');
    expect(change.request.body).toEqual({ quantity: 6 });
    change.flush({ id: 1, product_id: 7, quantity: 6, unit_price: '12.50' });
    await settle();
    httpMock.expectOne(`api/v1/orders/12${EXPAND}`).flush(anOrder(12, { version: 1 }));
    await settle();
    fixture.detectChanges();

    button(element, 'Remove line 1')!.click();
    const remove = httpMock.expectOne('api/v1/orders/12/lines/1');
    expect(remove.request.method).toBe('DELETE');
    remove.flush(null, { status: 204, statusText: 'No Content' });
    await settle();
    httpMock.expectOne(`api/v1/orders/12${EXPAND}`).flush(anOrder(12, { version: 2, lines: [] }));
    await settle();
    fixture.detectChanges();

    expect(element.querySelector('tbody')?.textContent).toContain('No lines yet.');
  });

  it('lists why a quantity was refused', async () => {
    const { fixture, httpMock, element } = await setup(WRITER, anOrder(12));

    fill('line-0-quantity', '0', 'change');
    const { body, options } = errorsOf({ quantity: ['Quantity must be no less than 1.'] });
    httpMock.expectOne('api/v1/orders/12/lines/1').flush(body, options);
    await settle();
    fixture.detectChanges();

    expect(element.querySelector('ul[role="alert"]')?.textContent).toContain(
      'Quantity must be no less than 1.',
    );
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

  it('waits for a changed customer to be saved before confirming the draft', async () => {
    const { fixture, httpMock, element } = await setup(WRITER, anOrder(12, { version: 3 }));

    await choose(fixture, 'order-customer', 'Globex');
    fixture.detectChanges();

    expect(button(element, 'Confirm order')!.disabled).toBe(true);
    button(element, 'Save draft')!.click();
    await settle();
    const update = httpMock.expectOne(`api/v1/orders/12${EXPAND}`);
    expect(update.request.method).toBe('PATCH');
    expect(update.request.body).toEqual({ customer_id: 2, version: 3 });
  });

  it('reloads an order whose status no longer allows the change', async () => {
    const { fixture, httpMock, element } = await setup(WRITER, anOrder(12));

    button(element, 'Confirm order')!.click();
    const { body, options } = errorsOf({
      status: ['Only draft orders can be confirmed; this one is confirmed.'],
    });
    httpMock.expectOne(`api/v1/orders/12/confirm${EXPAND}`).flush(body, options);
    await settle();
    httpMock
      .expectOne(`api/v1/orders/12${EXPAND}`)
      .flush(anOrder(12, { status: 'confirmed', version: 1 }));
    await settle();
    fixture.detectChanges();

    expect(element.textContent).toContain('this one is confirmed');
    expect(button(element, 'Ship order')).toBeDefined();
  });

  it('reloads an order that changed elsewhere', async () => {
    const { fixture, httpMock, element } = await setup(WRITER, anOrder(12));

    button(element, 'Confirm order')!.click();
    httpMock.expectOne(`api/v1/orders/12/confirm${EXPAND}`).flush(
      {
        name: 'Conflict',
        message: 'Someone else changed this item. Reload it and try again.',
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

    expect(element.textContent).toContain('Someone else changed this item.');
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
