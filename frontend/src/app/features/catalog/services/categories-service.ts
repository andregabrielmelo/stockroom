import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import type { Observable } from 'rxjs';
import type { Category, CategoryPage, CategoryRequest } from '../types/catalog-model';
import { API_BASE } from '../../../core/constants/api-paths';
import { type TableQuery, toQueryParams } from '../../../shared/components/data-table/table-query';

const BASE = `${API_BASE}/categories`;

/**
 * The categories API, /api/v1/categories (categories:read to list, categories:write to change and
 * delete, categories:restore to restore).
 */
@Injectable({ providedIn: 'root' })
export class CategoriesService {
  private readonly http = inject(HttpClient);

  /** One page, sorted and searched by the API; deleted ones only when asked. */
  list(query: TableQuery, deleted: boolean): Observable<CategoryPage> {
    return this.http.get<CategoryPage>(BASE, {
      params: { ...toQueryParams(query), deleted: String(deleted) },
    });
  }

  /** Every category that isn't deleted, by name: the choices for a product (at most 100). */
  active(): Observable<CategoryPage> {
    return this.http.get<CategoryPage>(BASE, {
      params: { deleted: 'false', sort: 'name', limit: 100 },
    });
  }

  create(request: CategoryRequest): Observable<Category> {
    return this.http.post<Category>(BASE, request);
  }

  /** Send the version the change was based on: a category changed since is a 409. */
  update(id: number, request: Partial<CategoryRequest>): Observable<Category> {
    return this.http.patch<Category>(`${BASE}/${id}`, request);
  }

  /** Soft-deletes it: products keep pointing at it, and restore() brings it back. */
  delete(id: number): Observable<void> {
    return this.http.delete<void>(`${BASE}/${id}`);
  }

  restore(id: number): Observable<Category> {
    return this.http.post<Category>(`${BASE}/${id}/restore`, {});
  }
}
