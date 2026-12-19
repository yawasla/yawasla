# Admin

Module `Core/Admin`, verrouillé. Toutes les pages sous `/admin`, langue dans l'URL (`/admin/fr/…`), contrôleurs hérités d'`AbstractAdminController` (strict route mode, `no-store`, `noindex`). Accès et redirection vers `/login` : `specs/auth.md`.

## Layout

`admin/layout.twig` étend `main/layout.twig` ; chaque page admin l'étend et remplit `title` (titre de la page et `<title>`), `actions` (boutons à côté du titre : « Nouvelle actualité »…) et `main`. Le contexte `admin` (menu, nom du site, utilisateur, version, `maintenance`) est ajouté par `AbstractAdminController::render()`.

- Ordinateur : menu latéral fixe, contenu à côté. Côté inversé en arabe par les propriétés CSS logiques et rtlcss
- Mobile : menu dans un offcanvas Bootstrap (`offcanvas-lg`), ouvert par un bouton de la barre du haut
- Messages flash (`main/partials/flash.twig`) : notifications en bas à droite (`specs/structure.md`)
- Formulaire de saisie (Site, organisation…) : dans une carte (`card shadow-sm`, `card-body p-4`) sur le fond `bg-body-tertiary` du contenu, largeur limitée (`col-lg-9 col-xl-7`), comme la connexion ; « Supprimer » dans la carte, à droite des boutons (formulaire à part, relié par l'attribut `form`)
- Bouton flottant du thème en bas, comme sur le front ; celui de la langue n'est pas affiché : la langue est dans la barre du haut

## Menu latéral

Déclaré par les modules dans `module.json` (`specs/modules.md`, partie Format) :

```json
"admin": [
    {"route": "admin_news", "label": "News", "icon": "newspaper"}
]
```

- Assemblé depuis les modules actifs : une extension ajoute sa page sans toucher au cœur, un module désactivé disparaît du menu
- Une entrée n'apparaît que si l'utilisateur peut ouvrir sa route (`auth`) : jamais de lien vers une 403
- Entrée active : la route en cours ou ses sous-routes (`admin_news_edit` active `admin_news`), la plus précise l'emporte ; libellé traduit par `|trans`
- Ordre : Tableau de bord (`admin`) en premier, puis les autres par ordre alphabétique de leur libellé traduit dans la langue de l'interface (`Collator` de l'extension `intl` ; sans elle, comparaison en minuscules sans accents). Aucun ordre à déclarer dans `module.json`
- Pour l'instant : Tableau de bord, Actualités, Médias, Modules, Organisations, Site, Utilisateurs (`specs/modules.md`). Les autres entrées arrivent avec leurs modules
- Version de Yawasla en bas du menu

## Barre du haut

Écrite en dur dans `admin/layout.twig`.

