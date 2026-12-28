# 0004 : sources des fiches et couvertures

**Décision.** Sans clé : BnF (livres, BD, DVD, disques et jeux du dépôt légal, avec codes-barres), Open Library (couvertures par ISBN), MusicBrainz. Avec une clé gratuite saisie par l'administrateur : TMDB, Rebrickable, IGDB. Une source en panne est signalée sans bloquer les autres, et toute fiche se remplit aussi à la main.

**Sécurité.** Les clés sont chiffrées en base avec une clé dérivée d'`APP_SECRET` et ne sont jamais renvoyées. Le navigateur ne contacte aucun site tiers : `CoverFetcher` télécharge les images, depuis une liste blanche d'hôtes en HTTPS, revérifiée à chaque redirection, réseau interne exclu. Les images sont réencodées en WebP.

**Conditions des sources (lues le 2026-12-28).** TMDB : usage non commercial, mention obligatoire (page Administration), et aucune donnée gardée plus de 6 mois. `app:covers:refresh` renouvelle donc ses affiches à 5 mois. Les textes repris de TMDB (titre, réalisateur, résumé) ne sont pas renouvelés : point à revoir avant un usage autre que privé. IGDB : gratuit, conservation locale autorisée. Rebrickable : conditions non vérifiées (page inaccessible).
