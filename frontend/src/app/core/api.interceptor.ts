import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';

/** Préfixe des appels API. Angular et l'API sont servis sur le même site (proxy en dev, reverse proxy en prod). */
export const API_PREFIX = '/api/';

/**
 * - n'envoie les credentials (cookie de session) qu'à l'API, jamais à un domaine tiers ;
 * - redirige vers la connexion sur 401 (session expirée).
 * Aucun jeton n'est lu ni stocké côté client : l'authentification repose sur le cookie HttpOnly.
 */
export const apiInterceptor: HttpInterceptorFn = (req, next) => {
  if (!req.url.startsWith(API_PREFIX)) {
    return next(req);
  }

  const router = inject(Router);
  // L'application peut être servie sous un préfixe (aperçu code-server) : l'URL suit alors <base href>.
  const base = new URL(document.baseURI).pathname.replace(/\/$/, '');

  return next(req.clone({ withCredentials: true, url: base + req.url })).pipe(
    catchError((error: unknown) => {
      if (error instanceof HttpErrorResponse && error.status === 401 && !req.url.startsWith(`${API_PREFIX}me`)) {
        void router.navigate(['/login']);
      }
      return throwError(() => error);
    }),
  );
};
