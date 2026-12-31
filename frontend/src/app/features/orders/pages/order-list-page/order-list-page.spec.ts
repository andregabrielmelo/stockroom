import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Router, provideRouter } from '@angular/router';
import { vi } from 'vitest';
import { OrderListPage } from './order-list-page';
import { anOrder } from '../../testing/orders-fixtures';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { Permission } from '../../../../core/enums/permissions';
import { aPage } from '../../../../shared/testing/page';

describe('OrderListPage', () => {
  async function setup(permissions: string[], status?: string) {
    TestBed.configureTestingModule({
      imports: [OrderListPage],
      providers: [
        provideRouter([]),
        provideHttpClient(),
        provideHttpClientTesting(),
        {
          provide: CurrentUserService,
          useValue: {
            hasPermission: (p: string) => permissions.includes(p),
            profile: signal({ id: 1 }),
          },
        },
      ],
    });
    const fixture = TestBed.createComponent(OrderListPage);
    if (status !== undefined) {
      fixture.componentRef.setInput('status', status);
    }
    const httpMock = TestBed.inject(HttpTestingController);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    TestBed.tick();
    httpMock
      .expectOne(
        `api/v1/orders?page=1&limit=10&expand=customer${status === undefined ? '' : `&status=${status}`}`,
      )
      .flush(aPage([anOrder(12, { status: 'confirmed', total: '1249.90' }), anOrder(11)]));
    await fixture.whenStable();
    fixture.detectChanges();
    return { fixture, navigate, element: fixture.nativeElement as HTMLElement };
  }

  /** The status filter's closed trigger text. */
  function statusFilter(): string | undefined {
    return document.querySelector('[id="orders-status"]')?.textContent.trim();
  }

  it('links each order, with its customer, status and total', async () => {
    const { element } = await setup([Permission.OrdersRead]);

    const rows = [...element.querySelectorAll('table[aria-label="Orders"] tbody tr')];
    expect(rows[0].textContent).toContain('Acme Ltd.');
    expect(rows[0].textContent).toContain('confirmed');
    expect(rows[0].textContent).toContain('$1,249.90');
    expect(rows[0].querySelector('a')?.getAttribute('href')).toBe('/orders/12');
    expect(element.querySelector('a[href="/orders/new"]')).toBeNull();
  });

  it('offers a new order to writers and filters by status in the URL', async () => {
    const { fixture, navigate, element } = await setup([
      Permission.OrdersRead,
      Permission.OrdersWrite,
    ]);

    expect(element.querySelector('a[href="/orders/new"]')).not.toBeNull();
    fixture.componentInstance.filterStatus('shipped');
    expect(navigate).toHaveBeenCalledWith(
      [],
      expect.objectContaining({ queryParams: { status: 'shipped', page: null } }),
    );
  });

  it('names the status filter, All statuses when there is none', async () => {
    await setup([Permission.OrdersRead]);

    expect(statusFilter()).toBe('All statuses');
  });

  it('names the status in the filter when there is one', async () => {
    await setup([Permission.OrdersRead], 'shipped');

    expect(statusFilter()).toBe('Shipped');
  });
});
