import { Component, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { FEATURES, Feature, SAMPLES } from './feature-schema';
import {
  InsightsResponse,
  PredictionResponse,
  PredictionService,
} from './prediction.service';
import { AuthService } from './auth.service';
import { RecordDetail } from './records.service';
import { AccountPanel } from './account-panel/account-panel';
import { RecordsPanel } from './records-panel/records-panel';

type FormValue = string | number | null;

@Component({
  selector: 'app-root',
  standalone: true,
  imports: [CommonModule, FormsModule, AccountPanel, RecordsPanel],
  templateUrl: './app.html',
  styleUrl: './app.css',
})
export class App {
  readonly ratingSteps = [0, 1, 2, 3, 4, 5];
  readonly samples = SAMPLES;
  readonly profileFields = FEATURES.filter((f) => f.group === 'profile');
  readonly ratingFields = FEATURES.filter((f) => f.group === 'rating');

  values: Record<string, FormValue> = {};
  loading = signal(false);
  error = signal('');
  ageError = signal('');
  result = signal<PredictionResponse | null>(null);
  insights = signal<InsightsResponse | null>(null);
  selectedGroup = signal('All passengers');
  /** Catalog record currently loaded into the form, if any. */
  recordId = signal<number | null>(null);
  /** Incremented after each prediction so the history panel reloads. */
  historyVersion = signal(0);

  readonly auth = inject(AuthService);

  readonly satisfiedPct = computed(() => {
    const r = this.result();
    if (!r) return 0;
    return r.satisfied_probability ?? r.probabilities?.[1] ?? 0;
  });
  readonly isSatisfied = computed(() => {
    const r = this.result();
    return r?.prediction === 1 || r?.prediction === '1';
  });
  readonly activeGroup = computed(() =>
    this.insights()?.groups.find((g) => g.group === this.selectedGroup()) ?? null
  );
  readonly maxGroupRate = computed(() =>
    Math.max(0.01, ...(this.activeGroup()?.features.map((f) => f.flip_rate) ?? [0]))
  );

  private api = inject(PredictionService);

  constructor() {
    this.reset();
    this.api.insights().subscribe({
      next: (data) => this.insights.set(data),
      error: () => this.insights.set(null),
    });
  }

  reset() {
    for (const field of FEATURES) this.values[field.name] = null;
    this.result.set(null);
    this.error.set('');
    this.ageError.set('');
    this.recordId.set(null);
  }

  useRecord(record: RecordDetail) {
    this.reset();
    Object.assign(this.values, record.features);
    this.recordId.set(record.id);
    setTimeout(() =>
      document.getElementById('predict-form')?.scrollIntoView({ behavior: 'smooth' }));
  }

  loadSample(index: number) {
    this.reset();
    Object.assign(this.values, this.samples[index].values);
  }

  setRating(field: Feature, value: number) {
    this.values[field.name] = value;
  }

  validateAge() {
    const value = this.values['Age'];
    if (value === null || value === '') {
      this.ageError.set('');
      return;
    }
    const age = Number(value);
    this.ageError.set(
      Number.isFinite(age) && age < 7
        ? 'Age is not suitable. The minimum age is 7.'
        : ''
    );
  }

  barWidth(value: number, max = 1) {
    return `${Math.max(0, Math.min(1, value / max)) * 100}%`;
  }

  submit() {
    this.error.set('');
    this.result.set(null);
    this.validateAge();
    if (this.ageError()) {
      this.error.set(this.ageError());
      return;
    }
    const payload: Record<string, string | number> = {};
    for (const field of FEATURES) {
      const value = this.values[field.name];
      if (value === null || value === '') {
        this.error.set(`Enter a value for ${field.label}`);
        return;
      }
      if (field.kind === 'number') {
        const numeric = Number(value);
        if (!Number.isFinite(numeric)) {
          this.error.set(`Invalid number for ${field.label}`);
          return;
        }
        if ((field.min !== undefined && numeric < field.min) ||
            (field.max !== undefined && numeric > field.max)) {
          this.error.set(`Out-of-range value for ${field.label}`);
          return;
        }
        payload[field.name] = numeric;
      } else {
        payload[field.name] = String(value);
      }
    }
    this.loading.set(true);
    const recordId = this.recordId();
    this.api.predict(recordId === null ? payload : { ...payload, record_id: recordId }).subscribe({
      next: (r) => {
        this.result.set(r);
        this.selectedGroup.set(`${payload['Type of Travel']} · ${payload['Customer Type']}`);
        this.loading.set(false);
        this.historyVersion.update((v) => v + 1);
        setTimeout(() =>
          document.getElementById('result')?.scrollIntoView({ behavior: 'smooth' }));
      },
      error: (err) => {
        this.error.set(`API error ${err.status || ''}: ` +
          (err.error?.error || err.message || 'Check that the PHP API is running'));
        this.loading.set(false);
      },
    });
  }
}
