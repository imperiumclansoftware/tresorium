import { registerLocaleData } from '@angular/common';
import { provideHttpClient, withFetch, withInterceptors, withXsrfConfiguration } from '@angular/common/http';
import localeFr from '@angular/common/locales/fr';
import { ApplicationConfig, LOCALE_ID, isDevMode, provideBrowserGlobalErrorListeners } from '@angular/core';
import { provideRouter, withComponentInputBinding, withInMemoryScrolling } from '@angular/router';
import { provideServiceWorker } from '@angular/service-worker';
import { lucideIcons, provideUiIcons, provideUiKit } from 'ic-angular-uikit';
import {
  House, LibraryBig, ScanBarcode, Handshake, Layers, Heart, Archive, User, Users, LogOut, KeyRound, ShieldCheck, Plus, Trash2, Pencil, Check, X, TriangleAlert, Search, Ellipsis, ChevronLeft, ChevronRight, ChevronDown, ChevronUp, Camera, ImagePlus, Flashlight, Star, Undo2, Globe, Clapperboard, MessageSquareText, BookOpen, Gamepad2, Disc3, Blocks, Trophy,
} from 'lucide';
import { routes } from './app.routes';
import { apiInterceptor } from './core/api.interceptor';

registerLocaleData(localeFr);

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    { provide: LOCALE_ID, useValue: 'fr' },
    provideRouter(routes, withComponentInputBinding(), withInMemoryScrolling({ scrollPositionRestoration: 'enabled' })),
    provideHttpClient(
      withFetch(),
      // CSRF « double submit » : HttpClient recopie le cookie XSRF-TOKEN posé par Symfony
      // dans l'en-tête X-XSRF-TOKEN sur les requêtes POST/PUT/PATCH/DELETE same-origin.
      withXsrfConfiguration({ cookieName: 'XSRF-TOKEN', headerName: 'X-XSRF-TOKEN' }),
      withInterceptors([apiInterceptor]),
    ),
    provideUiKit({ defaultTheme: 'system', themes: ['light', 'dark'], storageKey: 'tresorium-theme' }),
    provideUiIcons(
      [
        lucideIcons({ House, LibraryBig, ScanBarcode, Handshake, Layers, Heart, Archive, User, Users, LogOut, KeyRound, ShieldCheck, Plus, Trash2, Pencil, Check, X, TriangleAlert, Search, Ellipsis, ChevronLeft, ChevronRight, ChevronDown, ChevronUp, Camera, ImagePlus, Flashlight, Star, Undo2, Globe, Clapperboard, MessageSquareText, BookOpen, Gamepad2, Disc3, Blocks, Trophy }),
      ],
      { defaultSet: 'lucide' },
    ),
    provideServiceWorker('ngsw-worker.js', { enabled: !isDevMode(), registrationStrategy: 'registerWhenStable:10000' }),
  ],
};
