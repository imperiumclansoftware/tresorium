import { HttpErrorResponse, HttpResourceRef } from '@angular/common/http';
import { Signal, linkedSignal } from '@angular/core';

/** Dernière valeur reçue : garde l'ancien résultat à l'écran pendant un rechargement (pas de clignotement). */
export function latest<T>(resource: HttpResourceRef<T | undefined>): Signal<T | undefined> {
  return linkedSignal<T | undefined, T | undefined>({
    source: () => (resource.hasValue() ? (resource.value() as T | undefined) : undefined),
    computation: (value, previous) => value ?? previous?.value,
  });
}

/** Message d'erreur fourni par l'API, sinon message générique. */
export function errorMessage(error: unknown): string {
  if (error instanceof HttpErrorResponse) {
    if (error.status === 0) return 'Serveur injoignable. Vérifiez votre connexion.';
    const body = error.error as { error?: unknown; violations?: { title?: unknown }[] } | null;
    if (typeof body?.error === 'string') return body.error;
    const violation = body?.violations?.[0]?.title;
    if (typeof violation === 'string') return violation;
  }
  return 'L’opération a échoué. Réessayez.';
}
