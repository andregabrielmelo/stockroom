import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import type { Observable } from 'rxjs';
import type {
  AdjustmentRequest,
  ReceiptRequest,
  StockMovement,
  StockMovementFilters,
  StockMovementPage,
  StockProduct,
} from '../types/inventory-model';
import type { Page } from '../../../shared/types/page';
import { API_BASE } from '../../../core/constants/api-paths';
import { type TableQuery, toQueryParams } from '../../../shared/components/data-table/table-query';

const BASE = `${API_BASE}/stock-movements`;

/**
 * The stock ledger, /api/v1/stock-movements (stock:read to list, stock:write to receive and adjust).
 * Receipts and adjustments send an `Idempotency-Key`: sending the same request again with the
 * same key returns the movement it recorded instead of recording another.
 */
@Injectable({ providedIn: 'root' })
export class StockService {
  private readonly http = inject(HttpClient);

  /** One page of movements, newest first unless sorted, each with its product. */
  list(query: TableQuery, filters: StockMovementFilters = {}): Observable<StockMovementPage> {
    return this.http.get<StockMovementPage>(BASE, {
      params: {
        ...toQueryParams(query),
        expand: 'product',
        ...(filters.productId === undefined ? {} : { product_id: filters.productId }),
        ...(filters.type === undefined ? {} : { type: filters.type }),
      },
    });
  }

  receive(request: ReceiptRequest, idempotencyKey: string): Observable<StockMovement> {
    return this.http.post<StockMovement>(`${BASE}/receipts`, request, {
      headers: { 'Idempotency-Key': idempotencyKey },
    });
  }

  adjust(request: AdjustmentRequest, idempotencyKey: string): Observable<StockMovement> {
    return this.http.post<StockMovement>(`${BASE}/adjustments`, request, {
      headers: { 'Idempotency-Key': idempotencyKey },
    });
  }

  /** The active products to choose from, by SKU, with their stock (the first 100). */
  products(): Observable<Page<StockProduct>> {
    return this.http.get<Page<StockProduct>>(`${API_BASE}/products`, {
      params: {
        archived: 'false',
        sort: 'sku',
        limit: 100,
        fields: 'id,sku,name,on_hand,reserved,available',
      },
    });
  }
}
