export interface NavItem {
  readonly path: string;
  readonly label: string;
  readonly icon: string;
  /** Libellé court dans la barre du bas ; les autres pages sont dans « Plus ». */
  readonly mobile?: string;
}

/** Une seule liste pour la barre latérale, la barre du bas et la page « Plus ». */
export const NAV: readonly NavItem[] = [
  { path: '/', label: 'Accueil', icon: 'house', mobile: 'Accueil' },
  { path: '/collection', label: 'Collection', icon: 'library-big', mobile: 'Collection' },
  { path: '/scanner', label: 'Scanner', icon: 'scan-barcode', mobile: 'Scanner' },
  { path: '/prets', label: 'Prêts', icon: 'handshake', mobile: 'Prêts' },
  { path: '/series', label: 'Séries', icon: 'layers' },
  { path: '/souhaits', label: 'Souhaits', icon: 'heart' },
  { path: '/rangements', label: 'Rangements', icon: 'archive' },
];
