import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { catchError, throwError } from 'rxjs';
import { API_BASE_URL } from './api.config';
import { AuthService } from './auth.service';

/** Adds the bearer token to API calls and signs out when the token is rejected. */
export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const auth = inject(AuthService);
  const base = inject(API_BASE_URL);
  const token = auth.token();
  const isApi = req.url.startsWith(base);
  const request = token && isApi
    ? req.clone({ setHeaders: { Authorization: `Bearer ${token}` } })
    : req;

  return next(request).pipe(
    catchError((err: unknown) => {
      if (isApi && token && err instanceof HttpErrorResponse && err.status === 401) {
        auth.clear();
      }
      return throwError(() => err);
    }),
  );
};
