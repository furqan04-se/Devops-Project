import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { PredictionService } from './prediction.service';

describe('PredictionService', () => {
  let http: HttpTestingController;
  let service: PredictionService;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    service = TestBed.inject(PredictionService);
  });

  afterEach(() => http.verify());

  it('posts features to the PHP /predict endpoint', () => {
    service.predict({ Age: 26, record_id: 5 }).subscribe((r) => expect(r.label).toBe('satisfied'));
    const req = http.expectOne('/api/predict');
    expect(req.request.method).toBe('POST');
    expect(req.request.body).toEqual({ Age: 26, record_id: 5 });
    req.flush({ prediction: 1, label: 'satisfied', task: 'classification' });
  });

  it('loads the prediction history', () => {
    service.history().subscribe((r) => expect(r.total).toBe(0));
    http.expectOne('/api/predictions').flush({ items: [], total: 0 });
  });

  it('falls back to the bundled insights when the API fails', () => {
    let groups = -1;
    service.insights().subscribe((r) => (groups = r.groups.length));
    http.expectOne('/api/insights').flush({ error: 'down' }, { status: 502, statusText: 'Bad Gateway' });
    http.expectOne('insights.json').flush({ groups: [{}], model: {}, generated: '', predicted_dissatisfied: 0 });
    expect(groups).toBe(1);
  });
});
