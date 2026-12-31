// Shapes of the API's /api/v1/categories and /api/v1/products endpoints: app\domain\catalog\Category's and
// Product's fields() and rules().

import type { Deletable } from '../../../shared/types/deletable';
import type { Page } from '../../../shared/types/page';

/** DELETE soft-deletes it (`deleted_at`); POST .../restore brings it back. */
export interface Category extends Deletable {
  id: number;
  name: string;
  /** Send it back on update to catch conflicting changes (409). */
  version: number;
  created_at: string;
  updated_at: string;
}

export type CategoryPage = Page<Category>;

/** POST /api/v1/categories and PATCH /api/v1/categories/{id}; send `version` on PATCH. */
export interface CategoryRequest {
  name: string;
  version?: number;
}

/** DELETE soft-deletes it (`deleted_at`); POST .../restore brings it back. */
export interface Product extends Deletable {
  id: number;
  sku: string;
  name: string;
  category_id: number;
  /** Exact, two decimal places: "249.90". */
  unit_price: string;
  min_stock: number;
  /** Physically in stock. */
  on_hand: number;
  /** Held for confirmed orders. */
  reserved: number;
  /** on_hand − reserved: what new orders can take. */
  available: number;
  /** available is under min_stock. */
  low_stock: boolean;
  version: number;
  created_at: string;
  updated_at: string;
  /** With `?expand=category`. */
  category?: Category;
}

export type ProductPage = Page<Product>;

/** POST /api/v1/products and PATCH /api/v1/products/{id}; send `version` on PATCH. */
export interface ProductRequest {
  sku: string;
  name: string;
  category_id: number;
  unit_price: string;
  min_stock: number;
  version?: number;
}

/** The products list's own filters, on top of page, sort and search. */
export interface ProductFilters {
  categoryId?: number;
  lowStock?: boolean;
  /** Deleted products only when true; the others otherwise. */
  deleted?: boolean;
}
