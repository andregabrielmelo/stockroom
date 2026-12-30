import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { StockService } from './stock-service';
import { aPage } from '../../../shared/testing/page';

describe('StockService', () => {
  function setup() {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    return {
      service: TestBed.inject(StockService),
      httpMock: TestBed.inject(HttpTestingController),
    };
  }

  it('lists one product’s movements of one type', () => {
    const { service, httpMock } = setup();

    service
      .list({ page: 1, perPage: 20, sort: '-id', q: 'lost' }, { productId: 7, type: 'adjustment' })
      .subscribe();

    httpMock
      .expectOne(
        'api/v1/stock-movements?page=1&limit=20&sort=-id&q=lost&expand=product&product_id=7&type=adjustment',
      )
      .flush(aPage([]));
  });
});
