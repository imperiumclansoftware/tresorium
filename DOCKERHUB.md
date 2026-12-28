# Trésorium

La collection du foyer, sur ordinateur et téléphone (installable) : films et séries, BD et mangas, livres, jeux vidéo, disques, LEGO et statuettes. Scan des codes-barres, fiches préremplies, recherche de couvertures, tomes manquants, souhaits, prêts, rangements et valeur. Une collection partagée, trois rôles : lecteur, gestionnaire, administrateur.

Une seule image : interface Angular + API Symfony 8 (PHP 8.4, FrankenPHP). Base PostgreSQL 16 à côté.

## Tags

| Tag | Contenu |
| --- | --- |
| `0.1.1`, `latest` | Filtres « Sans rangement » et « Sans support » (ou « Sans console ») dans la collection et les souhaits |
| `0.1.0` | Première version |

## Installer avec Docker Compose

Il faut Docker et un reverse proxy HTTPS devant le port publié (la connexion et l'appareil photo exigent HTTPS). Aucun secret à fournir.

1. Créez un dossier `tresorium` et enregistrez-y ce fichier sous le nom `compose.yaml`, en remplaçant `https://tresorium.example.org` par votre adresse publique :

```yaml
services:
  tresorium:
    image: iemperor/tresorium:0.1.1
    restart: unless-stopped
    ports:
      # Port local vers lequel votre reverse proxy HTTPS relaie (127.0.0.1 : pas exposé directement).
      - "127.0.0.1:8075:80"
    environment:
      # Adresse publique, en HTTPS.
      DEFAULT_URI: https://tresorium.example.org
      TRUSTED_PROXIES: private_ranges
      DATABASE_HOST: database
      DATABASE_PASSWORD_FILE: /run/tresorium-db/password
    volumes:
      - tresorium_data:/data
      - database_secret:/run/tresorium-db:ro
    depends_on:
      database:
        condition: service_healthy

  # PostgreSQL sans mot de passe à fournir : généré au premier lancement dans le volume partagé
  # (lu par Trésorium), puis réappliqué au compte à chaque démarrage.
  database:
    image: postgres:16-alpine
    restart: unless-stopped
    environment:
      POSTGRES_DB: tresorium
      POSTGRES_USER: tresorium
    volumes:
      - database_data:/var/lib/postgresql/data
      - database_secret:/run/db-secret
    entrypoint:
      - /bin/sh
      - -c
      - |
        set -u
        f=/run/db-secret/password
        if [ ! -s "$$f" ]; then
          if [ -n "$${POSTGRES_PASSWORD:-}" ]; then printf '%s' "$$POSTGRES_PASSWORD" > "$$f.tmp"
          else head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$$f.tmp"; fi
          chmod 644 "$$f.tmp" && mv "$$f.tmp" "$$f"
        fi
        unset POSTGRES_PASSWORD
        export POSTGRES_PASSWORD_FILE="$$f"
        rm -f /tmp/password-applied
        docker-entrypoint.sh postgres & pid=$$!
        trap 'kill -INT "$$pid" 2>/dev/null' INT TERM
        (
          until pg_isready -q -h 127.0.0.1 -U "$$POSTGRES_USER" -d "$$POSTGRES_DB"; do sleep 1; done
          if printf 'ALTER ROLE :"u" PASSWORD :'"'"'p'"'"';\n' \
            | psql -q -v ON_ERROR_STOP=1 -U "$$POSTGRES_USER" -d "$$POSTGRES_DB" -v u="$$POSTGRES_USER" -v p="$$(cat "$$f")"; then
            touch /tmp/password-applied
          else
            echo 'PostgreSQL : impossible de réappliquer le mot de passe partagé.' >&2
          fi
        ) &
        wait "$$pid"; status=$$?
        if kill -0 "$$pid" 2>/dev/null; then wait "$$pid"; status=$$?; fi
        exit "$$status"
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -q -h 127.0.0.1 -U \"$$POSTGRES_USER\" -d \"$$POSTGRES_DB\" && test -f /tmp/password-applied"]
      interval: 5s
      timeout: 5s
      retries: 30
      start_period: 60s

volumes:
  tresorium_data:
  database_data:
  database_secret:
```

2. Démarrez, puis lisez le code d'installation :

```bash
docker compose up -d
docker compose logs tresorium | grep INSTALLATION
```

3. Faites pointer votre reverse proxy HTTPS vers `127.0.0.1:8075`, ouvrez l'adresse publique et saisissez le code pour créer le premier administrateur.

Mettre à jour : changez le tag de l'image (`iemperor/tresorium:<version>`), puis `docker compose pull && docker compose up -d` ; les migrations de la base sont appliquées au démarrage.

Une version paramétrable par fichier `.env` est dans le dépôt : [`docker/compose.yaml`](https://github.com/imperiumclansoftware/tresorium/blob/main/docker/compose.yaml).

## Premier lancement, sans rien configurer

- Les secrets (`APP_SECRET`, mot de passe de PostgreSQL) sont générés au premier démarrage et gardés dans les volumes.
- Tant qu'aucun compte n'existe, le conteneur écrit dans ses journaux un **code d'installation** (lignes `INSTALLATION :`). Ouvrez Trésorium : la page « Installation » demande ce code pour créer le premier administrateur, qui crée ensuite les autres comptes. Le code change à chaque redémarrage et ne sert plus une fois le compte créé.
- Les migrations de la base sont appliquées à chaque démarrage.

## Variables

| Variable | Rôle |
| --- | --- |
| `TRESORIUM_URL` | Adresse publique (HTTPS) |
| `TRESORIUM_PORT` / `TRESORIUM_BIND` | Port HTTP local (8075) et interface (127.0.0.1) |
| `TRESORIUM_VERSION` | Tag de l'image |
| `TRUSTED_PROXIES` | Proxys de confiance (`private_ranges` par défaut) |
| `TRESORIUM_USER_AGENT` | Nom envoyé aux sources en ligne ; MusicBrainz demande un contact : `Tresorium/0.1 (vous@exemple.fr)` |
| `DATABASE_URL` | Base PostgreSQL externe (sinon celle du compose) |

## Sources en ligne

BnF, Open Library et MusicBrainz fonctionnent sans clé. TMDB (affiches), Rebrickable (LEGO) et IGDB (jeux) demandent une clé gratuite, à saisir dans Administration ; les clés sont chiffrées en base. Ce produit utilise l'API TMDB, mais n'est ni approuvé ni certifié par TMDB.

## Sauvegarde

Volumes `database_data`, `database_secret` et `tresorium_data` (photos et secrets).

Sources : https://github.com/imperiumclansoftware/tresorium
