# Authentification

On part du principe qu'il y aura des attaques : un compte compromis publie au nom de la mosquée.

## Deux parties

- **Noyau, `src/Auth/`** : ce dont le Router et les autres modules ont besoin, sans dépendre d'aucun module. `Auth` (accès des routes, utilisateur connecté), `Password` (règles et hachage, partagé avec l'Install), `Throttle` (limitation) ; modèles `User` et `Token` dans `src/Model/`, envoi par `src/Mail/Mailer.php`
- **Module `Core/Auth`**, verrouillé : `LoginController` et ses pages, templates, traductions et mails. Routes : `/login`, `/login/confirm/{token}`, `/login/reset`, `/login/reset/{token}`, `/logout`. Langue dans l'URL comme l'admin (`/login/fr/reset`), sauf `/logout` qui ne fait que déconnecter et rediriger vers `/login` dans la langue du site ; sans préfixe : langue de `APP_LANG`. Le lien du mail garde la langue de la demande, et la connexion mène à l'admin dans cette langue

## Accès des routes

Déclaré dans `#[Route(auth: 'guest'|'user'|'admin')]`, vérifié par le Router : `specs/structure.md`, partie Requête.

- Refus, non connecté : tout chemin sous `/admin`, existant ou non (rien ne trahit les routes), → 302 vers `/login` dans la même langue, sans `?next=` (redirection ouverte) ; ailleurs 404. Connecté sans le droit → 403
- `/login` avec une session active → admin dans la langue de l'URL
- `Auth::allows()` lit `user_id` en session ; sans cookie de session, aucune session n'est démarrée
- L'utilisateur est rechargé depuis la base à chaque requête (`User::findActive()`) : un compte désactivé perd l'accès à sa requête suivante, sa session est vidée

## Connexion

En deux temps, sous `/login` :

1. **Identifiants** : email et mot de passe. Réponse identique quelle que soit l'issue (compte inconnu, désactivé, mauvais mot de passe, IP limitée) ; compte inconnu : le mot de passe est vérifié contre un hash factice de même coût (`Password::verifyDummy()`), jamais haché (`password_hash()` lève une erreur sur `\0` là où `password_verify()` répond `false` : une 500 trahirait le compte). Toute réponse au POST valide de connexion ou de reset dure au moins 1 s (+ 0 à 250 ms au hasard) : l'envoi du mail ne se voit pas au temps de réponse
2. **Lien par mail** : si les identifiants sont bons, un lien à usage unique valable 5 min est envoyé. Il ouvre une page avec un bouton qui valide la connexion (`/login/confirm/{token}`), jamais à l'ouverture (les scanners de liens des messageries l'ouvriraient). Le lien n'est pas lié au navigateur qui a saisi les identifiants : on ouvre souvent le mail sur un autre appareil

À la validation : jeton marqué utilisé (une seule requête l'emporte), compte toujours actif, ID de session régénéré, `user_id` et empreinte du mot de passe (`sha256` du hash) en session, `user.connected_at` mis à jour. À chaque requête, empreinte différente de celle en base → session vidée : un nouveau mot de passe déconnecte toutes les sessions du compte.

## Jetons

Table `token` (`specs/database.md`), `type` = `login`, `reset`, `invite` ou `email` (ces deux derniers : `specs/admin.md`, partie Utilisateurs).

- Jeton aléatoire envoyé dans le lien, seul son hash est stocké (`token_hash`)
- Valable s'il n'a pas expiré (`expired_at`) et n'a pas servi (`used_at` NULL)
- `Token::create()` supprime d'abord les jetons expirés ou utilisés, tous types

## Limitation

5 tentatives (POST des formulaires de connexion et de reset) par heure et par IP (IPv6 : par bloc /64, sinon une adresse par essai contourne la limite ; IPv4 mappée `::ffff:a.b.c.d`, donnée par un serveur en double pile : ramenée à son IPv4, sinon tous les visiteurs IPv4 partagent le même bloc /64 nul ; `REMOTE_ADDR` seul, jamais `X-Forwarded-For` falsifiable), comptées dans un fichier sous `data/cache/`, nommé d'après le hash de l'IP (rien de la requête dans un chemin de fichier). Au-delà : plus de formulaire, et les POST sont redirigés sans être lus. `data/cache/` vidé à la mise à jour remet les compteurs à zéro.

- Connexion validée : compteur de l'IP qui valide supprimé
- Vérifier et compter se font en une seule opération (`Throttle::hit()`), sous verrou `flock` exclusif sur le fichier du compteur : sinon des POST simultanés lisent tous le même compte avant d'écrire et dépassent la limite. `hit()` refuse sans compter au-delà de 5 ; `blocked()` (verrou partagé) ne sert qu'à afficher ou non le formulaire
- Essais de plus d'une heure ignorés à la lecture et retirés à l'écriture suivante, et nettoyage des compteurs périmés une fois sur 100 tentatives : pas d'IP hachées gardées indéfiniment. Jamais de suppression à la lecture : un fichier supprimé pendant qu'une autre requête l'a ouvert lui ferait perdre son essai
- Compteur impossible à écrire : tout est bloqué avec un warning, jamais ouvert (la limitation tomberait en silence)

## Session

Session PHP native (`src/Http/Session.php`) : fichiers dans `data/sessions`, cookie `Secure` (sauf `APP_ENV=dev`), `HttpOnly`, `SameSite=Lax`, ID régénéré à la connexion. CSRF via `Form` sur tous les formulaires.

La session dure 24 h, renouvelées à chaque requête. Cookie de 24 h renvoyé à chaque requête et `gc_maxlifetime` à 24 h : sans activité pendant 24 h, PHP supprime la session, ce qui évite que les sessions abandonnées s'accumulent dans `data/sessions`.

## Déconnexion

`POST /logout` avec CSRF (un formulaire HTML ne sait envoyer que GET et POST ; en GET, un lien venu d'ailleurs déconnecterait l'utilisateur). Session détruite (données, fichier, cookie), puis redirection vers `/login`.

## Reset du mot de passe

Mail via PHPMailer (voie sécurité, indépendante du fournisseur de diffusion), même réponse uniforme que la connexion.

1. `/login/reset` : formulaire avec l'email ; réponse toujours identique (« si un compte existe, un mail a été envoyé »). Compte dans la limitation
2. Lien à usage unique (`type = reset`) valable 30 min : il faut le temps de choisir un mot de passe. Au plus un mail de reset par compte toutes les 5 min (jeton non utilisé plus récent), même réponse : pas d'inondation de la boîte
3. Le lien ouvre le formulaire du nouveau mot de passe (`Password::isValid()`) ; rien ne change à l'ouverture
4. À la validation : compte toujours actif (sinon lien invalide), mot de passe changé (bcrypt, coût 12), jeton marqué utilisé, autres jetons valables du compte annulés, redirection vers `/login` sans connexion automatique (on repasse par les deux temps)


## Mail

- `MAIL_DRIVER` (`smtp`, `mail`, `log`) lu en minuscules, sans espaces ; `MAIL_FROM` vide → warning, mail non envoyé
- `log` (dev) : mail entier ajouté à `data/logs/mail.log`, pas envoyé. Hors `APP_ENV=dev` : ignoré avec un warning, envoi par `mail()`. Jamais dans la barre de debug : un `dev` oublié en prod livrerait le lien à quiconque connaît le mot de passe
