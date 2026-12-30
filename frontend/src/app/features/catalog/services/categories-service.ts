import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import type { Observable } from 'rxjs';
import type { Category, CategoryPage, CategoryRequest } from '../types/catalog-model';
import { API_BASE } from '../../../core/constants/api-paths';
import { type TableQuery, toQueryParams } from '../../../shared/components/data-table/table-query';

const BASE = `${API_BASE}/categories`;

/** The categories API, /api/v1/categories (categories:read to list, categories:write to change). */
@Injectable({ providedIn: 'root' })
export class CategoriesService {
  private readonly http = inject(HttpClient);

  /** One page, sorted and searched by the API; archived ones only when asked. */
  list(query: TableQuery, archived: boolean): Observable<CategoryPage> {
    return this.http.get<CategoryPage>(BASE, {
      params: { ...toQueryParams(query), archived: String(archived) },
    });
  }

  /** Every category that isn't archived, by name: the choices for a product (at most 100). */
  active(): Observable<CategoryPage> {
    return this.http.get<CategoryPage>(BASE, {
      params: { archived: 'false', sort: 'name', limit: 100 },
    });
  }

  create(request: CategoryRequest): Observable<Category> {
    return this.http.post<Category>(BASE, request);
  }

  /** Send the version the change was based on: a category changed since is a 409. */
  update(id: number, request: Partial<CategoryRequest>): Observable<Category> {
    return this.http.patch<Category>(`${BASE}/${id}`, request);
  }
}
