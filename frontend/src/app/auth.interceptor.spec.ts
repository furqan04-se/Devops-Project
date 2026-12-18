import { TestBed } from '@angular/core/testing';
import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { authInterceptor } from './auth.interceptor';
import { AuthService } from './auth.service';

describe('authInterceptor', () => {
  let http: HttpTestingController;
  let client: HttpClient;
  let auth: AuthService;

  beforeEach(() => {
    localStorage.setItem('airline.auth', JSON.stringify({
      user: { id: 1, name: 'Ada', email: 'ada@example.com' }, token: 'tok',
    }));
    TestBed.configureTestingModule({
      providers: [provideHttpClient(withInterceptors([authInterceptor])), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
    client = TestBed.inject(HttpClient);
    auth = TestBed.inject(AuthService);
  });

  afterEach(() => {
    http.verify();
    localStorage.clear();
  });

  it('adds the bearer token to API requests only', () => {
    client.get('/api/predictions').subscribe();
    client.get('insights.json').subscribe();
    expect(http.expectOne('/api/predictions').request.headers.get('Authorization')).toBe('Bearer tok');
    expect(http.expectOne('insights.json').request.headers.has('Authorization')).toBe(false);
  });

  it('signs out when the API rejects the token', () => {
    client.get('/api/predictions').subscribe({ error: () => undefined });
    http.expectOne('/api/predictions').flush({ error: 'expired' }, { status: 401, statusText: 'Unauthorized' });
    expect(auth.isLoggedIn()).toBe(false);
  });
});
