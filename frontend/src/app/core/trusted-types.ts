interface TrustedTypesFactory {
  createPolicy(name: string, rules: { createScriptURL(url: string): string }): unknown;
}

/**
 * La CSP impose Trusted Types. Seul besoin de l'application : enregistrer le service worker d'Angular.
 * La politique « default » n'admet donc que cette URL, sur notre origine.
 */
export function installTrustedTypesPolicy(): void {
  const factory = (globalThis as { trustedTypes?: TrustedTypesFactory }).trustedTypes;
  factory?.createPolicy('default', {
    createScriptURL(url: string): string {
      const target = new URL(url, document.baseURI);
      if (target.href !== new URL('ngsw-worker.js', document.baseURI).href) {
        throw new TypeError('URL de script refusée');
      }
      return url;
    },
  });
}
