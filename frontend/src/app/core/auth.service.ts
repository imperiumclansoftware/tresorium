import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Observable, catchError, map, of, switchMap, tap } from 'rxjs';
import { Role } from './models';

export interface Profile {
  readonly displayName: string;
}

export interface CurrentUser extends Profile {
  readonly id: string; // UUID opaque : ni généré ni interprété côté client
  readonly email: string;
  readonly role: Role;
}

/**
 * État d'authentification en mémoire uniquement (signal).
 * Jamais de jeton ni de donnée personnelle dans localStorage / sessionStorage.
 */
@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly user = signal<CurrentUser | null>(null);

  readonly currentUser = this.user.asReadonly();
  readonly isAuthenticated = computed(() => this.user() !== null);
  /** Affichage du menu seulement : l'API vérifie le rôle. */
  readonly isAdmin = computed(() => this.user()?.role === 'admin');
  /** Peut modifier la collection. Affichage seulement, comme ci-dessus. */
  readonly canEdit = computed(() => this.user()?.role === 'admin' || this.user()?.role === 'manager');

  /** Recharge la session existante (cookie HttpOnly) au démarrage ou après un rafraîchissement. */
  refresh(): Observable<CurrentUser | null> {
    return this.http.get<CurrentUser>('/api/me').pipe(
      catchError(() => of(null)),
      tap((user) => this.user.set(user)),
    );
  }

  /** Vrai tant qu'aucun compte n'existe (installation à terminer). */
  setupPending(): Observable<boolean> {
    return this.http.get<{ pending: boolean }>('/api/setup').pipe(map((r) => r.pending));
  }

  /** Crée le premier administrateur (code d'installation des journaux du conteneur) ; la session est ouverte. */
  setup(form: { code: string; email: string; displayName: string; password: string }): Observable<CurrentUser | null> {
    return this.http.post('/api/setup', { ...form, email: form.email.trim().toLowerCase() }).pipe(switchMap(() => this.refresh()));
  }

  login(email: string, password: string): Observable<CurrentUser> {
    // Connexion validée avant la première réponse de l'API (gestionnaire de mots de passe) : le cookie CSRF manque encore.
    const ready: Observable<unknown> = document.cookie.includes('XSRF-TOKEN=') ? of(null) : this.http.get('/api/health');
    return ready.pipe(
      switchMap(() => this.http.post<CurrentUser>('/api/login', { email: email.trim().toLowerCase(), password })),
      tap((user) => this.user.set(user)),
    );
  }

  updateProfile(profile: Profile): Observable<CurrentUser> {
    return this.http.put<CurrentUser>('/api/me', profile).pipe(tap((user) => this.user.set(user)));
  }

  updatePassword(current: string, next: string): Observable<void> {
    return this.http.put<undefined>('/api/me/password', { current, new: next });
  }

  logout(): Observable<void> {
    return this.http.post<null>('/api/logout', null).pipe(
      map(() => undefined),
      tap(() => this.user.set(null)),
    );
  }
}
