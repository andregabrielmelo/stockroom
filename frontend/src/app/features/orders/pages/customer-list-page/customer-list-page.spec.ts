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

const LIST_URL = 'api/customers?page=1&limit=10';
const DELETED_URL = `${LIST_URL}&deleted=true`;

describe('CustomerListPage', () => {
  afterEach(() => clearToasts());

  async function setup(permissions: string[], deleted = false) {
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
    if (deleted) {
      fixture.componentRef.setInput('deleted', true);
    }
    TestBed.tick();
    httpMock.expectOne(deleted ? DELETED_URL : LIST_URL).flush(
      aPage([
        aCustomer(1, 'Acme Ltd.', {
          email: 'buyer@acme.test',
          document: '12.345',
          deleted_at: deleted ? '2026-12-29T11:00:00+00:00' : null,
        }),
      ]),
    );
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

  it('deletes a customer once confirmed, then reloads the list', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.CustomersRead,
      Permission.CustomersWrite,
    ]);

    button(element, 'Delete Acme Ltd.')!.click();
    await fixture.whenStable();
    button(dialog('Delete Acme Ltd.?')!, 'Delete')!.click();
    const remove = httpMock.expectOne('api/customers/1');
    expect(remove.request.method).toBe('DELETE');
    remove.flush(null, { status: 204, statusText: 'No Content' });
    await settle();
    httpMock.expectOne(LIST_URL).flush(aPage([]));

    expect(toastTitles()).toEqual(['Deleted Acme Ltd.']);
  });

  it('restores a deleted customer from the deleted ones', async () => {
    const { fixture, httpMock, element } = await setup(
      [Permission.CustomersRead, Permission.CustomersWrite],
      true,
    );

    expect(element.querySelector<HTMLInputElement>('#customers-deleted')).not.toBeNull();
    expect(button(element, 'Edit Acme Ltd.')).toBeUndefined();
    button(element, 'Restore Acme Ltd.')!.click();
    const restore = httpMock.expectOne('api/customers/1/restore');
    expect(restore.request.method).toBe('POST');
    restore.flush(aCustomer(1, 'Acme Ltd.', { version: 2 }));
    await settle();
    httpMock.expectOne(DELETED_URL).flush(aPage([]));
    await fixture.whenStable();
    fixture.detectChanges();

    expect(element.textContent).toContain('No deleted customers.');
    expect(toastTitles()).toEqual(['Restored Acme Ltd.']);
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
    const create = httpMock.expectOne('api/customers');
    expect(create.request.body).toEqual({
      name: 'Globex',
      email: null,
      document: null,
    });
    create.flush(aCustomer(2, 'Globex'));
    await settle();
    httpMock.expectOne(LIST_URL).flush(aPage([aCustomer(2, 'Globex')]));

    expect(toastTitles()).toEqual(['Saved Globex']);
  });
});
