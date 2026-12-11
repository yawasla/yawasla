# Médias

Module `Core/Media` : un média est une publication (`publication.type` = `media`), avec son fichier dans la table `media`. Il se publie, se dépublie et se partage comme toute publication, par son slug.
- Admin : envoi, liste, publication / dépublication, remplacement du fichier, suppression
- Front : `/media/{slug}` (le fichier lui-même), `/media/{slug}/{preset}` (une variante d'image)
- Insertion dans un article : `[media:<id>]` dans le contenu, jamais une URL. Jamais dans une news : son contenu part tel quel en notification, texte seul
- Image d'une news ou d'un article : `news.media_id`, `article.media_id` (partie Image d'une publication)

Images, PDF et audio (prêches) seulement, liste blanche restreinte, élargie à l'usage si un besoin arrive. Médias de la principale, comme les articles (`specs/database.md`).

## Types autorisés

| Type | Vérification | Enregistré |
|---|---|---|
| Image : JPEG, PNG, WebP | `finfo` et `getimagesize()` | ré-encodée par GD (partie Envoi), variantes |
| PDF | `finfo` = `application/pdf` et fichier qui commence par `%PDF-` | tel quel, sans variante |
| Audio : MP3, M4A | `finfo` (`audio/mpeg`, `audio/mp4` / `audio/x-m4a`) | tel quel, sans variante |

Type toujours lu dans le contenu, jamais par l'extension ni le type envoyé par le navigateur. Tout le reste refusé : SVG, GIF, HTML (un SVG ou un HTML exécuterait du JS sur le domaine), Word, Excel (macros)…

PDF et audio ne peuvent pas être ré-encodés comme une image (il faudrait ffmpeg pour l'audio) : gardés tels quels, métadonnées comprises (auteur, logiciel, tags ID3…). Un PDF peut contenir du JavaScript, exécuté par la visionneuse du navigateur, isolée de la page et du domaine. Jamais servis autrement que sous leur type (`application/pdf`, `audio/mpeg`, `audio/mp4`) avec `nosniff` (partie Accès).

## Fichiers

- Original dans `public/uploads/AAAA/MM/<nom>.<ext>` (année et mois de l'envoi), `<nom>` aléatoire (`bin2hex(random_bytes(16))`) : jamais devinable, jamais tiré du nom envoyé. Extension fixée par le type détecté (`webp`, `jpg`, `png`, `pdf`, `mp3`, `m4a`)
- Variantes d'une image à côté : `<nom>-<preset>.<ext>`
- `media.path` : chemin relatif à `uploads/` (`2026/12/<nom>.webp`) ; `media.filename` : nom d'origine, pour l'affichage seulement, jamais dans un chemin ni un en-tête ; `media.mime`, `media.size` : ceux du fichier enregistré, pas de l'envoi
- `.htaccess` de `uploads/` inchangé : scripts refusés, CSP `sandbox`

## Envoi

Toute vérification avant d'écrire quoi que ce soit, toutes les erreurs affichées d'un coup (`Form::validate()`).

1. Erreur d'upload PHP (`UPLOAD_ERR_*`), poids au-delà de la limite
2. Type lu dans le contenu (partie Types autorisés)
3. PDF, audio : enregistré tel quel, fin. Image : suite des étapes
4. Dimensions lues par `getimagesize()` avant de décoder, refus au-delà d'un plafond en pixels : une petite image peut décoder en plusieurs Go et faire tomber PHP. Plafond tiré de `memory_limit` (environ 5 octets par pixel pour GD, avec une marge) : refus avec un message clair (« image trop grande pour ce serveur ») plutôt qu'une erreur fatale
5. Orientation EXIF appliquée si l'extension `exif` est là, sinon image laissée telle quelle
6. **Toujours ré-encodée par GD** : neutralise un fichier piégé (image valide qui contient un script) et retire les métadonnées (EXIF, position GPS d'une photo de téléphone)
7. Plus grand côté ramené à 2000 px, jamais agrandie
8. Enregistrée en WebP si GD le gère (`imagetypes() & IMG_WEBP`), sinon en JPEG
9. Variantes générées dans la foulée (partie Variantes)

Pas de limite de poids à nous, quel que soit le type : celle du serveur, la plus petite d'`upload_max_filesize` et `post_max_size`, affichée dans le formulaire. L'hébergeur la règle, l'admin la monte s'il veut envoyer de longs prêches. `post_max_size` dépassé vide `$_POST` : le jeton CSRF manque, l'erreur affichée doit dire que le fichier est trop lourd, pas que le formulaire a expiré.

## Accès

`/media/{slug}` et `/media/{slug}/{preset}` : route PHP (`auth: 'guest'`) qui envoie le fichier si la publication est publiée (`is_published`, `published_at` passé), 404 sinon. Rien n'expose le chemin `uploads/` : le lien partagé est toujours `/media/{slug}`.
- Envoi par `readfile()`, `Content-Type` depuis `media.mime`, `X-Content-Type-Options: nosniff`, `Content-Disposition: inline` : image, PDF et audio s'ouvrent dans le navigateur. Aucun nom de fichier dans l'en-tête
- Requêtes partielles (`Range` → 206, `Accept-Ranges: bytes`, une seule plage, plage invalide → 416) : sans elles, Safari iOS ne lit pas l'audio et on ne peut pas avancer dans un prêche. Envoi par morceaux (`fopen()` / `fseek()`), jamais le fichier entier en mémoire
- Cache navigateur : `Cache-Control: public, max-age=3600` et `ETag` calculé sur `media.path` (`If-None-Match` → 304). Le chemin change au remplacement et à la dépublication, l'`ETag` aussi. Un média dépublié reste au plus une heure dans le cache de qui l'a déjà vu
- Preset inconnu, variante absente du disque ou preset demandé sur un PDF ou un audio : 404, **jamais de génération sur une requête publique** (un bot ne doit pas pouvoir faire travailler GD ni remplir le disque)

**Dépublication** : la route répond 404 aussitôt ; l'original et ses variantes sont renommés avec un nouveau `<nom>` aléatoire, `media.path` mis à jour : un lien direct vers `uploads/` qui aurait circulé ne marche plus. Republication : rien à faire, `/media/{slug}` remarche.

**Remplacement du fichier** : nouvel envoi complet (étapes ci-dessus), ancien original et anciennes variantes supprimés. Le slug, donc le lien partagé, ne change pas. Le type peut changer (une image remplacée par un PDF…).

## Variantes

Images seulement. Deux préréglages, fixés par le cœur ; jamais de paramètres libres dans l'URL (`w400`, `h300`… : variantes en nombre infini).

| Préréglage | Taille | Recadrage | Format | Usage |
|---|---|---|---|---|
| `thumb` | 400 × 400 | `cover` | celui de l'original | listes de l'admin, cartes |
| `og` | 1200 × 630 | `cover` | JPEG (WebP mal lu par certains aperçus de liens) | Open Graph d'une news ou d'un article |

- Générées toutes à l'envoi, par l'utilisateur connecté qui envoie : seul lui fait travailler GD
- Pas de préréglage déclaré par les modules pour l'instant, ni d'autre effet de GD (`imagefilter()`, filigrane) : quand un besoin arrive
- Dans un article, l'image affichée est l'original (plus grand côté au maximum)

## Insertion dans un article

Le contenu porte `[media:<id>]`, remplacé à l'affichage :
- Image publiée → `<img>` vers `/media/{slug}`
- PDF publié → lien vers `/media/{slug}`, texte `media.filename` (échappé), ouvert dans un nouvel onglet (`target="_blank" rel="noopener"`)
- Audio publié → lecteur `<audio controls preload="none">` vers `/media/{slug}`, avec `media.filename` (échappé) en titre ; `preload="none"` : rien n'est téléchargé tant qu'on n'appuie pas sur lecture. Permis par la CSP actuelle (`default-src 'self'`)
- Dépublié ou supprimé → rien. Un article ne montre jamais d'image ni de lien cassés
- Dépublier ou supprimer un média utilisé : avertissement « utilisé dans N publications » (recherche de `[media:<id>]` dans les contenus, et de `news.media_id` / `article.media_id`)

## Image d'une publication

`news.media_id` et `article.media_id` (`NULL`, clé étrangère vers `media`) : une image par news ou par article.
- News : aperçu Open Graph de `/news/{slug}` (variante `og`). Jamais dans les notifications : texte seul
- Article : image de couverture (l'original) et aperçu Open Graph (variante `og`)
- Envoyée depuis le formulaire de la news ou de l'article (crée un média, publié avec elle), ou choisie parmi les médias existants
- Image seulement, jamais un PDF ni un audio
- Média dépublié : ni couverture ni `og:image`, jamais d'image cassée

## Suppression

Depuis l'admin, après confirmation (avec l'avertissement « utilisé dans N publications ») :
- Fichiers supprimés : original et variantes
- `news.media_id` et `article.media_id` qui le désignent remis à `NULL` (clé étrangère : jamais `0`)
- Lignes `media` et `publication` supprimées ; le slug est libéré, `/media/{slug}` répond 404
- `[media:<id>]` dans les contenus laissé tel quel : rien ne s'affiche à sa place (partie Insertion), à retirer à la main
- Le tout en une transaction pour la base ; fichiers supprimés après la validation (un fichier orphelin vaut mieux qu'une ligne qui pointe vers un fichier absent)
