# Base de données

Schéma créé par `modules/Core/Main/migrations/20261231-01.php`, pour SQLite et MySQL / MariaDB. Toutes les tables du cœur sont dans les migrations de `Core/Main` ; une extension a les siennes dans son dossier `migrations/`.

## Tables

| Table | Rôle |
|---|---|
| `organization` | la mosquée principale et ses mosquées secondaires : identité, coordonnées (la maintenance n'est pas en base : fichier `data/maintenance`) |
| `user` | compte d'un utilisateur, rattaché à une organisation |
| `token` | jeton à usage unique : lien de connexion, reset, confirmation d'abonnement… |
| `publication` | ce qui est publié, quel que soit son type : auteur, slug, nom, dates |
| `news`, `janaza`, `article` | contenu propre à chaque type de publication |
| `media` | fichier rattaché à une publication |
| `category` | catégories des articles |
| `email_subscription` | abonnés par mail, avec leurs choix (news, janaza, digest) |
| `push_subscription` | abonnements web push, pour les janaza et les news |
| `config` | réglages clé / valeur |
| `migration` | migrations déjà jouées, par module |

## Choix

**Publications** : `publication` porte ce qui est commun à tous les types (slug, auteur, publication) ; `news`, `janaza` et `article` portent le contenu, liés par `publication_id`. Une liste ou le fil n'interroge que `publication`.
- `publication_id` n'est volontairement pas unique dans les tables enfants : plus tard, une publication pourra regrouper plusieurs contenus (un article et plusieurs médias…)
- Le type est dans `publication.type`

**Organisations** : une installation = un site, celui de la mosquée principale (créée à l'install, `parent_id` NULL). Les mosquées secondaires (`parent_id` = la principale) n'ont pas leur propre site : la principale publie leurs news et janaza.
- `news.organization_id` et `janaza.organization_id` : la mosquée concernée, choisie à la saisie (seuls contenus envoyés aux abonnés). Articles et médias sont toujours ceux de la principale
- `janaza.location` : adresse de la prière copiée à la saisie (préremplie avec celle de la mosquée, modifiable : cimetière, salle…). Une mosquée qui déménage ne change pas l'adresse des janaza passées
- `user.organization_id` : un utilisateur d'une secondaire ne publie que pour elle ; un admin de la principale gère tout. Un utilisateur ne change jamais d'organisation, on ne peut que le désactiver

**Emails uniques sur toute l'installation** : une même adresse ne peut pas exister dans deux organisations (`user.email` et `email_subscription.email` uniques). L'email est normalisé en minuscules avant écriture : `UNIQUE` est insensible à la casse en MySQL, sensible en SQLite.

**Abonnements** : janaza et news partent en push et par mail (les news sont courtes : horaires de la prière de l'Aïd, début du Ramadan…) ; le digest, par mail uniquement. `news.content` et `janaza.content` en `VARCHAR(255)` : texte court, envoyé tel quel en notification. Les abonnements ne sont pas rattachés à une organisation.

**Digest** : `digest_included` dit qu'un contenu doit figurer dans le prochain digest, `digest_sent_at` qu'il y est parti. Un contenu n'est jamais envoyé deux fois.

**Jetons** : seul le hash est stocké (`token_hash`), jamais le jeton. Un jeton est valable s'il n'a pas expiré (`expired_at`) et n'a pas servi (`used_at` NULL). Il appartient soit à un utilisateur, soit à un abonné, selon `type`. Expirés ou utilisés : supprimés à la création d'un jeton.

**Booléens et dates** : `is_published` / `published_at` et `is_activated` / `deactivated_at` coexistent volontairement ; le code met toujours les deux à jour ensemble.

**Préférences** : `user.preferences`, objet JSON par nom de préférence (`{"dashboard": ["News", "Asma"]}`), `NULL` sans préférence. Lu avec l'utilisateur à chaque requête (`Auth::user()['preferences']`, même ligne que l'accès, rien en session) ; écrit par `User::savePreference()`. Petits réglages seulement : un gros texte serait stocké hors de la ligne par InnoDB et ralentirait chaque requête.

**Modules** : activation et versions dans `data/modules.json` (`specs/modules.md`).

**Migrations** : `migration` enregistre chaque migration jouée par `(module, name)`, unique.

## Migrations

Écriture, `Migrator`, traduction vers SQLite et changement de serveur : `specs/migration.md`. Lancement : `php bin/console db:migrate`, l'Install, l'activation d'un module et la fin d'une mise à jour (`specs/modules.md`).

## Conventions

- Tables au singulier, colonnes en `snake_case`, dates en `DATETIME`, booléens en `BOOLEAN`
- Préfixe de tables facultatif : `DB_PREFIX` dans `.env` (`yw` donne `yw_user`), vide par défaut, appliqué par Medoo et par `{table}` dans les migrations. Tout SQL écrit à la main passe par `Connection::prefix()`
- MySQL : `utf8mb4` / `utf8mb4_unicode_ci` sur chaque table, ajouté par le `MySQLAdapter` s'il manque
- Une clé étrangère a exactement le type de l'id référencé (`INT UNSIGNED`), sinon MySQL refuse la table
- Index sur chaque clé étrangère : MySQL les crée seul, le `Migrator` les ajoute en SQLite s'ils manquent
- SQLite : `PRAGMA foreign_keys = ON` à chaque connexion (fait par `Connection`)
- Pas de colonne au nom d'une fonction PHP (`file`, `date`, `count`, `password_hash`…) : Medoo prend un dernier argument appelable de `select()` pour une fonction de rappel. D'où `user.password` (hash bcrypt) et `media.path` + `media.filename`. Colonnes toujours en tableau dans `select()` (`['path']`, jamais `'path'`)
