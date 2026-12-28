/** Familles d'objets et champs propres : miroir de backend/src/Dto/Details (mêmes noms, mêmes choix). */
export const KIND_KEYS = ['video', 'comic', 'book', 'game', 'music', 'lego', 'statue'] as const;
export type Kind = (typeof KIND_KEYS)[number];

export interface DetailField {
  readonly key: string;
  readonly label: string;
  readonly type: 'text' | 'number' | 'choice' | 'flag';
  readonly choices?: readonly string[];
  readonly unit?: string;
}

export interface KindInfo {
  readonly label: string;
  readonly plural: string;
  readonly icon: string;
  /** Proportions habituelles de la couverture (largeur / hauteur). */
  readonly ratio: number;
  readonly creators: string;
  readonly publisher: string;
  readonly reference: string | null;
  /** Exemple de série ; null si la famille n'en a pas l'usage. */
  readonly series: boolean;
  readonly searchHint: string;
  readonly fields: readonly DetailField[];
}

const text = (key: string, label: string): DetailField => ({ key, label, type: 'text' });
const num = (key: string, label: string, unit?: string): DetailField => ({ key, label, type: 'number', unit });
const flag = (key: string, label: string): DetailField => ({ key, label, type: 'flag' });
const choice = (key: string, label: string, choices: readonly string[]): DetailField => ({ key, label, type: 'choice', choices });

export const BUILD_STATES = ['Scellé', 'À monter', 'En cours', 'Monté', 'Démonté'] as const;

export const KINDS: Record<Kind, KindInfo> = {
  video: {
    label: 'Film ou série', plural: 'Films et séries', icon: 'clapperboard', ratio: 0.7, creators: 'Réalisation', publisher: 'Éditeur', reference: null, series: true, searchHint: 'Titre ou code-barres',
    fields: [choice('support', 'Support', ['DVD', 'Blu-ray', 'Blu-ray 4K', 'VHS']), text('edition', 'Édition'), text('season', 'Saison'), num('runtime', 'Durée', 'min'), text('cast', 'Avec'), flag('boxSet', 'Coffret')],
  },
  comic: {
    label: 'BD, manga ou comics', plural: 'BD et mangas', icon: 'message-square-text', ratio: 0.72, creators: 'Auteurs', publisher: 'Éditeur', reference: null, series: true, searchHint: 'Titre, série ou ISBN',
    fields: [choice('format', 'Format', ['BD', 'Manga', 'Comics', 'Roman graphique', 'Intégrale']), text('edition', 'Édition'), num('pages', 'Pages'), text('collection', 'Collection')],
  },
  book: {
    label: 'Livre', plural: 'Livres', icon: 'book-open', ratio: 0.66, creators: 'Auteur', publisher: 'Éditeur', reference: null, series: true, searchHint: 'Titre, auteur ou ISBN',
    fields: [choice('format', 'Format', ['Broché', 'Poche', 'Relié', 'Beau livre']), num('pages', 'Pages'), text('language', 'Langue'), text('collection', 'Collection')],
  },
  game: {
    label: 'Jeu vidéo', plural: 'Jeux vidéo', icon: 'gamepad-2', ratio: 0.75, creators: 'Studio', publisher: 'Éditeur', reference: null, series: true, searchHint: 'Titre ou code-barres',
    fields: [text('platform', 'Console'), text('edition', 'Édition'), text('genre', 'Genre'), flag('hasBox', 'Boîte'), flag('hasManual', 'Notice')],
  },
  music: {
    label: 'Disque', plural: 'Musique', icon: 'disc-3', ratio: 1, creators: 'Artiste', publisher: 'Label', reference: 'Référence', series: false, searchHint: 'Album, artiste ou code-barres',
    fields: [choice('support', 'Support', ['CD', 'Vinyle 33 tours', 'Vinyle 45 tours', 'Cassette', 'SACD']), text('genre', 'Genre'), num('discs', 'Disques'), num('tracks', 'Titres')],
  },
  lego: {
    label: 'LEGO', plural: 'LEGO', icon: 'blocks', ratio: 1.3, creators: 'Créateur', publisher: 'Marque', reference: 'Numéro de set', series: false, searchHint: 'Numéro de set ou nom',
    fields: [text('theme', 'Thème'), choice('build', 'Construction', BUILD_STATES), num('pieces', 'Pièces'), num('minifigs', 'Minifigurines'), text('missingPieces', 'Pièces manquantes'), flag('hasBox', 'Boîte'), flag('hasManual', 'Notice')],
  },
  statue: {
    label: 'Statuette', plural: 'Statuettes', icon: 'trophy', ratio: 0.8, creators: 'Sculpteur', publisher: 'Fabricant', reference: 'Référence', series: false, searchHint: '',
    fields: [text('license', 'Licence'), text('character', 'Personnage'), text('scale', 'Échelle'), text('material', 'Matière'), num('heightCm', 'Hauteur', 'cm'), text('editionNumber', 'Numéro de l’exemplaire'), num('editionSize', 'Tirage total'), flag('hasBox', 'Boîte'), flag('hasCertificate', 'Certificat')],
  },
};

export const CONDITIONS = [
  { value: 'new', label: 'Neuf' },
  { value: 'very_good', label: 'Très bon' },
  { value: 'good', label: 'Bon' },
  { value: 'worn', label: 'Usé' },
  { value: 'damaged', label: 'Abîmé' },
] as const;

export const isKind = (value: unknown): value is Kind => KIND_KEYS.includes(value as Kind);
