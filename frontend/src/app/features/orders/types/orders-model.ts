// Shapes of the API's /api/customers and /api/orders endpoints: app\core\models\Customer's,
// Order's and OrderLine's fields(), and the request models in modules/v1/orders/requests.

import type { Page } from '../../../shared/types/page';

export interface Customer {
  id: number;
  name: string;
  email: string | null;
  /** A tax or company number. */
  document: string | null;
  /** Send it back on update to catch conflicting changes (409). */
  version: number;
  created_at: string;
  updated_at: string;
  /** When it was deleted (DELETE), or null; POST .../restore brings them back. */
  deleted_at: string | null;
}

export type CustomerPage = Page<Customer>;

/** POST /api/customers and PATCH /api/customers/{id}; send `version` on PATCH. */
export interface CustomerRequest {
  name: string;
  email: string | null;
  document: string | null;
  version?: number;
}

export type OrderStatus = 'draft' | 'confirmed' | 'shipped' | 'cancelled';

/** A product as orders need it: GET /api/products with `fields`, or a line's `product`. */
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
  /** Send it with every change: an order changed since is a 409. */
  version: number;
  created_at: string;
  updated_at: string;
  /** With `?expand=customer`. */
  customer?: Customer;
  /** With `?expand=lines`, in product order. */
  lines?: OrderLine[];
}

export type OrderPage = Page<Order>;

export interface OrderLineRequest {
  product_id: number;
  quantity: number;
}

/** POST /api/orders and PATCH /api/orders/{id} (drafts only; `version` required on PATCH). */
export interface OrderRequest {
  customer_id?: number;
  lines?: OrderLineRequest[];
  version?: number;
}

/** POST /api/orders/{id}/<transition>. */
export type OrderTransition = 'confirm' | 'ship' | 'cancel';

/** The orders list's own filters, on top of page, sort and search. */
export interface OrderFilters {
  status?: OrderStatus;
}
