import type { Customer, Order, OrderProduct } from '../types/orders-model';

export function aCustomer(id: number, name: string, overrides: Partial<Customer> = {}): Customer {
  return {
    id,
    name,
    email: null,
    document: null,
    deleted_at: null,
    version: 0,
    created_at: '2026-12-29T10:00:00+00:00',
    updated_at: '2026-12-29T10:00:00+00:00',
    ...overrides,
  };
}

export function anOrderProduct(
  id: number,
  sku: string,
  overrides: Partial<OrderProduct> = {},
): OrderProduct {
  return { id, sku, name: `Product ${sku}`, unit_price: '10.00', available: 20, ...overrides };
}

/** An order as its page loads it: with its customer and lines. */
export function anOrder(id: number, overrides: Partial<Order> = {}): Order {
  return {
    id,
    customer_id: 1,
    status: 'draft',
    total: '50.00',
    confirmed_at: null,
    shipped_at: null,
    cancelled_at: null,
    version: 0,
    created_at: '2026-12-29T10:00:00+00:00',
    updated_at: '2026-12-29T10:00:00+00:00',
    customer: aCustomer(1, 'Acme Ltd.'),
    lines: [
      {
        id: 1,
        product_id: 7,
        quantity: 5,
        unit_price: '10.00',
        product: anOrderProduct(7, 'KB-1'),
      },
    ],
    ...overrides,
  };
}
