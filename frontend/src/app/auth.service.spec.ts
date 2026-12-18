import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { AuthService } from './auth.service';

describe('AuthService', () => {
  let http: HttpTestingController;
  const user = { id: 1, name: 'Ada', email: 'ada@example.com' };

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('logs in against the PHP API and persists the token', () => {
    const auth = TestBed.inject(AuthService);
    auth.login('ada@example.com', 'secret123').subscribe();

    const req = http.expectOne('/api/auth/login');
    expect(req.request.method).toBe('POST');
    expect(req.request.body).toEqual({ email: 'ada@example.com', password: 'secret123' });
    req.flush({ user, token: 'tok' });

    expect(auth.isLoggedIn()).toBe(true);
    expect(auth.user()?.name).toBe('Ada');
    expect(JSON.parse(localStorage.getItem('airline.auth') ?? '{}').token).toBe('tok');
  });

  it('registers a new account', () => {
    const auth = TestBed.inject(AuthService);
    auth.register('Ada', 'ada@example.com', 'secret123').subscribe();
    const req = http.expectOne('/api/auth/register');
    expect(req.request.body.name).toBe('Ada');
    req.flush({ user, token: 'tok' });
    expect(auth.token()).toBe('tok');
  });

  it('restores a saved session and clears it on logout', () => {
    localStorage.setItem('airline.auth', JSON.stringify({ user, token: 'saved' }));
    const auth = TestBed.inject(AuthService);
    expect(auth.token()).toBe('saved');

    auth.logout();
    http.expectOne('/api/auth/logout').flush(null);
    expect(auth.isLoggedIn()).toBe(false);
    expect(localStorage.getItem('airline.auth')).toBeNull();
  });

  it('ignores a corrupted saved session', () => {
    localStorage.setItem('airline.auth', '{not json');
    const auth = TestBed.inject(AuthService);
    expect(auth.isLoggedIn()).toBe(false);
  });
});
