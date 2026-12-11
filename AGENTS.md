# Yawasla — Contexte projet

Newsroom en ligne pour les mosquées et associations musulmanes (Janaza, actualités, appels au don…), diffusée par web push et mail, sans appli à installer. Open source (Apache 2.0), auto-hébergé.

**Deux critères arbitrent tout : facilité et sécurité.** Facile à installer et à maintenir par un débutant ; sécurisé par défaut, car un site compromis qui publie au nom d'une mosquée nuit durablement à son image. Moins de code = moins de surface d'attaque : en cas de doute, la solution la plus simple.

## Méthode de travail

- **Le porteur du projet décide de ce qu'on fait.** L'agent ne propose pas de plan ni de refonte de sa propre initiative
- On réfléchit ensemble sur chaque sujet ; l'agent donne son avis quand on le lui demande
- L'agent ne code qu'une fois l'accord explicite obtenu, uniquement ce qui a été validé, puis le porteur relit
- Ce fichier n'est mis à jour que sur demande, ou pour une décision critique

## Principes

Repères plutôt que règles : ils ne doivent pas freiner le développement, tant que ça reste simple et sûr.

- PHP rendu côté serveur, Twig pour les vues
- Front : Bootstrap (CSS et JS, installé par npm et compilé avec nos sources), nos styles en SCSS, nos scripts en TypeScript, le tout compilé par Vite
- Noms de classes, méthodes et messages d'erreur en anglais ; classes abstraites préfixées par `Abstract`
- Classes simples ; singletons via le trait `Singleton` pour les services transverses (`Config`, `Router`, `Translator`, `Connection`, `Debug`)
- Base de données via Medoo, appelé dans `Model/`
- Erreur attrapée : `trigger_error(…, E_USER_WARNING)`, jamais `error_log()` (barre de debug en dev, `php.log` partout)
- Une dépendance ou un outil de plus seulement s'il simplifie vraiment
- Le cœur n'est pas modifié par l'utilisateur : il passe par un module dans `modules/Extension/` et par `templates/custom.twig`

## Environnement

- PHP 8.1+ ; SQLite par défaut, MySQL / MariaDB en option
- SSL obligatoire (web push, cookies `Secure`). Hébergement cible : mutualisé (OVH, cPanel) comme VPS
- Dev uniquement : Node 22+ et Vite pour compiler le SCSS et le TypeScript. Les fichiers compilés ne sont pas versionnés : les archives de release à télécharger pour l'installation les contiennent, l'installation n'a donc pas besoin de Node

## Specs

Le détail est dans `specs/` : lire le fichier concerné avant de travailler sur une partie, le mettre à jour avec ce qui a été validé.

| Fichier | Contenu |
|---|---|
| `structure.md` | arborescence, parcours d'une requête, assets |
| `database.md` | tables, relations, choix et conventions |
| `auth.md` | accès des routes, connexion en deux temps, jetons, limitation, session, reset |
| `modules.md` | format d'un module, noms, blocs, traductions, mise à jour, activation |
| `admin.md` | layout de l'admin, menu déclaré par les modules, barre du haut, maintenance |
| `migration.md` | écriture des migrations, `Migrator`, traduction vers SQLite, changement de serveur SQL |
| `media.md` | médias (images, PDF, audio, vidéo) : envoi, ré-encodage, accès par slug, variantes, insertion dans un article |
| `subscription.md` | abonnements push et mail, confirmation, digest |
| `roadmap.md` | ce qui est décidé, dans l'ordre, avec son statut |
| `ideas.md` | pistes non décidées |

## Sécurité

**Aucun commentaire dans le code** (projet open source) : le pourquoi des protections est ici, nulle part ailleurs.

Règles :
- Twig échappe tout : `|raw` uniquement sur du HTML de confiance
- Requête lue par `Http\Request` (`post()`, `input()`, `param()`, `ip()`, `isHttps()`…), jamais par `$_SERVER`, `$_GET` ni `$_POST` ; `input()` (POST) et `param()` (URL) ne renvoient qu'une chaîne ou `null`
- Rien de la requête HTTP en nom de colonne, clé Medoo, chemin de fichier ou `redirectExternal()`
- Pas d'URL absolue en base ; liens des mails depuis le domaine en base, jamais l'en-tête `Host`
- Pas de JS ni de style inline, pas de CDN : la CSP l'interdit, tout ajout externe doit y être déclaré
- Uploads : liste blanche restreinte (JPEG, PNG, WebP, PDF, MP3, M4A, MP4, MOV), type lu dans le contenu ; tout le reste refusé (un SVG ou un HTML exécuterait du JS sur le domaine). Images toujours ré-encodées par GD : `specs/media.md`
- Tout contrôleur `/admin` hérite d'`AbstractAdminController` ; l'accès se déclare dans la route (`auth`), jamais à la main dans le contrôleur
- Tout POST passe par `Form::validate()` ou `Form::validToken()`

