import { inject } from '@angular/core';
import { CanActivateFn, Router, Routes } from '@angular/router';
import { AuthService } from './core/auth.service';
import { authGuard } from './core/auth.guard';

const page = (path: string, title: string, load: () => Promise<unknown>) => ({ path, title: `${title} · Trésorium`, loadComponent: load as never });

/** Ergonomie seulement, comme authGuard : l'API refuse toute écriture d'un lecteur. */
const editorGuard: CanActivateFn = () => inject(AuthService).canEdit() || inject(Router).createUrlTree(['/']);

export const routes: Routes = [
  page('login', 'Connexion', () => import('./features/login/login').then((m) => m.Login)),
  page('installation', 'Installation', () => import('./features/setup/setup').then((m) => m.SetupPage)),
  {
    path: '',
    canActivate: [authGuard],
    loadComponent: () => import('./features/shell/shell').then((m) => m.Shell),
    children: [
      { ...page('', 'Accueil', () => import('./features/home/home').then((m) => m.Home)), pathMatch: 'full' },
      page('collection', 'Collection', () => import('./features/collection/collection').then((m) => m.CollectionPage)),
      { ...page('souhaits', 'Souhaits', () => import('./features/collection/collection').then((m) => m.CollectionPage)), data: { status: 'wished' } },
      page('objet/:id', 'Fiche', () => import('./features/item/item').then((m) => m.ItemPage)),
      { ...page('objet/:id/modifier', 'Modifier', () => import('./features/item-form/item-form').then((m) => m.ItemFormPage)), canActivate: [editorGuard] },
      { ...page('ajouter', 'Ajouter', () => import('./features/item-form/item-form').then((m) => m.ItemFormPage)), canActivate: [editorGuard] },
      page('scanner', 'Scanner', () => import('./features/scan/scan').then((m) => m.ScanPage)),
      page('series', 'Séries', () => import('./features/series/series').then((m) => m.SeriesPage)),
      page('prets', 'Prêts', () => import('./features/loans/loans').then((m) => m.LoansPage)),
      page('rangements', 'Rangements', () => import('./features/places/places').then((m) => m.PlacesPage)),
      page('plus', 'Toutes les pages', () => import('./features/plus/plus').then((m) => m.PlusPage)),
      page('compte', 'Compte', () => import('./features/account/account').then((m) => m.AccountPage)),
      page('admin', 'Administration', () => import('./features/admin/admin').then((m) => m.Admin)),
    ],
  },
  { path: '**', redirectTo: '' },
];
