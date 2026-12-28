# Trésorium

Collection du foyer (films, BD, livres, jeux, disques, LEGO, statuettes) : Symfony 8 (PHP 8.4) + Angular 22 + PostgreSQL 16. Appliquer la skill `symfony-angular-security`.

- Backend, `backend/` : `composer audit`, `vendor/bin/phpstan analyse`, `vendor/bin/php-cs-fixer fix --dry-run`, `php bin/phpunit` (PostgreSQL requis)
- Frontend, `frontend/` : `npx ng lint`, `npx ng test --watch=false`, `npx ng build`
- Décisions : `docs/adr/`

## À savoir

- Champs propres à une famille : `backend/src/Dto/Details/*` **et** `frontend/src/app/core/kinds.ts`, à modifier ensemble.
- Montant inconnu = `null`, jamais 0. Montants en centimes en base, en euros dans l'API.
- `item.search_text` est calculé par `Item::reindex()` : à rappeler si un champ cherché change hors de `apply()`.
- Index `item_search_trgm` et `loan_open_item` en SQL pur : `migrations:diff` ne les voit pas.
- Une nouvelle route d'écriture porte `#[IsGranted('ROLE_MANAGER')]` et s'ajoute à `ApiSecurityTest` (ADR 0003).
- Un nouvel hôte d'images s'ajoute à `CoverFetcher::HOSTS` (ADR 0004).
- Notices BnF réelles dans `backend/tests/fixtures/` : ajouter celle qui pose problème avant de corriger `BnfSource`.
- La CSP est écrite deux fois : `docker/Caddyfile` (production) et `frontend/tools/preview-server.mjs` (aperçu).
- Images et liens d'API en adresse relative (`api/photos/…`) : l'aperçu est servi sous `/proxy/4270/`.
- Composants du kit avec une entrée `title` : écrire `[title]="'…'"`, sinon le navigateur ajoute une infobulle native.
- Interface et commentaires en français, vouvoiement.
