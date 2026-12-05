# CIFEB – site WordPress

Ce dépôt contient les **thèmes** et **plugins** du site [cifeb.net](https://cifeb.net).

## Ce qui est versionné

- `wp-content/themes/` et `wp-content/plugins/` (dont le plugin maison `cifeb-home`)

Ne sont **pas** dans Git : le cœur WordPress, `wp-config.php` (mots de passe),
les médias (`wp-content/uploads`), le cache et les sauvegardes.
La **base de données** (textes des pages, réglages) se transfère avec
All-in-One WP Migration, pas avec Git.

## Déploiement automatique

Chaque `git push` sur `main` lance `.github/workflows/deploy.yml`, qui :

1. se connecte en SSH à `cifeb1704387@cifeb.net` (port 22) ;
2. envoie `wp-content/themes` et `wp-content/plugins` avec `rsync`
   (sans supprimer les fichiers présents seulement sur le serveur) ;
3. vide le cache WP Fastest Cache.

Secrets à définir dans GitHub → *Settings → Secrets and variables → Actions* :

| Secret | Contenu |
| --- | --- |
| `SSH_PRIVATE_KEY` | clé privée SSH dont la clé publique est ajoutée dans le panel LWS |
| `DEPLOY_PATH` | dossier du site sur le serveur (celui qui contient `wp-config.php`) |

Le déploiement peut aussi être relancé à la main depuis l'onglet **Actions**.
