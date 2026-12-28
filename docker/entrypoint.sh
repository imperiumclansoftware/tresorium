#!/bin/sh
# Démarre Trésorium : complète la configuration (secrets générés au premier lancement, connexion à la
# base déduite du mot de passe que le conteneur PostgreSQL a généré), prépare la base,
# puis lance le serveur web.
set -e

# Autre commande (ex. php bin/console app:user:create) : lancée telle quelle.
if [ "$1" != 'frankenphp' ]; then
	exec "$@"
fi

# Secrets et réglages calculés, sur le volume persistant ; Symfony les lit via /app/.env.prod.local (lien vers ce
# fichier), y compris pour « docker compose exec tresorium php bin/console ». Une variable d'environnement non vide
# reste prioritaire. 
SECRETS_FILE=/data/.env.prod.local

mkdir -p /data/caddy /data/caddy-config

# set_value NOM VALEUR : remplace la ligne NOM du fichier.
set_value() {
	(
		umask 077
		tmp="$SECRETS_FILE.$$"
		{ [ -f "$SECRETS_FILE" ] && grep -v "^$1=" "$SECRETS_FILE" || true; } > "$tmp"
		printf "%s='%s'\n" "$1" "$2" >> "$tmp"
		mv "$tmp" "$SECRETS_FILE"
	)
}

generated=''
# ensure_secret NOM 'code PHP qui affiche une valeur' : variable fournie > fichier > génération
ensure_secret() {
	eval "value=\${$1:-}"
	[ -n "$value" ] && return 0
	unset "$1" # vide : laisser Symfony lire le fichier
	if [ -f "$SECRETS_FILE" ] && grep -q "^$1=" "$SECRETS_FILE"; then
		return 0
	fi
	set_value "$1" "$(php -r "$2")"
	generated="$generated $1"
}

ensure_secret APP_SECRET 'echo bin2hex(random_bytes(32));'
[ -n "$generated" ] && echo "Trésorium : secrets générés dans $SECRETS_FILE :$generated (sauvegardez le volume /data)."

# Connexion à PostgreSQL : DATABASE_URL fournie, sinon déduite du fichier de mot de passe partagé par le conteneur
# de la base (généré par lui au premier lancement, relu à chaque démarrage : un changement est repris).
if [ -z "${DATABASE_URL:-}" ]; then
	unset DATABASE_URL
	password_file=${DATABASE_PASSWORD_FILE:-/run/tresorium-db/password}
	tries=0
	until [ -s "$password_file" ]; do
		tries=$((tries + 1))
		if [ "$tries" -ge 30 ]; then
			echo "Trésorium : ni DATABASE_URL ni mot de passe de la base ($password_file) : voir docker/compose.yaml." >&2
			exit 1
		fi
		sleep 2
	done
	# Mot de passe encodé pour l'URL ; « % » doublé car Symfony résout DATABASE_URL (%paramètre%).
	DATABASE_URL=$(DB_PASSWORD_FILE="$password_file" php -r '
		$p = rawurlencode(trim((string) file_get_contents(getenv("DB_PASSWORD_FILE"))));
		$h = getenv("DATABASE_HOST") ?: "database"; $o = getenv("DATABASE_PORT") ?: "5432";
		$u = rawurlencode(getenv("DATABASE_USER") ?: "tresorium"); $n = rawurlencode(getenv("DATABASE_NAME") ?: "tresorium");
		echo "postgresql://$u:".str_replace("%", "%%", $p)."@$h:$o/$n?serverVersion=16&charset=utf8";')
	export DATABASE_URL
	set_value DATABASE_URL "$DATABASE_URL"
fi

echo 'Trésorium : attente de la base de données…'
tries=0
until error=$(php bin/console dbal:run-sql -q 'SELECT 1' 2>&1); do
	tries=$((tries + 1))
	case "$error" in
	*'password authentication failed'*)
		# Le conteneur de la base réapplique son mot de passe à chaque démarrage : laisser le temps de le faire.
		if [ "$tries" -ge 15 ]; then
			echo "Trésorium : PostgreSQL refuse le mot de passe. Avec la base fournie (compose), redémarrez-la ; sinon vérifiez DATABASE_URL." >&2
			exit 1
		fi
		;;
	esac
	if [ "$tries" -ge 60 ]; then
		reason=$(printf '%s\n' "$error" | grep -Eo 'FATAL: .*|could not translate host name .*|Connection refused' | head -n 1 | cut -c1-200)
		echo "Trésorium : base de données injoignable après 2 minutes : ${reason:-$error}" >&2
		exit 1
	fi
	sleep 2
done

php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
php bin/console cache:warmup

# Aucun compte : code d'installation dans les journaux (lignes « INSTALLATION : »), pour créer le premier
# administrateur depuis le navigateur. Sinon, l'ancien code est effacé.
php bin/console app:setup:code --no-interaction

# Affiches TMDB renouvelées avant 6 mois (ADR 0004) : une vérification par jour, en tâche de fond.
(
	while sleep 86400; do
		php bin/console app:covers:refresh --no-interaction || true
	done
) &

exec "$@"
