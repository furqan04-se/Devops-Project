import { TestBed } from '@angular/core/testing';
import { HttpErrorResponse, provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { AccountPanel } from './account-panel';

describe('AccountPanel', () => {
  let http: HttpTestingController;

  beforeEach(async () => {
    localStorage.clear();
    await TestBed.configureTestingModule({
      imports: [AccountPanel],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
    http = TestBed.inject(HttpTestingController);
  });

  it('shows the login form when signed out', async () => {
    const fixture = TestBed.createComponent(AccountPanel);
    await fixture.whenStable();
    const el = fixture.nativeElement as HTMLElement;
    expect(el.querySelector('form.auth')).not.toBeNull();
    expect(el.textContent).toContain('Sign in to save predictions');
  });

  it('signs in and then loads the prediction history', async () => {
    const fixture = TestBed.createComponent(AccountPanel);
    await fixture.whenStable();
    const panel = fixture.componentInstance;
    panel.email = 'ada@example.com';
    panel.password = 'secret123';
    panel.submit();
    http.expectOne('/api/auth/login').flush({ user: { id: 1, name: 'Ada', email: 'ada@example.com' }, token: 't' });
    await fixture.whenStable();
    http.expectOne('/api/predictions').flush({
      total: 1,
      items: [{ id: 3, record_id: null, prediction: 1, label: 'satisfied', satisfied_probability: 0.9,
        counterfactual_status: 'already_satisfied', created_at: '2026-12-19T00:00:00+00:00' }],
    });
    fixture.detectChanges();
    const el = fixture.nativeElement as HTMLElement;
    expect(el.textContent).toContain('Signed in as');
    expect(el.querySelectorAll('table.history tbody tr').length).toBe(1);
    http.verify();
  });

  it('formats API validation errors', () => {
    const err = new HttpErrorResponse({ status: 422, error: { error: 'Validation failed', fields: { password: 'Too short.' } } });
    expect(AccountPanel.message(err)).toBe('Too short.');
    expect(AccountPanel.message(new HttpErrorResponse({ status: 0 }))).toContain('network error');
  });
});