En place :
- `bootstrap.php` envoie les en-têtes (CSP, HSTS sans `includeSubDomains`, `Permissions-Policy` sans caméra, micro, géolocalisation, paiement ni USB, `Cross-Origin-Opener-Policy: same-origin`…) pour tout serveur ; `public/.htaccess` pour les fichiers statiques. `noindex` sur l'admin, la connexion et l'install
- Racine du projet exposée par erreur : `.htaccess` bloque tout, `index.php` répond 503 (nginx non couvert) ; seul l'`index.php` de la racine est autorisé, celui d'un sous-dossier (`vendor/`, extension…) est refusé par `mod_rewrite`
- `data/` et scripts dans `uploads/` refusés par leur `.htaccess`, CSP `sandbox` sur `uploads/` ; `assets/.vite/` refusé par `public/.htaccess`
- Accès vérifié par le Router avant d'instancier le contrôleur : non connecté, `/admin/*` → `/login` (existant ou non : rien ne trahit les routes), ailleurs 404, jamais 405 ; connecté sans le droit → 403. Strict route mode (`STRICT_ROUTES`, activé dans `AbstractAdminController`) : `auth` obligatoire, un oubli plante à la compilation au lieu d'ouvrir la route ; route `/admin` hors `AbstractAdminController`, contrôleur admin hors `/admin` ou en `guest` refusés à la compilation
- POST avec `Sec-Fetch-Site: cross-site` refusé en 403 dans `bootstrap.php`, avant le Router : filet si un contrôleur oublie le jeton CSRF. En-tête absent (vieux navigateur, serveur à serveur) : accepté, le jeton reste la protection
- Debug seulement si `APP_ENV` vaut exactement `dev` ; erreurs jamais affichées au client
- Logs : `zend.exception_ignore_args` forcé (sinon les traces écrivent les arguments, mots de passe compris) et `#[\SensitiveParameter]` sur tout paramètre de mot de passe ; `php.log` tourne à 5 Mo, 10 fichiers au plus (`Core/Log`)
- Langue filtrée par liste blanche ; paramètres de route en 404 s'ils contiennent `/`, `\`, `..` ou un caractère de contrôle
- `redirect()` : chemin interne uniquement (`//`, `/\` et caractères de contrôle mènent ailleurs) ; `redirectExternal()` : `http`/`https`. Sinon, accueil
- Slash final : redirection 301 uniquement vers un chemin interne (même règle que `redirect()`), sinon 404. Chemin de la requête pris tel quel dans `REQUEST_URI`, jamais via `parse_url()` (`//x/feed` deviendrait `/feed`)

## Produit

| Chemin | Rôle |
|---|---|
| `/` | Newsroom publique : infos de l'organisme, publications |
| `/news/{slug}` | Page d'une actualité, balises Open Graph (aperçu WhatsApp/Facebook) |
| `/feed` | **Seule partie PWA** (manifest et service worker limités à `/feed`) : fil, abonnement push et mail |
| `/admin` | Back-office, hors portée du service worker |

- iOS : web push uniquement si le site est ajouté à l'écran d'accueil (iOS 16.4+) → guide dans `/feed`, et le mail reste indispensable

## Remarques

**Authentification** — on part du principe qu'il y aura des attaques
- Session PHP native, fichiers dans `data/sessions`, cookie `Secure`, `HttpOnly`, `SameSite=Lax`
- Connexion en deux temps : identifiants, puis lien à usage unique de 5 min par mail. Le lien ouvre une page avec un bouton qui valide (jamais à l'ouverture : scanners de liens)
- Réponse d'échec uniforme quelle que soit la raison ; limitation par IP

**Mail** : deux voies. Sécurité (connexion, reset) via PHPMailer (SMTP ou `mail()`), indépendante du fournisseur de diffusion. Diffusion des publications via Brevo, interchangeable.

**i18n** : interface du système en fr, en, ar ; langue de l'admin, de la connexion et de l'install dans l'URL (`/admin/fr/…`, `/login/fr/…`, `/install/fr`), celle du front dans `.env` (`APP_LANG`, qui est aussi la langue de ces pages sans préfixe). RTL : propriétés CSS logiques dans nos styles, Bootstrap compilé en `app.rtl.scss` via rtlcss. Langue d'interface ≠ langue du contenu.
