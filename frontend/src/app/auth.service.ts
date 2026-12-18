import { Injectable, computed, inject, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, tap } from 'rxjs';
import { API_BASE_URL } from './api.config';

export interface User {
  id: number;
  name: string;
  email: string;
}

export interface AuthResponse {
  user: User;
  token: string;
}

const STORAGE_KEY = 'airline.auth';

@Injectable({ providedIn: 'root' })
export class AuthService {
  private http = inject(HttpClient);
  private base = inject(API_BASE_URL);

  readonly user = signal<User | null>(null);
  readonly token = signal<string | null>(null);
  readonly isLoggedIn = computed(() => this.token() !== null);

  constructor() {
    const saved = localStorage.getItem(STORAGE_KEY);
    if (saved) {
      try {
        const parsed = JSON.parse(saved) as AuthResponse;
        this.user.set(parsed.user);
        this.token.set(parsed.token);
      } catch {
        localStorage.removeItem(STORAGE_KEY);
      }
    }
  }

  register(name: string, email: string, password: string): Observable<AuthResponse> {
    return this.http
      .post<AuthResponse>(`${this.base}/auth/register`, { name, email, password })
      .pipe(tap((r) => this.store(r)));
  }

  login(email: string, password: string): Observable<AuthResponse> {
    return this.http
      .post<AuthResponse>(`${this.base}/auth/login`, { email, password })
      .pipe(tap((r) => this.store(r)));
  }

  logout(): void {
    if (this.token()) {
      this.http.post(`${this.base}/auth/logout`, {}).subscribe({ error: () => undefined });
    }
    this.clear();
  }

  clear(): void {
    this.user.set(null);
    this.token.set(null);
    localStorage.removeItem(STORAGE_KEY);
  }

  private store(response: AuthResponse): void {
    this.user.set(response.user);
    this.token.set(response.token);
    localStorage.setItem(STORAGE_KEY, JSON.stringify(response));
  }
}
