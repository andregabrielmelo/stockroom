// Shapes of the API's /api/v1/customers, /api/v1/orders and /api/v1/orders/{id}/lines endpoints:
// app\domain\orders\models' Customer, Order and OrderLine (their fields() and rules()), and the
// request models in modules/v1/orders/requests.

import type { Deletable } from '../../../shared/types/deletable';
import type { Page } from '../../../shared/types/page';

/** DELETE soft-deletes them (`deleted_at`); POST .../restore brings them back. */
export interface Customer extends Deletable {
  id: number;
  name: string;
  email: string | null;
  /** A tax or company number. */
  document: string | null;
  /** Send it back on update to catch conflicting changes (409). */
  version: number;
  created_at: string;
  updated_at: string;
}

export type CustomerPage = Page<Customer>;

/** POST /api/v1/customers and PATCH /api/v1/customers/{id}; send `version` on PATCH. */
export interface CustomerRequest {
  name: string;
  email: string | null;
  document: string | null;
  version?: number;
}

export type OrderStatus = 'draft' | 'confirmed' | 'shipped' | 'cancelled';

/** A product as orders need it: GET /api/v1/products with `fields`, or a line's `product`. */
export interface OrderProduct {
  id: number;
  sku: string;
  name: string;
  /** Exact, two decimal places. */
  unit_price: string;
  available: number;
}

export interface OrderLine {
  id: number;
  product_id: number;
  quantity: number;
  /** The product's price while the order is a draft; frozen when it's confirmed. */
  unit_price: string;
  /** With `?expand=lines.product`. */
  product?: OrderProduct;
}

export interface Order {
  id: number;
  customer_id: number;
  status: OrderStatus;
  /** The sum of the lines, exact: "125.00". */
  total: string;
  confirmed_at: string | null;
  shipped_at: string | null;
  cancelled_at: string | null;
  /**
   * Send it with every change to the order (its customer, a transition): an order changed since is
   * a 409. Each line written raises it.
   */
  version: number;
  created_at: string;
  updated_at: string;
  /** With `?expand=customer`. */
  customer?: Customer;
  /** With `?expand=lines`, in product order. */
  lines?: OrderLine[];
}

export type OrderPage = Page<Order>;

/** POST /api/v1/orders (a new draft) and PATCH /api/v1/orders/{id} (drafts only; `version` required). */
export interface OrderRequest {
  customer_id: number;
  version?: number;
}

/** POST /api/v1/orders/{id}/lines: a line for a draft, one per product. */
export interface OrderLineRequest {
  product_id: number;
  quantity: number;
}

/** PATCH /api/v1/orders/{id}/lines/{lineId}: a line's product is chosen once. */
export interface OrderLineUpdate {
  quantity: number;
}

/** POST /api/v1/orders/{id}/<transition>. */
export type OrderTransition = 'confirm' | 'ship' | 'cancel';

/** The orders list's own filters, on top of page, sort and search. */
export interface OrderFilters {
  status?: OrderStatus;
}
