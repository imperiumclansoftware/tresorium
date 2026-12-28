# Trésorium

La collection du foyer : films et séries, BD et mangas, livres, jeux vidéo, disques, LEGO et statuettes. Sur ordinateur et sur téléphone (installable).

- **Scan** du code-barres avec l'appareil photo, fiche préremplie quand une source connaît le code, alerte si l'objet est déjà là
- **Séries** : tomes manquants, envoyés dans les souhaits en un geste
- **LEGO** : numéro de set, pièces, état de construction, pièces manquantes
- **Prêts** avec date de retour et retards, **rangements** par pièce, **valeur** connue de la collection
- **Comptes** : lecteur, gestionnaire, administrateur

## Développement

```sh
docker compose up -d                      # PostgreSQL, port 5438
cd backend && composer install && php bin/console doctrine:migrations:migrate
php -S 127.0.0.1:8075 -t public public/index.php
php bin/console app:setup:code            # code pour créer le premier compte
cd ../frontend && npm ci && npx ng build --configuration preview
node tools/preview-server.mjs dist/preview/browser 4270 http://127.0.0.1:8075
```

La base de test s'appelle `tresorium_test`. Si PostgreSQL n'est pas sur cette machine, adaptez `DATABASE_URL` dans `backend/.env.local` et `backend/.env.test.local`.

## Installation

Image publiée : [`iemperor/tresorium`](https://hub.docker.com/r/iemperor/tresorium), ou `docker build -t iemperor/tresorium:0.1.0 .` depuis ce dépôt.

```sh
cp docker/.env.example docker/.env        # adresse publique et port
docker compose -f docker/compose.yaml --env-file docker/.env up -d
docker compose -f docker/compose.yaml logs tresorium | grep INSTALLATION
```

L'application doit être servie en HTTPS par un reverse proxy : l'appareil photo et la connexion l'exigent. À sauvegarder : les volumes de la base et `/data` (photos et secrets).

## Sources

BnF, Open Library et MusicBrainz sans clé. TMDB (affiches), Rebrickable (LEGO) et IGDB (jeux) avec une clé gratuite, à saisir dans Administration. Ce produit utilise l'API TMDB, mais n'est ni approuvé ni certifié par TMDB.
