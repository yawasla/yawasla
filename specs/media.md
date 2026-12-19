# Médias

Module `Core/Media` : un média est une publication (`publication.type` = `media`), avec son fichier dans la table `media`. Il se publie, se dépublie et se partage comme toute publication, par son slug.
- Admin : envoi, liste, fiche avec aperçu, publication / dépublication, remplacement du fichier, suppression (partie Admin)
- Front : `/media/{slug}` (le fichier lui-même), `/media/{slug}/{preset}` (une variante d'image)
- Insertion dans un article : `[media:<id>]` dans le contenu, jamais une URL. Jamais dans une news : son contenu part tel quel en notification, texte seul
- Image d'une news ou d'un article : `news.media_id`, `article.media_id` (partie Image d'une publication)

Images, PDF, audio (prêches) et vidéo seulement, liste blanche restreinte, élargie à l'usage si un besoin arrive. Médias de la principale, comme les articles (`specs/database.md`).

## Types autorisés

| Type | Vérification | Enregistré |
|---|---|---|
| Image : JPEG, PNG, WebP | `finfo` et `getimagesize()` | ré-encodée par GD (partie Envoi), variantes |
| PDF | `finfo` = `application/pdf` et fichier qui commence par `%PDF-` | tel quel, sans variante |
| Audio : MP3, M4A | `finfo` (`audio/mpeg`, `audio/mp4` / `audio/x-m4a`) | tel quel, sans variante |
| Vidéo : MP4, MOV | `finfo` (`video/mp4`, `video/quicktime`) | tel quel, sans variante ni vignette |

Type toujours lu dans le contenu, jamais par l'extension ni le type envoyé par le navigateur. Tout le reste refusé : SVG, GIF, HTML (un SVG ou un HTML exécuterait du JS sur le domaine), Word, Excel (macros)…

PDF, audio et vidéo ne peuvent pas être ré-encodés comme une image (il faudrait ffmpeg pour l'audio et la vidéo) : gardés tels quels, métadonnées comprises (auteur, logiciel, tags ID3…). Un PDF peut contenir du JavaScript, exécuté par la visionneuse du navigateur, isolée de la page et du domaine. Jamais servis autrement que sous leur type (`application/pdf`, `audio/mpeg`, `audio/mp4`) avec `nosniff` (partie Accès).

## Fichiers

- Original dans `public/uploads/AAAA/MM/<nom>.<ext>` (année et mois de l'envoi), `<nom>` aléatoire (`bin2hex(random_bytes(16))`) : jamais devinable, jamais tiré du nom envoyé. Extension fixée par le type détecté (`webp`, `jpg`, `png`, `pdf`, `mp3`, `m4a`, `mp4`, `mov`)
- Variantes d'une image à côté : `<nom>-<preset>.<ext>`
- `media.path` : chemin relatif à `uploads/` (`2026/12/<nom>.webp`) ; `media.filename` : nom d'origine, pour l'affichage seulement, jamais dans un chemin ni un en-tête ; `media.mime`, `media.size` : ceux du fichier enregistré, pas de l'envoi
- `.htaccess` de `uploads/` inchangé : scripts refusés, CSP `sandbox`

## Envoi

Toute vérification avant d'écrire quoi que ce soit, toutes les erreurs affichées d'un coup (`Form::validate()`).

1. Erreur d'upload PHP (`UPLOAD_ERR_*`), poids au-delà de la limite
2. Type lu dans le contenu (partie Types autorisés)
3. PDF, audio, vidéo : enregistré tel quel, fin. Image : suite des étapes
4. Dimensions lues par `getimagesize()` avant de décoder, refus au-delà d'un plafond en pixels : une petite image peut décoder en plusieurs Go et faire tomber PHP. Plafond tiré de `memory_limit` (environ 5 octets par pixel pour GD, avec une marge), et 100 Mpx dans tous les cas (`memory_limit` à `-1`) : refus avec un message clair (« image trop grande pour ce serveur ») plutôt qu'une erreur fatale
5. Orientation EXIF appliquée si l'extension `exif` est là, sinon image laissée telle quelle
6. **Toujours ré-encodée par GD** : neutralise un fichier piégé (image valide qui contient un script) et retire les métadonnées (EXIF, position GPS d'une photo de téléphone)
7. Plus grand côté ramené à 2000 px, jamais agrandie
8. Enregistrée en WebP si GD le gère (`imagetypes() & IMG_WEBP`), sinon en JPEG
9. Variantes générées dans la foulée (partie Variantes)

Pas de limite de poids à nous, quel que soit le type : celle du serveur, la plus petite d'`upload_max_filesize` et `post_max_size`, affichée dans le formulaire. L'hébergeur la règle, l'admin la monte s'il veut envoyer de longs prêches. `post_max_size` dépassé vide `$_POST` : le jeton CSRF manque, l'erreur affichée doit dire que le fichier est trop lourd, pas que le formulaire a expiré.

## Accès

`/media/{slug}` et `/media/{slug}/{preset}` : route PHP (`auth: 'guest'`) qui envoie le fichier si la publication est publiée (`is_published`, `published_at` passé), 404 sinon. Rien n'expose le chemin `uploads/` : le lien partagé est toujours `/media/{slug}`.
- `Content-Type` depuis `media.mime`, `X-Content-Type-Options: nosniff`, `Content-Disposition: inline` : image, PDF, audio et vidéo s'ouvrent dans le navigateur. Aucun nom de fichier dans l'en-tête
- Requêtes partielles (`Range` → 206, `Accept-Ranges: bytes`, une seule plage, plage invalide → 416) : sans elles, Safari iOS ne lit ni l'audio ni la vidéo, et on ne peut pas avancer dans un prêche. Envoi par morceaux (`fopen()` / `fseek()`), jamais le fichier entier en mémoire
- Cache navigateur : `Cache-Control: public, max-age=3600` et `ETag` calculé sur le nom du fichier envoyé et son poids (`If-None-Match` → 304). Le chemin change au remplacement et à la dépublication, l'`ETag` aussi. Un média dépublié reste au plus une heure dans le cache de qui l'a déjà vu
- Preset inconnu, variante absente du disque ou preset demandé sur autre chose qu'une image : 404, **jamais de génération sur une requête publique** (un bot ne doit pas pouvoir faire travailler GD ni remplir le disque)

**Envoi du fichier** écrit une seule fois, dans une classe partagée avec la route de l'admin (partie Admin) : seule la vérification d'accès change. `/media/{slug}` ne démarre jamais de session : il ne lit ni ne dépend de la connexion.

**Dépublication** : la route répond 404 aussitôt ; l'original et ses variantes sont renommés avec un nouveau `<nom>` aléatoire, `media.path` mis à jour : un lien direct vers `uploads/` qui aurait circulé ne marche plus. Republication : rien à faire, `/media/{slug}` remarche.

**Remplacement du fichier** : nouvel envoi complet (étapes ci-dessus), ancien original et anciennes variantes supprimés. Le slug, donc le lien partagé, ne change pas. Le type peut changer (une image remplacée par un PDF…).

## Variantes

Images seulement. Deux préréglages, fixés par le cœur ; jamais de paramètres libres dans l'URL (`w400`, `h300`… : variantes en nombre infini).

| Préréglage | Taille | Recadrage | Format | Usage |
|---|---|---|---|---|
| `thumb` | 400 × 400 | `cover` | celui de l'original | listes de l'admin, cartes |
| `og` | 1200 × 630 | `contain` : image entière centrée (toute la hauteur en portrait), côtés de la moyenne des couleurs des 4 pixels de coin (transparence mêlée à du blanc) | JPEG (WebP mal lu par certains aperçus de liens) | Open Graph d'une news ou d'un article |

- Générées toutes à l'envoi, par l'utilisateur connecté qui envoie : seul lui fait travailler GD
- Pas de préréglage déclaré par les modules pour l'instant, ni d'autre effet de GD (`imagefilter()`, filigrane) : quand un besoin arrive
- Dans un article, l'image affichée est l'original (plus grand côté au maximum)

## Insertion dans un article

Le contenu porte `[media:<id>]`, remplacé à l'affichage :
- Image publiée → `<img>` vers `/media/{slug}`, `alt` = `media.alt` (partie Texte alternatif)
- PDF publié → lien vers `/media/{slug}`, texte `media.filename` (échappé), ouvert dans un nouvel onglet (`target="_blank" rel="noopener"`)
- Audio publié → lecteur `<audio controls preload="none">` vers `/media/{slug}`, avec `media.filename` (échappé) en titre ; `preload="none"` : rien n'est téléchargé tant qu'on n'appuie pas sur lecture. Permis par la CSP actuelle (`default-src 'self'`)
- Vidéo publiée → lecteur `<video controls preload="metadata">` vers `/media/{slug}`, même règle
- Dépublié ou supprimé → rien. Un article ne montre jamais d'image ni de lien cassés
- Dépublier ou supprimer un média utilisé : avertissement « utilisé dans N publications » (recherche de `[media:<id>]` dans les contenus, et de `news.media_id` / `article.media_id`)

## Image d'une publication

`news.media_id` et `article.media_id` (`NULL`, clé étrangère vers `media`) : une image par news ou par article.
- News : aperçu Open Graph de `/news/{slug}` (variante `og`). Jamais dans les notifications : texte seul
- Article : image de couverture (l'original) et aperçu Open Graph (variante `og`)
- Choisie dans la médiathèque, un modal ouvert depuis le formulaire (partie Médiathèque)
- Image seulement
- Média dépublié : ni couverture ni `og:image`, jamais d'image cassée

## Médiathèque

Modal partagé par News et Article : `media/admin/picker-field.twig` (champ, dans le formulaire), `media/admin/picker-modal.twig` (modal, hors du formulaire), `@media/ts/picker.ts`. Rien de saisi n'est perdu.
- `GET /admin/media/picker` (`admin_media_picker`) : images publiées en JSON, recherche `q`, 24 par page
- `POST /admin/media/picker` (`admin_media_picker_upload`) : ajoute une image (mêmes vérifications que l'envoi, CSRF) et la sélectionne ; publiée dès l'envoi comme tout média, même si la news reste en brouillon
- Le serveur revérifie à l'enregistrement que le média choisi est une image publiée (ou déjà celle de la news)
- Images seulement pour l'instant. JS nécessaire : sans lui, la news s'enregistre sans image

## Suppression

Depuis l'admin, après confirmation (avec l'avertissement « utilisé dans N publications ») :
- Fichiers supprimés : original et variantes
- `news.media_id` et `article.media_id` qui le désignent remis à `NULL` (clé étrangère : jamais `0`)
- Lignes `media` et `publication` supprimées ; le slug est libéré, `/media/{slug}` répond 404
- `[media:<id>]` dans les contenus laissé tel quel : rien ne s'affiche à sa place (partie Insertion), à retirer à la main
- Le tout en une transaction pour la base ; fichiers supprimés après la validation (un fichier orphelin vaut mieux qu'une ligne qui pointe vers un fichier absent)

## Admin

Module `Core/Media` : entrée de menu dans `module.json` (icône `images`), `MediaAdminController` héritant d'`AbstractAdminController` (`MediaController` pour les routes publiques), `auth: 'user'` sur tout. Tout compte voit et utilise tous les médias (liste, fiche, lien, code `[media:<id>]`) et peut en envoyer. Seuls l'auteur (`publication.user_id`) et un `admin` modifient un média : remplacer, publier / dépublier, texte alternatif, supprimer.
- Limite les dégâts d'un compte volé ou mal intentionné. Remplacer est le plus dangereux : le lien partagé ne change pas, on mettrait n'importe quoi derrière un lien déjà reçu, au nom de la mosquée
- Propriété d'une ligne en base, que la route ne peut pas déclarer (`auth` dit le niveau d'accès, pas à qui appartient le média) : une seule méthode, `MediaAdminController::canEdit()`, appelée par chaque action qui modifie avant tout traitement (aucun travail de GD pour un refus), 403 sinon ; elle masque aussi les actions de la fiche, remplacées par « Seuls son auteur et les administrateurs peuvent le modifier. »
- Auteur désactivé : seul un admin modifie ses médias ; réactivé, il les retrouve

**Page `/admin/media`** : formulaire d'envoi en haut, dans un bloc centré, puis la liste.
- Envoi : un fichier à la fois, par une zone de dépôt (`@media/ts/media.ts`) : le champ fichier, invisible, couvre toute la zone, si bien que cliquer ou déposer un fichier marche aussi sans JS ; le script envoie le formulaire dès qu'un fichier est choisi ou déposé (« Envoi de … », zone désactivée pendant l'envoi), surligne la zone au survol et empêche le navigateur d'ouvrir un fichier lâché à côté. Bouton d'envoi seulement sans JS (`<noscript>`). Pas de champ nom : nom du fichier sans extension (255 caractères au plus). Slug tiré du nom, suffixé (`-2`, `-3`…) s'il est pris : `publication.slug` est unique pour tous les types
- Publié dès l'envoi (`is_published`, `published_at` = maintenant)
- `Form::validate()`, puis flash et 303 vers la liste ; erreurs réaffichées sur place
- Recherche en haut à droite (à côté du titre) : formulaire GET `?q=` sans JS ni CSRF (rien n'est modifié), validé par la loupe ou Entrée. Texte cherché n'importe où dans le nom du média ou le nom du fichier d'origine, sans tenir compte des majuscules (`INSTR(LOWER(…))` : ni joker `%` / `_`, ni échappement à gérer), 100 caractères au plus. Au-dessus de la grille : « N résultats pour « … » » et « Effacer la recherche » ; la pagination garde `q`. Pas de filtre par type
- Liste en grille, plus récents d'abord, 50 par page : variante `thumb` pour une image, icône pour un PDF (`file-pdf`), un audio (`file-audio`) ou une vidéo (`file-video`) ; nom et badge publié / dépublié. Un clic ouvre la fiche

**Fiche `/admin/media/{id}`** : aperçu et actions, sans JS.
- Sous l'aperçu d'une image, hors de son cadre : section « Miniatures », avec la phrase « Remplacez l'image si vous souhaitez modifier les miniatures. », puis les variantes en petite grille non cliquable, avec leur usage (« Vignette 400 × 400 · Listes du site », « Aperçu de partage 1200 × 630 · WhatsApp, Facebook… ») ; pas de réglage du cadrage
- Aperçu : l'image, le lecteur audio ou vidéo, ou le PDF : iframe sur écran large (`/admin/media/{id}/file`, même domaine, permis par `X-Frame-Options: SAMEORIGIN` et `frame-ancestors 'self'` ; jamais d'attribut `sandbox`, Chrome bloquerait le PDF), et toujours un lien qui l'ouvre dans un nouvel onglet (Android et iOS n'affichent pas un PDF en iframe)
- Lien public `/media/{slug}` (avec la mention qu'il répond 404 tant que le média est dépublié), code `[media:<id>]` à copier (bouton de copie à droite de chaque champ, affiché seulement si le navigateur gère `navigator.clipboard` ; icône cochée 2 s et « Copié » annoncé aux lecteurs d'écran), nom d'origine, type, poids, date d'envoi, auteur
- Image : formulaire « Texte alternatif » (`admin_media_alt`, `Form::validate()`, 255 caractères au plus)
- Actions : publier / dépublier (avertissement « utilisé dans N publications » à la dépublication), remplacer le fichier, supprimer (confirmation, même avertissement). Chaque action en POST avec jeton CSRF

**Fichier pour l'admin** : `/admin/media/{id}/file` (l'original, pour l'aperçu de la fiche) et `/admin/media/{id}/preset/{preset}` (une variante : `thumb` pour la liste, `thumb` et `og` sous l'aperçu de la fiche ; nom hors de `Storage::PRESETS` ou autre chose qu'une image : 404), `auth: 'user'`. Un média dépublié répond 404 sur `/media/{slug}` : sans cette route, ni aperçu ni vignette d'un média dépublié.
- Route à part plutôt que `/media/{slug}` qui servirait un compte connecté : l'accès se déclare dans la route, jamais à la main dans le contrôleur ; aucune session sur une route publique (le fichier de session reste verrouillé pendant la requête : 50 vignettes passeraient une par une) ; aucune réponse qui change selon la connexion sous une même URL (un cache intermédiaire servirait l'une à la place de l'autre)
- Même envoi que `/media/{slug}` (classe partagée), publié ou non ; `no-store` envoyé par `AbstractAdminController`
- Session refermée (`session_write_close()`) dès l'accès vérifié par le Router, avant d'envoyer le fichier : sinon les vignettes de la liste attendent chacune la fin de la précédente

## Vidéo

MP4 et MOV, gardés tels quels : pas de ffmpeg, donc ni conversion ni vignette. WMA et WMV refusés : aucun navigateur ne les lit.
- Les iPhone filment par défaut en HEVC (H.265) : lu par Safari, pas toujours par Chrome ni Firefox selon l'appareil. Note sous l'aperçu de la fiche : « Si la vidéo ne se lit pas, veuillez vérifier son format. »
- Poids : une minute de vidéo de téléphone pèse 50 à 200 Mo ; la limite reste celle du serveur, que l'hébergeur devra souvent monter. Espace disque et bande passante d'un mutualisé partent vite

## Texte alternatif

`media.alt` (`VARCHAR(255) NULL`) : description de l'image pour les lecteurs d'écran et quand elle ne charge pas. Jamais le nom du média à la place (tiré du fichier : « IMG_4821 »).
- Images seulement ; saisi sur la fiche, pas à l'envoi (l'envoi part dès le dépôt)
- Vide → `alt=""` : image décorative, passée par les lecteurs d'écran
- Utilisé par `[media:<id>]`, la couverture d'un article et `og:image:alt`. Grille de l'admin : `alt=""`, le nom est écrit sous la vignette
- Attaché au média, pas à chaque utilisation : une image insérée dans deux articles a le même texte. Un texte propre à une insertion (`[media:12 alt="…"]`) viendra si le besoin arrive
