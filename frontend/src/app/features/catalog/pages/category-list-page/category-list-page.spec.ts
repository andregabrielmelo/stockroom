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

const LIST_URL = 'api/v1/categories?page=1&limit=10&archived=false';

describe('CategoryListPage', () => {
  afterEach(() => clearToasts());

  async function setup(permissions: string[]) {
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
    httpMock.expectOne(LIST_URL).flush(aPage([aCategory(1, 'Peripherals')]));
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
  });

  it('archives a category from its dialog, with the version it started from', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.CategoriesRead,
      Permission.CategoriesWrite,
    ]);

    button(element, 'Edit Peripherals')!.click();
    await fixture.whenStable();
    document.querySelector<HTMLButtonElement>('#category-archived')!.click();
    button(dialog('Edit category')!, 'Save')!.click();
    const update = httpMock.expectOne('api/v1/categories/1');
    expect(update.request.body).toEqual({ name: 'Peripherals', archived: true, version: 0 });
    update.flush(aCategory(1, 'Peripherals', { archived: true, version: 1 }));
    await settle();
    httpMock.expectOne(LIST_URL).flush(aPage([]));
    await fixture.whenStable();

    expect(toastTitles()).toEqual(['Saved Peripherals']);
  });
});
