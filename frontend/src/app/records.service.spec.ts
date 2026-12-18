import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { RecordsService } from './records.service';

describe('RecordsService', () => {
  let http: HttpTestingController;
  let service: RecordsService;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    service = TestBed.inject(RecordsService);
  });

  afterEach(() => http.verify());

  it('lists records with paging and filter params', () => {
    service.list(5, 10, 'satisfied').subscribe((page) => expect(page.total).toBe(100));
    const req = http.expectOne((r) => r.url === '/api/records');
    expect(req.request.params.get('limit')).toBe('5');
    expect(req.request.params.get('offset')).toBe('10');
    expect(req.request.params.get('satisfaction')).toBe('satisfied');
    req.flush({ total: 100, limit: 5, offset: 10, items: [] });
  });

  it('omits an empty filter', () => {
    service.list().subscribe();
    const req = http.expectOne((r) => r.url === '/api/records');
    expect(req.request.params.has('satisfaction')).toBe(false);
    req.flush({ total: 0, limit: 10, offset: 0, items: [] });
  });

  it('fetches record details by id', () => {
    service.get(70172).subscribe((r) => expect(r.features['Age']).toBe(13));
    http.expectOne('/api/records/70172').flush({ id: 70172, satisfaction: 'satisfied', features: { Age: 13 } });
  });
});
