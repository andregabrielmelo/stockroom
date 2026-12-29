import type { StockMovement, StockProduct } from '../types/inventory-model';

/** A product as the stock pages fetch it. */
export function aStockProduct(
  id: number,
  sku: string,
  overrides: Partial<StockProduct> = {},
): StockProduct {
  return { id, sku, name: `Product ${sku}`, on_hand: 0, reserved: 0, available: 0, ...overrides };
}

/** A movement as the API returns it, with its product expanded. */
export function aMovement(id: number, overrides: Partial<StockMovement> = {}): StockMovement {
  return {
    id,
    product_id: 7,
    type: 'receipt',
    quantity_delta: 10,
    reference_type: null,
    reference_id: null,
    note: null,
    created_at: '2026-12-29T10:00:00+00:00',
    created_by: 1,
    product: aStockProduct(7, 'KB-1'),
    ...overrides,
  };
}
