// Shapes of the API's /api/v1/stock-movements endpoints (app\domain\inventory\StockMovement's fields(),
// ReceiptRequest and AdjustmentRequest), and the few product fields the stock pages show.

import type { Page } from '../../../shared/types/page';

export type StockMovementType = 'receipt' | 'shipment' | 'adjustment';

/** A product as the stock pages need it: GET /api/v1/products with `fields`. */
export interface StockProduct {
  id: number;
  sku: string;
  name: string;
  on_hand: number;
  reserved: number;
  available: number;
}

/** One line of the ledger; never changed once recorded. */
export interface StockMovement {
  id: number;
  product_id: number;
  type: StockMovementType;
  /** Signed: what it added to (or removed from) the product's on-hand stock. */
  quantity_delta: number;
  /** What caused it, if something did: `order` and its id, for a shipment. */
  reference_type: string | null;
  reference_id: number | null;
  note: string | null;
  created_at: string;
  created_by: number | null;
  /** With `?expand=product`. */
  product?: StockProduct;
}

export type StockMovementPage = Page<StockMovement>;

/** POST /api/v1/stock-movements/receipts: goods that arrived. */
export interface ReceiptRequest {
  product_id: number;
  quantity: number;
  note?: string;
}

/** POST /api/v1/stock-movements/adjustments: a correction after a count, and why. */
export interface AdjustmentRequest {
  product_id: number;
  quantity_delta: number;
  note: string;
}

/** The ledger's own filters, on top of page, sort and search. */
export interface StockMovementFilters {
  productId?: number;
  type?: StockMovementType;
}
