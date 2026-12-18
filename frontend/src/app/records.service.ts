import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_BASE_URL } from './api.config';

export interface RecordSummary {
  id: number;
  gender: string;
  age: number;
  customer_type: string;
  type_of_travel: string;
  class: string;
  flight_distance: number;
  satisfaction: string;
}

export interface RecordPage {
  total: number;
  limit: number;
  offset: number;
  items: RecordSummary[];
}

export interface RecordDetail {
  id: number;
  satisfaction: string;
  features: Record<string, string | number>;
}

@Injectable({ providedIn: 'root' })
export class RecordsService {
  private http = inject(HttpClient);
  private base = inject(API_BASE_URL);

  list(limit = 10, offset = 0, satisfaction = ''): Observable<RecordPage> {
    let params = new HttpParams().set('limit', limit).set('offset', offset);
    if (satisfaction) params = params.set('satisfaction', satisfaction);
    return this.http.get<RecordPage>(`${this.base}/records`, { params });
  }

  get(id: number): Observable<RecordDetail> {
    return this.http.get<RecordDetail>(`${this.base}/records/${id}`);
  }
}
