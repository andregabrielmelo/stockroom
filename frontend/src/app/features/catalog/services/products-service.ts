import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import type { Observable } from 'rxjs';
import type { Product, ProductFilters, ProductPage, ProductRequest } from '../types/catalog-model';
import { API_BASE } from '../../../core/constants/api-paths';
import { type TableQuery, toQueryParams } from '../../../shared/components/data-table/table-query';

const BASE = `${API_BASE}/products`;

/**
 * The products API, /api/v1/products (products:read to list, products:write to change and delete,
 * products:restore to restore).
 */
@Injectable({ providedIn: 'root' })
export class ProductsService {
  private readonly http = inject(HttpClient);

  /** One page with each product's category, sorted, searched and filtered by the API. */
  list(query: TableQuery, filters: ProductFilters = {}): Observable<ProductPage> {
    return this.http.get<ProductPage>(BASE, {
      params: {
        ...toQueryParams(query),
        expand: 'category',
        deleted: String(filters.deleted ?? false),
        ...(filters.categoryId === undefined ? {} : { category_id: filters.categoryId }),
        ...(filters.lowStock === true ? { low_stock: 'true' } : {}),
      },
    });
  }

  create(request: ProductRequest): Observable<Product> {
    return this.http.post<Product>(BASE, request);
  }

  /** Send the version the change was based on: a product changed since is a 409. */
  update(id: number, request: Partial<ProductRequest>): Observable<Product> {
    return this.http.patch<Product>(`${BASE}/${id}`, request);
  }

  /** Soft-deletes it: its movements and orders keep pointing at it, and restore() brings it back. */
  delete(id: number): Observable<void> {
    return this.http.delete<void>(`${BASE}/${id}`);
  }

  restore(id: number): Observable<Product> {
    return this.http.post<Product>(`${BASE}/${id}/restore`, {});
  }
}
