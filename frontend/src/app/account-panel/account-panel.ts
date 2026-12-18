import { Component, effect, inject, input, signal } from '@angular/core';
import { DatePipe, PercentPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { HttpErrorResponse } from '@angular/common/http';
import { AuthService } from '../auth.service';
import { HistoryItem, PredictionService } from '../prediction.service';

type Mode = 'login' | 'register';

@Component({
  selector: 'app-account-panel',
  imports: [FormsModule, DatePipe, PercentPipe],
  templateUrl: './account-panel.html',
  styleUrl: './account-panel.css',
})
export class AccountPanel {
  /** Bumped by the parent after each prediction so the history reloads. */
  readonly refresh = input(0);

  readonly auth = inject(AuthService);
  private predictions = inject(PredictionService);

  mode = signal<Mode>('login');
  name = '';
  email = '';
  password = '';
  busy = signal(false);
  error = signal('');
  history = signal<HistoryItem[]>([]);

  constructor() {
    effect(() => {
      this.refresh();
      if (this.auth.isLoggedIn()) this.loadHistory();
      else this.history.set([]);
    });
  }

  setMode(mode: Mode): void {
    this.mode.set(mode);
    this.error.set('');
  }

  submit(): void {
    this.error.set('');
    this.busy.set(true);
    const request = this.mode() === 'register'
      ? this.auth.register(this.name, this.email, this.password)
      : this.auth.login(this.email, this.password);
    request.subscribe({
      next: () => {
        this.busy.set(false);
        this.password = '';
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        this.error.set(AccountPanel.message(err));
      },
    });
  }

  logout(): void {
    this.auth.logout();
  }

  loadHistory(): void {
    this.predictions.history().subscribe({
      next: (r) => this.history.set(r.items),
      error: () => this.history.set([]),
    });
  }

  static message(err: HttpErrorResponse): string {
    const body = err.error as { error?: string; fields?: Record<string, string> } | null;
    if (body?.fields) return Object.values(body.fields).join(' ');
    return body?.error ?? `Request failed (${err.status || 'network error'})`;
  }
}
