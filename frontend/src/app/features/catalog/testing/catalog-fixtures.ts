import type { Category, Product } from '../types/catalog-model';
import type { Page } from '../../../shared/types/page';

/** A category as the API returns it. */
export function aCategory(id: number, name: string, overrides: Partial<Category> = {}): Category {
  return {
    id,
    name,
    archived: false,
    version: 0,
    created_at: '2026-12-29T10:00:00+00:00',
    updated_at: '2026-12-29T10:00:00+00:00',
    ...overrides,
  };
}

/** A product as the API returns it, with its category expanded. */
export function aProduct(id: number, sku: string, overrides: Partial<Product> = {}): Product {
  return {
    id,
    sku,
    name: `Product ${sku}`,
    category_id: 1,
    unit_price: '10.00',
    min_stock: 0,
    on_hand: 0,
    reserved: 0,
    available: 0,
    low_stock: false,
    archived: false,
    version: 0,
    created_at: '2026-12-29T10:00:00+00:00',
    updated_at: '2026-12-29T10:00:00+00:00',
    category: aCategory(1, 'Peripherals'),
    ...overrides,
  };
}

/** One page holding every item. */
export function aPage<T>(items: T[]): Page<T> {
  return {
    items,
    _meta: { totalCount: items.length, pageCount: 1, currentPage: 1, perPage: 10 },
  };
}
