// Shape of GET /api/v1/dashboard (app\modules\v1\dashboard\controllers\DashboardController).

export type OrderStatus = 'draft' | 'confirmed' | 'shipped' | 'cancelled';

export interface RecentMovement {
  id: number;
  product_id: number;
  type: 'receipt' | 'shipment' | 'adjustment';
  quantity_delta: number;
  reference_type: string | null;
  reference_id: number | null;
  note: string | null;
  created_at: string;
  product?: { id: number; sku: string; name: string };
}

export interface Dashboard {
  /** Active products, and those whose available stock is under their minimum. */
  products: { total: number; low_stock: number };
  /** How many orders are in each status. */
  orders: Record<OrderStatus, number>;
  /** The last stock movements, newest first. */
  recent_movements: RecentMovement[];
}
