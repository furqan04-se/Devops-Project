import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, catchError } from 'rxjs';
import { API_BASE_URL } from './api.config';

export interface Change {
  feature: string;
  kind: 'rating' | 'delay';
  from: number;
  to: number;
  from_label: string;
  to_label: string;
  increase: number;
  satisfied_probability: number;
}

export interface CounterfactualResponse {
  status: 'found' | 'found_combination' | 'already_satisfied' | 'no_change_found';
  changes: Change[];
}

export interface FeatureImpact {
  feature: string;
  kind: 'rating' | 'delay';
  from_label: string;
  to_label: string;
  satisfied_probability: number;
  uplift: number;
  flips: boolean;
}

export interface PredictionResponse {
  prediction: string | number;
  label?: string;
  task: string;
  probabilities?: number[];
  satisfied_probability?: number;
  disclaimer?: string;
  prediction_id?: number | null;
  record_id?: number | null;
  counterfactual?: CounterfactualResponse;
  feature_impact?: FeatureImpact[];
}

export interface GroupFeatureInsight {
  feature: string;
  flip_rate: number;
  best_fix_share: number;
  avg_uplift: number;
  median_increase: number | null;
}

export interface GroupInsight {
  group: string;
  dissatisfied: number;
  fixable_single_change: number;
  features: GroupFeatureInsight[];
}

export interface InsightsResponse {
  generated: string;
  model: { accuracy: number; f1: number; test_passengers: number };
  predicted_dissatisfied: number;
  groups: GroupInsight[];
}

export interface HistoryItem {
  id: number;
  record_id: number | null;
  prediction: number;
  label: string | null;
  satisfied_probability: number | null;
  counterfactual_status: string | null;
  created_at: string;
}

export interface HistoryResponse {
  items: HistoryItem[];
  total: number;
}

@Injectable({ providedIn: 'root' })
export class PredictionService {
  private http = inject(HttpClient);
  private base = inject(API_BASE_URL);

  /** Sent to the PHP backend, which validates and forwards to the ML service. */
  predict(payload: Record<string, string | number | null>): Observable<PredictionResponse> {
    return this.http.post<PredictionResponse>(`${this.base}/predict`, payload);
  }

  /** Signed-in user's saved predictions. */
  history(): Observable<HistoryResponse> {
    return this.http.get<HistoryResponse>(`${this.base}/predictions`);
  }

  /** Dataset-wide insights from the API, or the bundled static copy. */
  insights(): Observable<InsightsResponse> {
    return this.http.get<InsightsResponse>(`${this.base}/insights`).pipe(
      catchError(() => this.http.get<InsightsResponse>('insights.json'))
    );
  }
}
