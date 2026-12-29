import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import type { Observable } from 'rxjs';
import type { Customer, CustomerPage, CustomerRequest } from '../types/orders-model';
import { API_BASE } from '../../../core/constants/api-paths';
import { type TableQuery, toQueryParams } from '../../../shared/components/data-table/table-query';

const BASE = `${API_BASE}/customers`;

/** The customers API, /api/customers (customers:read to list, customers:write to change). */
@Injectable({ providedIn: 'root' })
export class CustomersService {
  private readonly http = inject(HttpClient);

  /** One page: the deleted customers when `deleted`, the others otherwise. */
  list(query: TableQuery, deleted = false): Observable<CustomerPage> {
    return this.http.get<CustomerPage>(BASE, {
      params: { ...toQueryParams(query), ...(deleted ? { deleted: 'true' } : {}) },
    });
  }

  /** The customers that aren't deleted, by name, to choose from (the first 100). */
  active(): Observable<CustomerPage> {
    return this.http.get<CustomerPage>(BASE, { params: { sort: 'name', limit: 100 } });
  }

  create(request: CustomerRequest): Observable<Customer> {
    return this.http.post<Customer>(BASE, request);
  }

  /** Send the version the change was based on: a customer changed since is a 409. */
  update(id: number, request: Partial<CustomerRequest>): Observable<Customer> {
    return this.http.patch<Customer>(`${BASE}/${id}`, request);
  }

  /** Soft-deletes them: no new order can be theirs, but their orders keep them. */
  delete(id: number): Observable<void> {
    return this.http.delete<void>(`${BASE}/${id}`);
  }

  restore(id: number): Observable<Customer> {
    return this.http.post<Customer>(`${BASE}/${id}/restore`, null);
  }
}
