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
- Pour l'instant : Tableau de bord, Site, Organisation, Modules (`specs/modules.md`). Les autres entrées arrivent avec leurs modules
- Version de Yawasla en bas du menu

## Barre du haut

Écrite en dur dans `admin/layout.twig`.

- Nom du site, lien « Ouvrir le site » vers `/`
- Langue (même page dans l'autre langue, via `locale_urls()`)
- Menu utilisateur : prénom, déconnexion (`POST /logout` avec CSRF)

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

- Une méthode par page comme `/login` : `Form::validate()`, puis flash et 303 (Site : même URL ; organisation : liste) ; erreurs réaffichées sur place
- Partagé avec l'install : règles (`Setting::FIELDS`, `Organization::FIELDS`), partials `main/partials/site-fields.twig` et `organization-fields.twig` (`full` pour tous les champs), `@main/ts/seo.ts`, traductions dans `Core/Main`

**Site** : `site_url`, `site_name`, `site_description` dans `config` (`Setting::get()` / `set()`), avec le guide SEO de l'install.
- `site_url` ne sert qu'aux liens des mails : fausse, elle bloque la connexion. Acceptée seulement si identique à l'adresse où l'admin est ouvert (`Host` sert à cette vérification, jamais aux liens)
- Secours : `php bin/console config site_url <url>`
- À droite du formulaire (dessous sur mobile), une carte à part (outils de dev, rarement utilisés, hors de la barre du haut) : interrupteur « Maintenance », allumé quand le site l'est, et « Vider le cache » (`Yawasla\Core\Cache::clear()`, partagé avec `cache:clear`) : `SystemController`, `POST /admin/maintenance` et `/admin/cache`, admin uniquement, CSRF, flash
- Retour sur la page d'origine par le champ `back` : accepté seulement s'il commence par `/admin` (après le préfixe d'installation), sinon accueil de l'admin, et toujours via `redirect()`

**Organisations** : la principale et ses secondaires (`specs/database.md`).
- Liste : la principale, puis les secondaires par nom. Ajouter, modifier une secondaire ; la principale se modifie mais ne se supprime pas
- Supprimer une secondaire : bouton sur sa page, refusé (flash) si des news, janaza ou utilisateurs y sont rattachés ; la principale n'a pas le bouton et la suppression est aussi refusée côté serveur
- Champs : nom (requis, unique sans tenir compte de la casse : erreur sur le champ), identifiant libre « (SIREN, RNA, etc.) », email, téléphone, fax, adresse, code postal, ville, pays, site web. Champ vidé : `NULL`
- Pas d'affichage public pour l'instant
- Coordonnées incomplètes (`Organization::incomplete()` : adresse, ville, email ou téléphone vide) : avertissement sous la principale dans la liste, et sur sa carte du tableau de bord
- Nom vérifié en temps réel dans l'admin (`admin_organizations_check`, Shader UI) ; l'enregistrement reste la protection

## Tableau de bord

`/admin` (`admin`, `DashboardController`) : une carte par fichier `templates/<module>/dashboard/<carte>.twig` d'un module actif ; un module peut en avoir plusieurs. Identifiant `Module/carte` (`Communication/subscribers`), nom de carte en `[a-z0-9-]`. Rien à déclarer pour avoir une carte : `admin/index.twig` ne nomme aucun module, il boucle sur la liste donnée par le contrôleur ; une extension ajoute sa carte sans toucher au cœur, comme pour le menu.

**Cartes**
- Le cœur crée la colonne, le module ne fournit que la carte (`card shadow-sm h-100`) : un module ne peut pas casser la grille
- Rendu par `module('Communication', 'dashboard', 'subscribers')` : `dashboard/subscribers.twig` avec les données de `src/Dashboard/Subscribers.php` s'il existe (classe invocable, comme `Block` ; pas d'abstract tant qu'il n'y a rien à partager : à revoir avec les rôles, pour l'accès par carte)
- Deux largeurs, déclarées par carte dans `module.json` (`"dashboard": {"subscribers": "wide"}`, carte absente : normale) :

| | Mobile | Tablette (`md`) | Grand écran (`xl`) |
|---|---|---|---|
| Normale | toute la largeur | 1/2 | 1/3 (`col-12 col-md-6 col-xl-4`) |
| Large (`wide`) | toute la largeur | toute la largeur | 2/3 (`col-12 col-xl-8`) |

**Ordre** (par utilisateur, `user.preferences.dashboard`) : les cartes de la liste enregistrée, puis les autres (cœur, puis extensions, par nom de module puis de carte) ; un nom sans carte est ignoré.

**Déplacement** : glisser-déposer par la poignée (SortableJS, `@admin/ts/dashboard.ts`, cachée sans JS). Au lâcher, `POST /admin/dashboard` (CSRF) ; le serveur ne garde que les noms qui ont une carte, sans doublon. Échec : la carte revient, notification d'erreur.

**Cartes du cœur** (5 dernières, état vide sinon, pas encore de lien vers les listes) :
- `Admin/organizations` : la principale (nom, ville, avertissement si adresse, ville, email ou téléphone manque), une ligne par secondaire (5 premières par nom, lien vers sa fiche, ville ; « +N autres » au-delà), lien « Gérer »
- `Article/latest` : derniers articles (`Publication::latest('article')`), brouillon signalé
- `Janaza/latest` : dernières janaza par date de prière, mosquée, annulée ou brouillon signalés (`Janaza\Model\Janaza`)
- `Communication/subscribers` (large) : abonnés actifs, push, mail, et mail par choix news / janaza / digest (`Communication\Model\Subscription`). Pas encore de colonne de confirmation du mail : compte `is_activated`

**Asma** (`modules/Extension/Asma`, extension d'exemple, activée par l'install, carte `Asma/daily-name`) : nom d'Allah du jour, en arabe (texte verbatim de at-Tirmidhī 3507, hadith-api, domaine public) et en transcription simple écrite par nous. « Allah » puis les 98 noms du hadith. Jour = jours écoulés depuis le 1er Muharram 1 (19 juillet 622 grégorien proleptique) modulo 99, fuseau par défaut de PHP. En bas du cadre, sur une ligne : « Liste rapportée par at-Tirmidhī (n° 3507) », formule qui ne cite pas le hadith comme preuve (classé daʿīf par la source) ; le hadith lui-même n'est jamais affiché. Détail dans le README du module.

## Barre de debug

En bas de toutes les pages en `APP_ENV=dev`, admin compris. Lien « Admin » (icône `gear`, absent sur les pages admin) à la suite des compteurs (`path('admin')`, vers `/login` hors connexion) ; tout à droite, un bouton fermer retire la barre de la page, elle revient au rechargement. La barre du haut n'affiche jamais de détail technique (erreur, requête, trace) : ce rôle reste à la barre de debug.
