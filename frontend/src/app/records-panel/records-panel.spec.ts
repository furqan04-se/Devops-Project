import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { RecordsPanel } from './records-panel';
import { RecordDetail } from '../records.service';

describe('RecordsPanel', () => {
  let http: HttpTestingController;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [RecordsPanel],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
    http = TestBed.inject(HttpTestingController);
  });

  it('renders records and emits the selected record', async () => {
    const fixture = TestBed.createComponent(RecordsPanel);
    http.expectOne((r) => r.url === '/api/records').flush({
      total: 1, limit: 8, offset: 0,
      items: [{ id: 7, gender: 'Male', age: 30, customer_type: 'Loyal Customer',
        type_of_travel: 'Business travel', class: 'Business', flight_distance: 900, satisfaction: 'satisfied' }],
    });
    await fixture.whenStable();
    fixture.detectChanges();
    const el = fixture.nativeElement as HTMLElement;
    expect(el.querySelectorAll('tbody tr').length).toBe(1);

    let emitted: RecordDetail | null = null;
    fixture.componentInstance.useRecord.subscribe((r) => (emitted = r));
    fixture.componentInstance.view(7);
    http.expectOne('/api/records/7').flush({ id: 7, satisfaction: 'satisfied', features: { Age: 30 } });
    fixture.detectChanges();
    (el.querySelector('.detail .go') as HTMLButtonElement).click();
    expect(emitted).not.toBeNull();
    expect(emitted!.id).toBe(7);
    http.verify();
  });

  it('shows an error when the API is unreachable', async () => {
    const fixture = TestBed.createComponent(RecordsPanel);
    http.expectOne((r) => r.url === '/api/records').flush(null, { status: 502, statusText: 'Bad Gateway' });
    await fixture.whenStable();
    fixture.detectChanges();
    expect((fixture.nativeElement as HTMLElement).textContent).toContain('Could not load records');
  });
});
