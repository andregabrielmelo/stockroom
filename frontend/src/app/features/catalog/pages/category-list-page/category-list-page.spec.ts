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
import { button, dialog, menuItemNames, rowAction } from '../../../../shared/testing/overlay';
import { settle } from '../../../../shared/testing/settle';
import { clearToasts, toastTitles } from '../../../../shared/testing/toasts';

const LIST_URL = 'api/v1/categories?page=1&limit=10&deleted=false';

describe('CategoryListPage', () => {
  afterEach(() => clearToasts());

  async function setup(permissions: string[], categories = [aCategory(1, 'Peripherals')]) {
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
    vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    TestBed.tick();
    httpMock.expectOne(LIST_URL).flush(aPage(categories));
    await fixture.whenStable();
    fixture.detectChanges();
    return { fixture, httpMock, element: fixture.nativeElement as HTMLElement };
  }

  it('lists the categories, read-only without categories:write', async () => {
    const { element } = await setup([Permission.CategoriesRead]);

    expect(element.querySelector('table[aria-label="Categories"]')?.textContent).toContain(
      'Peripherals',
    );
    expect(button(element, 'New category')).toBeUndefined();
    expect(button(element, 'Actions for Peripherals')).toBeUndefined();
  });

  it('renames a category from its dialog, with the version it started from', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.CategoriesRead,
      Permission.CategoriesWrite,
    ]);

    (await rowAction(element, 'Peripherals', 'Edit'))!.click();
    await fixture.whenStable();
    button(dialog('Edit category')!, 'Save')!.click();
    const update = httpMock.expectOne('api/v1/categories/1');
    expect(update.request.body).toEqual({ name: 'Peripherals', version: 0 });
    update.flush(aCategory(1, 'Peripherals', { version: 1 }));
    await settle();
    httpMock.expectOne(LIST_URL).flush(aPage([]));
    await fixture.whenStable();

    expect(toastTitles()).toEqual(['Saved Peripherals']);
  });

  it('deletes a category once confirmed, then reloads the page', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.CategoriesRead,
      Permission.CategoriesWrite,
    ]);

    const deleteItem = await rowAction(element, 'Peripherals', 'Delete');
    expect(menuItemNames()).toEqual(['Edit', 'Delete']);
    deleteItem!.click();
    await fixture.whenStable();
    httpMock.expectNone('api/v1/categories/1');
    button(dialog('Delete Peripherals?')!, 'Delete')!.click();
    const remove = httpMock.expectOne('api/v1/categories/1');
    expect(remove.request.method).toBe('DELETE');
    remove.flush(null, { status: 204, statusText: 'No Content' });
    TestBed.tick();
    httpMock.expectOne(LIST_URL).flush(aPage([]));
    await fixture.whenStable();

    expect(toastTitles()).toEqual(['Deleted Peripherals']);
  });

  it('restores a deleted category with categories:restore', async () => {
    const { fixture, httpMock, element } = await setup(
      [Permission.CategoriesRead, Permission.CategoriesRestore],
      [aCategory(1, 'Peripherals', { deleted_at: '2026-12-30T15:00:00+00:00' })],
    );

    expect(element.textContent).toContain('Deleted');
    const restoreItem = await rowAction(element, 'Peripherals', 'Restore');
    expect(menuItemNames()).toEqual(['Restore']);
    restoreItem!.click();
    const restore = httpMock.expectOne('api/v1/categories/1/restore');
    expect(restore.request.method).toBe('POST');
    restore.flush(aCategory(1, 'Peripherals', { version: 2 }));
    TestBed.tick();
    httpMock.expectOne(LIST_URL).flush(aPage([aCategory(1, 'Peripherals')]));
    await fixture.whenStable();

    expect(toastTitles()).toEqual(['Restored Peripherals']);
  });

  it('offers no restore without categories:restore', async () => {
    const { element } = await setup(
      [Permission.CategoriesRead, Permission.CategoriesWrite],
      [aCategory(1, 'Peripherals', { deleted_at: '2026-12-30T15:00:00+00:00' })],
    );

    expect(button(element, 'Actions for Peripherals')).toBeUndefined();
  });
});
