// Shapes of the API's /api/categories and /api/products endpoints: app\core\models\Category's and
// Product's fields() and rules().

import type { Page } from '../../../shared/types/page';

export interface Category {
  id: number;
  name: string;
  archived: boolean;
  /** Send it back on update to catch conflicting changes (409). */
  version: number;
  created_at: string;
  updated_at: string;
}

export type CategoryPage = Page<Category>;

/** POST /api/categories and PATCH /api/categories/{id}; send `version` on PATCH. */
export interface CategoryRequest {
  name: string;
  archived?: boolean;
  version?: number;
}

export interface Product {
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
  archived: boolean;
  version: number;
  created_at: string;
  updated_at: string;
  /** With `?expand=category`. */
  category?: Category;
}

export type ProductPage = Page<Product>;

/** POST /api/products and PATCH /api/products/{id}; send `version` on PATCH. */
export interface ProductRequest {
  sku: string;
  name: string;
  category_id: number;
  unit_price: string;
  min_stock: number;
  archived?: boolean;
  version?: number;
}

/** The products list's own filters, on top of page, sort and search. */
export interface ProductFilters {
  categoryId?: number;
  lowStock?: boolean;
  /** Archived products only when true; active ones otherwise. */
  archived?: boolean;
}
