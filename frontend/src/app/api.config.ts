import { InjectionToken } from '@angular/core';

/**
 * Base URL of the PHP REST API. In Docker/EC2 nginx proxies /api to the
 * backend-php container; `ng serve` proxies /api to localhost:8000.
 */
export const API_BASE_URL = new InjectionToken<string>('API_BASE_URL', {
  providedIn: 'root',
  factory: () => '/api',
});
