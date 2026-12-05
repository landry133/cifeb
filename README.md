# CIFEB – site WordPress

Code, médiathèque et outils de déploiement du site [cifeb.net](https://cifeb.net).

## Mettre le site en ligne : une seule commande

```powershell
.\deploy.ps1 "Description de la modification"
```

| Étape | Ce qui part en ligne | Par où |
| --- | --- | --- |
| 1 | Thèmes, plugins, médiathèque (`uploads/2015…2026`, `revslider`) | `git push` → GitHub Actions → rsync SSH |
| 2 | Réglages WordPress et des plugins (table `wp_options`) | SSH direct, **jamais via GitHub** |

Options : `-Simulation` (montre les réglages qui changeraient, sans rien modifier),
`-SansReglages`, `-ReglagesSeuls`.

## Ce qui n'est jamais envoyé

- Cœur WordPress, `wp-config.php` (mots de passe de la base).
- Données personnelles : `uploads/cifeb-inscriptions`, `uploads/cifeb-proforma`,
  `uploads/masterstudy-uploads`, formulaires, journaux.
- Réglages propres à chaque environnement ou dangereux à copier (liste dans
  `deploy/settings-rules.php`) : adresse du site, version de la base, clés de
  sécurité, tâches planifiées, caches, licences, Solid Security, outils LWS.
- Contenu des pages, articles, utilisateurs, inscriptions, commandes : ils vivent
  sur le site en ligne et ne sont jamais écrasés.

Rien n'est supprimé en ligne : un fichier ou un réglage présent seulement sur le
serveur est conservé.

## Conversion des adresses

À l'import, `http://localhost:8085/wordpress-cifeb`, `/wordpress-cifeb/wp-content/`
et `@localhost` deviennent `https://cifeb.net`, `/wp-content/` et `@cifeb.net`.
La page « Qui sommes-nous ? » est générée par le shortcode `[cifeb_about]`
(`wp-content/plugins/cifeb-home/assets/about.html`), qui calcule ses adresses
lui-même : elle se modifie donc dans le code et part avec `git push`.

## Sauvegardes

Avant chaque import de réglages, les anciennes valeurs sont enregistrées sur le
serveur dans `/home/cifeb-deploy/sauvegardes/` (hors du site web).

## Configuration (déjà faite)

- Clé SSH `~/.ssh/cifeb_deploy`, clé publique ajoutée dans le panel LWS.
- Secrets GitHub : `SSH_PRIVATE_KEY`, `DEPLOY_PATH` = `/htdocs`.