- Nom du site, lien « Ouvrir le site » vers `/`
- Langue (même page dans l'autre langue, via `locale_urls()`)
- Menu utilisateur : prénom, « Mon compte », déconnexion (`POST /logout` avec CSRF)

## Maintenance

Fichier `data/maintenance` (`Yawasla\Core\Maintenance`) : sa présence met le site en maintenance (comme `data/installed` pour l'installation). Vaut pour toute l'installation, se lit sans base.

- Visiteurs : page de maintenance en 503 (`Retry-After`), comme site non installé ou base injoignable
- Aussi tant qu'une mise à jour du cœur n'est pas terminée, sans fichier `data/maintenance` : `specs/modules.md`, partie Version. `Maintenance::active()` couvre les deux cas (`bootstrap.php`, bandeau) ; `Maintenance::enabled()` ne sert qu'à l'interrupteur
- Restent ouverts (vérifié dans `bootstrap.php`) : `LoginController` (`/login` et ses pages, `/logout`), tout contrôleur `AbstractAdminController` ; un admin connecté voit le site normalement, avec un bandeau en haut des pages publiques : « Maintenance active : site non visible pour les visiteurs »
- Sur les pages publiques, seulement ce bandeau (`maintenance_banner()`, bloc `maintenance_banner` de `main/layout.twig`, vidé par les layouts d'admin, de connexion et d'erreur)
- Activation : interrupteur de la page Site, `php bin/console maintenance on|off`, ou fichier créé / supprimé par FTP si l'admin est cassé
- `data/` est refusé par son `.htaccess` et n'est pas vidé à la mise à jour

## Site et organisation

Deux pages de `Core/Admin`, `auth: 'admin'`, au menu (`globe`, `buildings`) :

| Méthode | Chemin | Nom |
|---|---|---|
| GET, POST | `/admin/site` | `admin_site` |
| GET | `/admin/organizations` | `admin_organizations` |
| GET, POST | `/admin/organizations/new` | `admin_organizations_new` |
| GET | `/admin/organizations/check` | `admin_organizations_check` |
| GET, POST | `/admin/organizations/{id}` | `admin_organizations_edit` |
| POST | `/admin/organizations/{id}/delete` | `admin_organizations_delete` |
| POST | `/admin/organizations/{id}/status` | `admin_organizations_status` |

- Une méthode par page comme `/login` : `Form::validate()`, puis flash et 303 (Site : même URL ; organisation : liste) ; erreurs réaffichées sur place
- Partagé avec l'install : règles (`Setting::FIELDS`, `Organization::FIELDS`), partials `main/partials/site-fields.twig` et `organization-fields.twig` (`full` pour tous les champs), `@main/ts/seo.ts`, traductions dans `Core/Main`

**Site** : `site_url`, `site_name`, `site_description` dans `config` (`Setting::get()` / `set()`), avec le guide SEO de l'install.
- `site_url` ne sert qu'aux liens des mails : fausse, elle bloque la connexion. Acceptée seulement si identique à l'adresse où l'admin est ouvert (`Host` sert à cette vérification, jamais aux liens)
- `url_format` : format des liens des publications (`specs/news.md`), hors de l'install (`id` par défaut)
- Secours : `php bin/console config site_url <url>`
- À droite du formulaire (dessous sur mobile), une carte à part (outils de dev, rarement utilisés, hors de la barre du haut) : interrupteur « Maintenance », allumé quand le site l'est, et « Vider le cache » (`Yawasla\Core\Cache::clear()`, partagé avec `cache:clear`) : `SystemController`, `POST /admin/maintenance` et `/admin/cache`, admin uniquement, CSRF, flash
- Retour sur la page d'origine par le champ `back` : accepté seulement s'il commence par `/admin` (après le préfixe d'installation), sinon accueil de l'admin, et toujours via `redirect()`

**Organisations** : la principale et ses secondaires (`specs/database.md`).
- Liste : la principale, puis les secondaires par nom. Ajouter, modifier une secondaire ; la principale se modifie mais ne se supprime pas
- Supprimer une secondaire : seulement si rien n'y est rattaché (news, janaza, utilisateurs), sinon on la désactive. Jamais la principale (refusé aussi côté serveur)
- Désactiver (avec confirmation) / réactiver : ne touche que l'organisation, chaque lecture vérifie `organization.is_activated`. Ses utilisateurs ne peuvent plus se connecter (requêtes « compte actif » de `User` jointes à `organization`, sessions en cours comprises) ; elle disparaît des choix (nouvel utilisateur, news, janaza)
- À faire avec leurs modules : ses news, janaza et sa fiche masquées sur le site, aucun envoi de ses contenus par le cron
- Champs : nom (requis, unique sans tenir compte de la casse : erreur sur le champ), identifiant libre « (SIREN, RNA, etc.) », email, téléphone, fax, adresse, code postal, ville, pays, site web. Champ vidé : `NULL`
- Pas d'affichage public pour l'instant
- Coordonnées incomplètes (`Organization::incomplete()` : adresse, ville, email ou téléphone vide) : avertissement sous la principale dans la liste seulement, pas sur la carte du tableau de bord
- Nom vérifié en temps réel dans l'admin (`admin_organizations_check`, Shader UI) ; l'enregistrement reste la protection

## Utilisateurs

Deux rôles, dans `user.roles` (JSON) : `["admin"]` ou `[]` (user).

| Rôle | Organisation | Droits |
|---|---|---|
| admin | toujours la principale | tout : site, organisations, modules, utilisateurs, contenus de toutes les mosquées |
| user | la principale ou une secondaire | publie seulement pour son organisation ; dashboard, contenus et « Mon compte » |

- Un user de la principale ne publie que pour la principale : la règle est la même pour toutes les organisations, seul l'admin publie pour toutes
- Point d'entrée unique, `Auth::organizationIds()` : toutes les organisations pour un admin, la sienne seulement pour un user. News et Janaza filtrent leurs listes par là ; à l'enregistrement, le serveur revérifie l'organisation (un user ne la choisit pas : le champ n'est affiché qu'à l'admin, et celle du user est imposée)
- Rôle admin refusé côté serveur pour un compte d'une secondaire (rôle en lecture seule sur sa fiche). Comme un utilisateur ne change jamais d'organisation (`specs/database.md`), un user de secondaire ne devient jamais admin
- Premier compte : admin de la principale, créé par l'install

Pages de `Core/Admin`, `auth: 'admin'` sauf « Mon compte », au menu (`users`) :

| Méthode | Chemin | Nom |
|---|---|---|
| GET | `/admin/users` | `admin_users` |
| GET, POST | `/admin/users/new` | `admin_users_new` |
| GET, POST | `/admin/users/{id}` | `admin_users_edit` |
| POST | `/admin/users/{id}/status` | `admin_users_status` |
| POST | `/admin/users/{id}/invite` | `admin_users_invite` |
| GET, POST | `/admin/account` | `admin_account` (`auth: 'user'`) |

Même fonctionnement que les organisations : `Form::validate()`, flash et 303 vers la liste, erreurs réaffichées sur place, CSRF sur chaque POST.

**Liste** : actifs par nom, puis désactivés. Colonnes : nom, email, organisation, rôle, statut (actif, invitation en attente, désactivé), dernière connexion (`connected_at`).

**Champs** : prénom, nom, email (requis, unique parmi les comptes actifs, normalisé en minuscules : erreur sur le champ), téléphone, rôle, organisation. Champ vidé : `NULL`.

**Email parmi les comptes actifs** : une adresse n'appartient qu'à un seul compte actif ; des comptes désactivés peuvent la garder. Garanti par `UNIQUE (email, is_activated)`, `is_activated` à `1` ou `NULL` (`specs/database.md`).
- Création, modification par l'admin, demande et confirmation du changement par l'utilisateur : refusées si un **autre compte actif** a l'adresse
- Réactivation refusée (flash « %email% est déjà utilisée par un autre compte actif. ») si un autre compte actif a l'adresse du compte : changer d'abord son email sur la fiche
- Changer un utilisateur d'organisation : désactiver son compte, en créer un nouveau avec la même adresse dans l'autre organisation
- Connexion, reset, invitation : par l'adresse parmi les comptes actifs, donc un seul compte possible
- Organisation choisie à la création, puis affichée en lecture seule
- Rôle admin choisi : organisation forcée à la principale (champ désactivé dans le formulaire, imposé côté serveur)
- Jamais de suppression : `publication.user_id` garde l'auteur. On désactive

**Invitation** : l'admin ne connaît jamais le mot de passe.
- À la création, le compte reçoit comme mot de passe le hash d'une valeur aléatoire jamais montrée (`password` est `NOT NULL`), puis un mail avec un lien à usage unique (`token.type = invite`, valable 48 h)
- Le lien ouvre le formulaire du mot de passe (`/login/invite/{token}`, module `Core/Auth`) ; rien ne change à l'ouverture. Validation comme le reset : `Password::isValid()`, jeton marqué utilisé, retour à `/login` sans connexion automatique. POST compté dans la limitation
- Statut « invitation en attente » tant que `connected_at` est `NULL`. Bouton « Renvoyer l'invitation » (`admin_users_invite`) dans ce cas seulement : annule les invitations précédentes du compte et en envoie une nouvelle
- Invitation expirée : l'admin la renvoie ; le reset du mot de passe marche aussi

**Désactivation** : bouton sur la fiche et dans la liste (`admin_users_status`, désactiver ou réactiver), avec confirmation (nom et organisation du compte).
- `is_activated` et `deactivated_at` mis à jour ensemble, jetons valables du compte annulés ; l'accès tombe à la requête suivante (`specs/auth.md`)
- Refus (flash), aussi côté serveur : se désactiver soi-même, retirer son propre rôle admin, désactiver ou rétrograder le dernier admin actif

**Email** : modifiable par l'admin (fiche) et par l'utilisateur (« Mon compte »).
- Par l'admin : changé directement, mail à l'ancienne adresse pour la prévenir
- Par l'utilisateur : nouvelle adresse enregistrée dans `user.email_verification` (écrase une demande précédente), lien de confirmation envoyé à cette adresse (`token.type = email`, valable 30 min), confirmé sur la page du lien (`/login/email/{token}`) en saisissant le mot de passe actuel, jamais à l'ouverture. À la confirmation : jeton valable, `email_verification` non vide et adresse toujours libre (sinon lien invalide) ; `email` remplacé par `email_verification`, qui est vidé, mail à l'ancienne adresse
- `email_verification` vidé à chaque connexion réussie : une demande non confirmée avant de se reconnecter est abandonnée, son lien devient invalide
- Mot de passe demandé à la confirmation, pas à la demande : une session laissée ouverte permet d'envoyer le lien vers sa propre adresse, mais pas de le valider. Mot de passe faux : erreur sur le champ, jeton non consommé ; POST de la demande et de la confirmation comptés dans la limitation

**Mon compte** (`admin_account`, lien dans le menu utilisateur de la barre du haut) : prénom, nom, téléphone, email (voir ci-dessus). Rôle et organisation en lecture seule, dans la colonne de droite. Mot de passe : section sous l'email, mot de passe actuel, nouveau et confirmation (`Password::checkForm()`, mêmes règles que le reset), POST compté dans la limitation. Après le changement : jetons valables du compte annulés, session régénérée avec la nouvelle empreinte (`Auth::refresh()`) : l'utilisateur reste connecté, ses autres sessions tombent.

## Tableau de bord

`/admin` (`admin`, `DashboardController`, `auth: 'user'`) : une carte par fichier `templates/<module>/dashboard/<carte>.twig` d'un module actif ; un module peut en avoir plusieurs. Identifiant `Module/carte` (`Communication/subscribers`), nom de carte en `[a-z0-9-]`. Rien à déclarer pour avoir une carte : `admin/index.twig` ne nomme aucun module, il boucle sur la liste donnée par le contrôleur ; une extension ajoute sa carte sans toucher au cœur, comme pour le menu.

**Cartes**
- Le cœur crée la colonne, le module ne fournit que la carte (`card shadow-sm h-100`) : un module ne peut pas casser la grille
- Rendu par `module('Communication', 'dashboard', 'subscribers')` : `dashboard/subscribers.twig` avec les données de `src/Dashboard/Subscribers.php` s'il existe (classe invocable, comme `Block` ; pas d'abstract tant qu'il n'y a rien à partager : à revoir avec les rôles, pour l'accès par carte)
- Deux largeurs, déclarées par carte dans `module.json` (`"dashboard": {"subscribers": "wide"}`, carte absente : normale) :

| | Mobile | Tablette (`md`) | Grand écran (`xl`) |
|---|---|---|---|
| Normale | toute la largeur | 1/2 | 1/3 (`col-12 col-md-6 col-xl-4`) |
| Large (`wide`) | toute la largeur | toute la largeur | 2/3 (`col-12 col-xl-8`) |

**Ordre** (par utilisateur, `user.preferences.dashboard`) : les cartes de la liste enregistrée, puis les autres. Ordre par défaut (rien d'enregistré, ou cartes absentes de la liste) : celui de `DashboardController::DEFAULT_ORDER` pour les cartes du cœur (Janaza, Abonnés, Articles, Organisations), puis les autres (cœur, puis extensions, par nom de module puis de carte) ; un nom sans carte est ignoré.

**Déplacement** : glisser-déposer par la poignée (SortableJS, `@admin/ts/dashboard.ts`, cachée sans JS). Au lâcher, `POST /admin/dashboard` (CSRF) ; le serveur ne garde que les noms qui ont une carte, sans doublon. Échec : la carte revient, notification d'erreur.

**Cartes du cœur** (5 dernières, état vide sinon, pas encore de lien vers les listes) :
- `Admin/organizations` : la principale (nom, ville ; l'avertissement des coordonnées incomplètes reste sur la page Organisations seulement), une ligne par secondaire active (les désactivées n'y figurent pas ; 5 premières par nom, lien vers sa fiche, ville ; « +N autres » au-delà), lien « Gérer ». Visible par tous ; liens vers les fiches et « Gérer » affichés à l'admin seulement (pages `auth: 'admin'` : jamais de lien vers une 403)
- `Article/latest` : derniers articles (`Publication::latest('article')`), brouillon signalé
- `Janaza/latest` : dernières janaza par date de prière, mosquée, annulée ou brouillon signalés (`Janaza\Model\Janaza`)
- `Communication/subscribers` (large) : abonnés actifs, push, mail, et mail par choix news / janaza / digest (`Communication\Model\Subscription`). Pas encore de colonne de confirmation du mail : compte `is_activated`

**Asma** (`modules/Extension/Asma`, extension d'exemple, activée par l'install, carte `Asma/daily-name`) : nom d'Allah du jour, en arabe (texte verbatim de at-Tirmidhī 3507, hadith-api, domaine public) et en transcription simple écrite par nous. « Allah » puis les 98 noms du hadith. Jour = jours écoulés depuis le 1er Muharram 1 (19 juillet 622 grégorien proleptique) modulo 99, fuseau par défaut de PHP. En bas du cadre, sur une ligne : « Liste rapportée par at-Tirmidhī (n° 3507) », formule qui ne cite pas le hadith comme preuve (classé daʿīf par la source) ; le hadith lui-même n'est jamais affiché. Détail dans le README du module.

## Barre de debug

En bas de toutes les pages en `APP_ENV=dev`, admin compris. Lien « Admin » (icône `gear`, absent sur les pages admin) à la suite des compteurs (`path('admin')`, vers `/login` hors connexion) ; tout à droite, un bouton fermer retire la barre de la page, elle revient au rechargement. La barre du haut n'affiche jamais de détail technique (erreur, requête, trace) : ce rôle reste à la barre de debug.
