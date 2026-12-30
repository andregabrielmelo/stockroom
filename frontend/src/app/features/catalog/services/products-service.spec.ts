import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ProductsService } from './products-service';
import { aPage } from '../../../shared/testing/page';

describe('ProductsService', () => {
  function setup() {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    return {
      service: TestBed.inject(ProductsService),
      httpMock: TestBed.inject(HttpTestingController),
    };
  }

  it('asks for active products with their category by default', () => {
    const { service, httpMock } = setup();

    service.list({ page: 1, perPage: 10 }).subscribe();

    httpMock
      .expectOne('api/v1/products?page=1&limit=10&expand=category&archived=false')
      .flush(aPage([]));
    httpMock.verify();
  });

  it('sends the filters with the API names', () => {
    const { service, httpMock } = setup();

    service
      .list(
        { page: 2, perPage: 20, sort: '-unit_price', q: 'cable' },
        { categoryId: 3, lowStock: true, archived: true },
      )
      .subscribe();

    httpMock
      .expectOne(
        'api/v1/products?page=2&limit=20&sort=-unit_price&q=cable&expand=category&archived=true&category_id=3&low_stock=true',
      )
      .flush(aPage([]));
    httpMock.verify();
  });

  it('creates, and changes with the version', () => {
    const { service, httpMock } = setup();
    const request = {
      sku: 'KB-1',
      name: 'Keyboard',
      category_id: 1,
      unit_price: '10.00',
      min_stock: 2,
    };

    service.create(request).subscribe();
    const create = httpMock.expectOne('api/v1/products');
    expect(create.request.method).toBe('POST');
    expect(create.request.body).toEqual(request);
    create.flush({});

    service.update(7, { name: 'Keyboard 2', version: 3 }).subscribe();
    const update = httpMock.expectOne('api/v1/products/7');
    expect(update.request.method).toBe('PATCH');
    expect(update.request.body).toEqual({ name: 'Keyboard 2', version: 3 });
    update.flush({});
    httpMock.verify();
  });
});
