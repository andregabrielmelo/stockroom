import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Router, provideRouter } from '@angular/router';
import { vi } from 'vitest';
import { CategoryListPage } from './category-list-page';
import { aCategory } from '../../testing/catalog-fixtures';
import { aPage } from '../../../../shared/testing/page';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { Permission } from '../../../../core/enums/permissions';
import { button, dialog } from '../../../../shared/testing/overlay';
import { settle } from '../../../../shared/testing/settle';
import { clearToasts, toastTitles } from '../../../../shared/testing/toasts';

const LIST_URL = 'api/categories?page=1&limit=10';
const DELETED_URL = `${LIST_URL}&deleted=true`;

describe('CategoryListPage', () => {
  afterEach(() => clearToasts());

  async function setup(permissions: string[], deleted = false) {
    TestBed.configureTestingModule({
      imports: [CategoryListPage],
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
    const fixture = TestBed.createComponent(CategoryListPage);
    const httpMock = TestBed.inject(HttpTestingController);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    if (deleted) {
      fixture.componentRef.setInput('deleted', true);
    }
    TestBed.tick();
    httpMock.expectOne(deleted ? DELETED_URL : LIST_URL).flush(
      aPage([
        aCategory(1, 'Peripherals', {
          deleted_at: deleted ? '2026-12-29T11:00:00+00:00' : null,
        }),
      ]),
    );
    await fixture.whenStable();
    fixture.detectChanges();
    return { fixture, httpMock, navigate, element: fixture.nativeElement as HTMLElement };
  }

  it('lists the categories, read-only without categories:write', async () => {
    const { element } = await setup([Permission.CategoriesRead]);

    expect(element.querySelector('table[aria-label="Categories"]')?.textContent).toContain(
      'Peripherals',
    );
    expect(button(element, 'New category')).toBeUndefined();
  });

  it('renames a category from its dialog, with the version it started from', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.CategoriesRead,
      Permission.CategoriesWrite,
    ]);

    button(element, 'Edit Peripherals')!.click();
    await fixture.whenStable();
    expect(document.querySelector('#category-archived')).toBeNull();
    const name = document.querySelector<HTMLInputElement>('#category-name')!;
    name.value = 'Accessories';
    name.dispatchEvent(new Event('input'));
    button(dialog('Edit category')!, 'Save')!.click();
    const update = httpMock.expectOne('api/categories/1');
    expect(update.request.body).toEqual({ name: 'Accessories', version: 0 });
    update.flush(aCategory(1, 'Accessories', { version: 1 }));
    await settle();
    httpMock.expectOne(LIST_URL).flush(aPage([]));
    await fixture.whenStable();

    expect(toastTitles()).toEqual(['Saved Accessories']);
  });

  it('deletes a category once confirmed, then reloads the list', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.CategoriesRead,
      Permission.CategoriesWrite,
    ]);

    button(element, 'Delete Peripherals')!.click();
    await fixture.whenStable();
    httpMock.expectNone('api/categories/1');
    button(dialog('Delete Peripherals?')!, 'Delete')!.click();
    const remove = httpMock.expectOne('api/categories/1');
    expect(remove.request.method).toBe('DELETE');
    remove.flush(null, { status: 204, statusText: 'No Content' });
    await settle();
    httpMock.expectOne(LIST_URL).flush(aPage([]));
    await fixture.whenStable();
    fixture.detectChanges();

    expect(element.textContent).toContain('No categories yet.');
    expect(toastTitles()).toEqual(['Deleted Peripherals']);
  });

  it('puts the deleted filter in the URL', async () => {
    const { element, navigate } = await setup([Permission.CategoriesRead]);

    element.querySelector<HTMLButtonElement>('#categories-deleted')!.click();

    expect(navigate).toHaveBeenCalledWith(
      [],
      expect.objectContaining({ queryParams: { deleted: 'true', page: null } }),
    );
  });

  it('restores a deleted category from the deleted ones', async () => {
    const { fixture, httpMock, element } = await setup(
      [Permission.CategoriesRead, Permission.CategoriesWrite],
      true,
    );

    expect(button(element, 'Edit Peripherals')).toBeUndefined();
    expect(button(element, 'Delete Peripherals')).toBeUndefined();
    button(element, 'Restore Peripherals')!.click();
    const restore = httpMock.expectOne('api/categories/1/restore');
    expect(restore.request.method).toBe('POST');
    restore.flush(aCategory(1, 'Peripherals', { version: 2 }));
    await settle();
    httpMock.expectOne(DELETED_URL).flush(aPage([]));
    await fixture.whenStable();
    fixture.detectChanges();

    expect(element.textContent).toContain('No deleted categories.');
    expect(toastTitles()).toEqual(['Restored Peripherals']);
  });

  it('explains a failed restore above the list', async () => {
    const { fixture, httpMock, element } = await setup(
      [Permission.CategoriesRead, Permission.CategoriesWrite],
      true,
    );

    button(element, 'Restore Peripherals')!.click();
    httpMock
      .expectOne('api/categories/1/restore')
      .flush(
        { message: 'Someone else changed this item. Reload it and try again.' },
        { status: 409, statusText: 'Conflict' },
      );
    await fixture.whenStable();
    fixture.detectChanges();

    expect(element.querySelector('[role="alert"]')?.textContent).toContain(
      'Someone else changed this item.',
    );
  });
});
