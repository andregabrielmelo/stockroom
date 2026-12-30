import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import type { Observable } from 'rxjs';
import type {
  Order,
  OrderFilters,
  OrderLine,
  OrderLineRequest,
  OrderLineUpdate,
  OrderPage,
  OrderProduct,
  OrderRequest,
  OrderTransition,
} from '../types/orders-model';
import type { Page } from '../../../shared/types/page';
import { API_BASE } from '../../../core/constants/api-paths';
import { type TableQuery, toQueryParams } from '../../../shared/components/data-table/table-query';

const BASE = `${API_BASE}/orders`;
/** An order as its page shows it. */
const FULL = { expand: 'customer,lines.product' };

/**
 * The orders API, /api/v1/orders and a draft's lines, /api/v1/orders/{id}/lines (orders:read to
 * see, orders:write to change). A change to the order sends its `version`: an order changed since
 * is a 409. A change its status doesn't allow (editing an order that isn't a draft, confirming
 * one twice) is a 422 on `status`. Each line written raises the order's version: reload it after.
 */
@Injectable({ providedIn: 'root' })
export class OrdersService {
  private readonly http = inject(HttpClient);

  /** One page, newest first unless sorted, each with its customer. */
  list(query: TableQuery, filters: OrderFilters = {}): Observable<OrderPage> {
    return this.http.get<OrderPage>(BASE, {
      params: {
        ...toQueryParams(query),
        expand: 'customer',
        ...(filters.status === undefined ? {} : { status: filters.status }),
      },
    });
  }

  get(id: number): Observable<Order> {
    return this.http.get<Order>(`${BASE}/${id}`, { params: FULL });
  }

  create(request: OrderRequest): Observable<Order> {
    return this.http.post<Order>(BASE, request, { params: FULL });
  }

  update(id: number, request: OrderRequest): Observable<Order> {
    return this.http.patch<Order>(`${BASE}/${id}`, request, { params: FULL });
  }

  addLine(orderId: number, request: OrderLineRequest): Observable<OrderLine> {
    return this.http.post<OrderLine>(`${BASE}/${orderId}/lines`, request);
  }

  updateLine(orderId: number, lineId: number, request: OrderLineUpdate): Observable<OrderLine> {
    return this.http.patch<OrderLine>(`${BASE}/${orderId}/lines/${lineId}`, request);
  }

  removeLine(orderId: number, lineId: number): Observable<void> {
    return this.http.delete<void>(`${BASE}/${orderId}/lines/${lineId}`);
  }

  /** Confirm (reserve the stock), ship (take it out) or cancel (release it). */
  transition(id: number, transition: OrderTransition, version: number): Observable<Order> {
    return this.http.post<Order>(`${BASE}/${id}/${transition}`, { version }, { params: FULL });
  }

  /** The active products by SKU, with price and availability, to choose from (the first 100). */
  products(): Observable<Page<OrderProduct>> {
    return this.http.get<Page<OrderProduct>>(`${API_BASE}/products`, {
      params: {
        deleted: 'false',
        sort: 'sku',
        limit: 100,
        fields: 'id,sku,name,unit_price,available',
      },
    });
  }
}
