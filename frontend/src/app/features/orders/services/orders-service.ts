import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import type { Observable } from 'rxjs';
import type {
  Order,
  OrderFilters,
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
 * The orders API, /api/v1/orders (orders:read to see, orders:write to change). Every change sends
 * the order's `version`: an order changed since, or in a status that doesn't allow the change,
 * is a 409.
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

  /** Confirm (reserve the stock), ship (take it out) or cancel (release it). */
  transition(id: number, transition: OrderTransition, version: number): Observable<Order> {
    return this.http.post<Order>(`${BASE}/${id}/${transition}`, { version }, { params: FULL });
  }

  /** The active products by SKU, with price and availability, to choose from (the first 100). */
  products(): Observable<Page<OrderProduct>> {
    return this.http.get<Page<OrderProduct>>(`${API_BASE}/products`, {
      params: {
        archived: 'false',
        sort: 'sku',
        limit: 100,
        fields: 'id,sku,name,unit_price,available',
      },
    });
  }
}
