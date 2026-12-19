# News

Module `Core/News` : une news est une publication (`publication.type` = `news`), avec son texte, sa mosquée et son image dans la table `news`. Requiert `Media` (image, médiathèque).

## Contenu

- Titre (`publication.name`, 255 caractères au plus), texte (`news.content`, 255 caractères au plus, sans mise en forme, envoyé tel quel en notification), organisation, image facultative (`specs/media.md`, partie Image d'une publication)
- `digest_included` toujours à `1` : une news va automatiquement dans le digest

## Admin

| Méthode | Chemin | Nom |
|---|---|---|
| GET | `/admin/news` | `admin_news` |
| GET, POST | `/admin/news/new` | `admin_news_new` |
| GET, POST | `/admin/news/{id}` | `admin_news_edit` |
| POST | `/admin/news/preview` | `admin_news_preview_new` |
| GET, POST | `/admin/news/{id}/preview` | `admin_news_preview` |
| POST | `/admin/news/{id}/delete` | `admin_news_delete` |

- `auth: 'user'`. Liste limitée à `Auth::organizationIds()`, plus récentes d'abord, 50 par page. News d'une autre organisation : 404
- Même règle que les médias : seuls l'auteur et un `admin` modifient une news (`NewsAdminController::canEdit()`), 403 sinon
- Organisation choisie par l'admin parmi les actives (et celle de la news, même désactivée) ; imposée pour un user
- « Enregistrer en brouillon » ou « Publier » (bouton `intent`) ; une fois publiée, « Enregistrer » ou « Dépublier ». Brouillon en premier dans le formulaire : la touche Entrée ne publie jamais. Un brouillon enregistré reste sur sa fiche (303 vers `admin_news_edit`) ; les autres actions reviennent à la liste. Pas de publication programmée
- Aperçu dans un nouvel onglet, avec le même contenu que la page publique (`news/article.twig`) et un bandeau « Aperçu ». Depuis la liste (GET, brouillons ; une news publiée a « Voir ») : la version enregistrée, pour qui voit la news dans sa liste. Depuis le formulaire (POST, `formaction`, sans JS) : le texte en cours de saisie, rien n'est enregistré. Langue de l'admin, pas celle du site
- Colonne de droite de la fiche : statut, auteur, organisation, créée le, publiée le, lien public à copier
- News publiée : modifiable, aucun renvoi. Pas d'avertissement tant que l'envoi ne peut pas être vérifié : il viendra avec les envois, d'après la table `notification` (`specs/subscription.md`)

## Front

- `/news/{slug}` : page de la news, balises Open Graph (image : variante `og`)
- `/news` : toutes les news, 20 par page
- Accueil : bloc `module('News')`, 5 dernières, rien s'il n'y en a pas
- Visible si publiée et si son organisation est active, 404 sinon

## Format des liens

Réglage `url_format` (`config`), page Site. Classe `Yawasla\Http\PublicationUrl`, à reprendre pour les janaza et les articles ; les médias gardent leur slug.

| Valeur | Lien |
|---|---|
| `id` (défaut) | `/news/42-priere-de-l-aid` |
| `year` | `/news/2026/42-priere-de-l-aid` |
| `month` | `/news/2026-12/42-priere-de-l-aid` |

- L'id est celui de la publication, la date celle de sa création (jamais modifiée)
- `publication.slug` = `<id>-<titre>`, mis à jour avec le titre ; `<id>` seul si le titre ne donne rien en lettres latines (arabe)
- La page est cherchée par l'id seul : un ancien lien (titre corrigé, format changé) redirige vers le lien actuel
- Redirection en 302, jamais 301 : gardée par le navigateur, une 301 ferait une boucle si l'admin revient au format précédent
