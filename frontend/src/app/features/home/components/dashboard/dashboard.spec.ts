import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { DashboardPanel } from './dashboard';
import type { Dashboard } from '../../types/dashboard-model';

const DASHBOARD: Dashboard = {
  products: { total: 42, low_stock: 3 },
  orders: { draft: 2, confirmed: 5, shipped: 11, cancelled: 1 },
  recent_movements: [
    {
      id: 9,
      product_id: 7,
      type: 'shipment',
      quantity_delta: -4,
      reference_type: 'order',
      reference_id: 12,
      note: null,
      created_at: '2026-12-29T10:00:00+00:00',
      product: { id: 7, sku: 'KB-1', name: 'Keyboard' },
    },
  ],
};

describe('DashboardPanel', () => {
  async function render(response: Dashboard) {
    TestBed.configureTestingModule({
      imports: [DashboardPanel],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    });
    const fixture = TestBed.createComponent(DashboardPanel);
    TestBed.tick();
    TestBed.inject(HttpTestingController).expectOne('api/v1/dashboard').flush(response);
    await fixture.whenStable();
    fixture.detectChanges();
    return fixture.nativeElement as HTMLElement;
  }

  function card(element: HTMLElement, title: string): HTMLElement {
    return [...element.querySelectorAll<HTMLElement>('section')].find(
      (section) => section.querySelector('h2')?.textContent.trim() === title,
    )!;
  }

  it('shows the four numbers, each linked to the list behind it', async () => {
    const element = await render(DASHBOARD);

    expect(card(element, 'Products').textContent).toContain('42');
    expect(card(element, 'Low stock').textContent).toContain('3');
    expect(card(element, 'Low stock').querySelector('a')?.getAttribute('href')).toBe(
      '/products?low=true',
    );
    const toShip = card(element, 'Orders').querySelector('a[href="/orders?status=confirmed"]');
    expect(toShip?.textContent).toContain('5');
    const movement = card(element, 'Recent stock movements').querySelector('li')!;
    expect(movement.textContent).toContain('KB-1');
    expect(movement.textContent).toContain('−4');
  });

  it('says when there are no movements yet', async () => {
    const element = await render({ ...DASHBOARD, recent_movements: [] });

    expect(card(element, 'Recent stock movements').textContent).toContain(
      'No stock movements yet.',
    );
  });
});
