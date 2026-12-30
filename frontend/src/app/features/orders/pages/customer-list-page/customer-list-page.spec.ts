import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { CustomerListPage } from './customer-list-page';
import { aCustomer } from '../../testing/orders-fixtures';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { Permission } from '../../../../core/enums/permissions';
import { aPage } from '../../../../shared/testing/page';
import { button, dialog } from '../../../../shared/testing/overlay';
import { settle } from '../../../../shared/testing/settle';
import { clearToasts, toastTitles } from '../../../../shared/testing/toasts';

const LIST_URL = 'api/v1/customers?page=1&limit=10&archived=false';

describe('CustomerListPage', () => {
  afterEach(() => clearToasts());

  async function setup(permissions: string[]) {
    TestBed.configureTestingModule({
      imports: [CustomerListPage],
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
    const fixture = TestBed.createComponent(CustomerListPage);
    const httpMock = TestBed.inject(HttpTestingController);
    TestBed.tick();
    httpMock
      .expectOne(LIST_URL)
      .flush(aPage([aCustomer(1, 'Acme Ltd.', { email: 'buyer@acme.test', document: '12.345' })]));
    await fixture.whenStable();
    fixture.detectChanges();
    return { fixture, httpMock, element: fixture.nativeElement as HTMLElement };
  }

  function fill(id: string, value: string): void {
    const field = document.querySelector<HTMLInputElement>(`[id="${id}"]`)!;
    field.value = value;
    field.dispatchEvent(new Event('input'));
  }

  it('lists the customers, read-only without customers:write', async () => {
    const { element } = await setup([Permission.CustomersRead]);

    const row = element.querySelector('table[aria-label="Customers"] tbody tr')!;
    expect(row.textContent).toContain('buyer@acme.test');
    expect(row.textContent).toContain('12.345');
    expect(button(element, 'New customer')).toBeUndefined();
  });

  it('creates a customer, leaving out what was left empty', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.CustomersRead,
      Permission.CustomersWrite,
    ]);

    button(element, 'New customer')!.click();
    await fixture.whenStable();
    fill('customer-name', ' Globex ');
    button(dialog('New customer')!, 'Create customer')!.click();
    const create = httpMock.expectOne('api/v1/customers');
    expect(create.request.body).toEqual({
      name: 'Globex',
      email: null,
      document: null,
      archived: false,
    });
    create.flush(aCustomer(2, 'Globex'));
    await settle();
    httpMock.expectOne(LIST_URL).flush(aPage([aCustomer(2, 'Globex')]));

    expect(toastTitles()).toEqual(['Saved Globex']);
  });
});
