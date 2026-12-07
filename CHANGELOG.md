# Historique des versions

Toutes les évolutions notables d'Optimizr sont consignées ici.

Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et la numérotation suit le [Semantic Versioning](https://semver.org/lang/fr/).

## [7.36.0] - 2026-12-07

### Ajouté
- **Mode de consentement Google** (onglet Cookies › Services ; `functions/cookies.php`, `haptic_tac_google_consent_mode()`). Deux modes, pour Google Analytics 4 (et Google Ads avec Optimizr Pro) :
  - **Basique**, par défaut sur un nouveau site : rien n'est demandé à Google tant que le visiteur n'a pas accepté, ni après un refus ;
  - **Avancé** : le script de Google est chargé à chaque visite et envoie des signaux sans cookie tant que le visiteur n'a pas accepté. Google s'en sert pour estimer les conversions qu'il ne voit pas.
- Filtre `haptic_tarteaucitron_embeds` : contenus intégrés proposés par le bandeau (voir ci-dessous).
- **Aperçu pour le compte connecté** (`js/optimizr-conversions.js`, `haptic_conversions_is_tester()`). Quand un administrateur, un éditeur ou un auteur connecté déclenche une conversion sur le site, un message en bas de l'écran dit quelle action a été reconnue. Voir « Modifié » : cette conversion n'est plus comptée.
- **Contrôle des identifiants dans l'onglet Cookies** (`haptic_cookie_service_clean()`, filtre `haptic_cookie_service_patterns`). Un identifiant Google Analytics (`G-…`), Google Tag Manager (`GTM-…`) et, avec Optimizr Pro, Google Ads (`AW-…`) ou pixel Meta (chiffres) mal formé n'est plus enregistré : un message le signale et l'ancienne valeur reste. Les espaces sont retirés et les minuscules corrigées. L'assistant Suivi des campagnes faisait déjà ce contrôle, pas l'onglet.
- Filtres `haptic_conversions_count_logged_in`, `haptic_conversions_form_inputs` et `haptic_tarteaucitron_expire_days` (voir ci-dessous).
- Test automatique `tests/cookies-consent.php` (40 vérifications).

### Modifié
- **Le plugin dit ce qu'il fait.** Jusqu'ici, le mode avancé était le seul comportement, alors que l'onglet Cookies annonçait « Les services ci-dessous ne sont chargés qu'après accord du visiteur » : à la première visite, avant tout choix, et après un refus, le navigateur demandait `googletagmanager.com/gtag/js`. Les textes de l'onglet Cookies et de l'assistant Suivi des campagnes décrivent maintenant le mode en service.
- **Les sites dont le bandeau est déjà affiché gardent le mode avancé** : rien ne change pour eux à la mise à jour, mais le réglage est là pour passer en basique. Un site qui active le bandeau après cette version part en mode basique.
- **YouTube, Dailymotion, X (Twitter), Facebook et Google Maps sans clé ne sont proposés que sur les pages qui en contiennent** (`haptic_tarteaucitron_embeds()`). Ces services étaient déclarés sur toutes les pages : un visiteur qui cliquait « Tout accepter » chargeait les scripts de Facebook (`connect.facebook.net/…/sdk.js`), de X (`platform.twitter.com/widgets.js`) et de YouTube (`youtube.com/player_api`) sur chaque page, même sans vidéo ni bouton. Le panneau de préférences du bandeau ne liste plus que les services réellement présents.
- **Vos propres essais ne sont plus comptés.** Une conversion faite par un compte connecté qui peut modifier le site (administrateur, éditeur, auteur) n'est plus envoyée à Google Analytics, Google Tag Manager, Google Ads ni Meta, et n'entre plus dans l'onglet Suivi ; le serveur refuse aussi le signal. Un abonné ou un client WooCommerce connecté compte toujours. Pour tester : une fenêtre de navigation privée. Pour revenir au comportement d'avant : `add_filter('haptic_conversions_count_logged_in', '__return_true');`
- **Une page de remerciement n'est comptée qu'à son arrivée**, plus quand le visiteur la recharge ou y revient par le bouton « Précédent » du navigateur. Dans l'assistant, un avertissement s'affiche quand « Formulaire de contact envoyé » et « Page de remerciement vue » sont cochés ensemble : si le formulaire mène à cette page, la même demande compte deux fois.
- **Onglet Suivi : « refusé » et « pas encore répondu » sont distingués.** Le compteur note à part les conversions de visiteurs qui n'avaient pas encore répondu au bandeau (valeur 3 de la colonne `consent`), et la carte « Ce que Google ne voit pas » en donne la part. Les deux restent comptés comme invisibles pour Google. Les conversions déjà enregistrées gardent leur valeur 0, qui mélangeait les deux.
- **Le choix du visiteur est gardé 6 mois au lieu de 12** (`haptic_tarteaucitron_expire_days()`), puis le bandeau revient. Les choix déjà faits gardent leur échéance. Pour une autre durée, en jours : filtre `haptic_tarteaucitron_expire_days`.
- **Moins de données de formulaire dans la page.** L'évènement `optimizr:conversion` joignait toute la saisie du formulaire envoyé (`detail.inputs`). Il ne joint plus que les adresses e-mail, et seulement si les conversions améliorées d'Optimizr Pro sont activées (ou si le filtre `haptic_conversions_form_inputs` renvoie `true`). Rien de cette saisie n'a jamais été envoyé au site ni enregistré.

### Corrigé
- **Les conversions vues à l'ouverture d'une page n'arrivaient pas dans Google Analytics 4** (`js/optimizr-conversions.js`). Une commande WooCommerce, un début de commande, un ajout au panier par formulaire classique, une page de remerciement et une inscription annoncée par le serveur (case cochée à la commande, sous un commentaire, à la création d'un compte) sont envoyés dès que le script d'Optimizr s'exécute. Or `gtag()` n'existe qu'une fois le script de Google chargé par Tarteaucitron, après le chargement de la page : la conversion ne partait nulle part, et une commande, marquée comme envoyée, n'était jamais renvoyée. Ces conversions attendent maintenant `gtag()`, deux minutes au plus ; passé ce délai (visiteur qui refuse, bloqueur de publicité), elles sont abandonnées. Les conversions faites après le chargement (clic sur un numéro, formulaire envoyé) arrivaient déjà.
- **Ces mêmes conversions n'atteignaient pas les scripts qui écoutent `optimizr:conversion`** (Optimizr Pro : Google Ads et Meta). L'évènement était émis pendant la lecture de la page, avant que les scripts placés après celui d'Optimizr n'écoutent. Il est maintenant émis une fois la page lue.
- **Onglet Suivi : ces conversions étaient toujours comptées « sans accord »**, même pour un visiteur qui avait accepté les cookies, parce que le bandeau n'avait pas encore lu son choix. Le signal du compteur attend que Tarteaucitron ait traité ses services (8 secondes au plus), et part de toute façon si le visiteur quitte la page avant. La carte « conversions que Google ne voit pas » était donc surestimée pour les commandes et les pages de remerciement ; les comptes déjà enregistrés ne sont pas corrigés.

### À savoir
- **Mode basique et mesure** : sans accord, Google ne reçoit plus rien, donc ne modélise plus les conversions des visiteurs qui refusent. L'onglet Suivi continue de les compter, sans cookie.
- **Thème qui pilote des lecteurs YouTube par l'API** (`YT.Player`) : le service `youtubeapi` de Tarteaucitron n'a pas de balise à reconnaître et n'est plus déclaré. Pour le garder : `add_filter('haptic_tarteaucitron_embeds', function ($embeds) { $embeds['youtubeapi'] = true; return $embeds; });`
- Un contenu intégré ajouté à la page après son chargement (par un script) n'est pas vu : le même filtre, avec `true`, déclare son service sur toutes les pages.
- Google Tag Manager n'est pas concerné par le mode : il n'est chargé qu'après l'accord, comme avant.
- Vérifié dans Chromium (Playwright) avec un bouchon à la place des serveurs tiers : en mode basique, aucun appel à Google sans choix ni après un refus, et les conversions en attente partent si le visiteur accepte ensuite sur la même page ; en mode avancé, comportement d'avant ; une page sans vidéo ne déclare plus YouTube, une page avec `.youtube_player` le déclare. Pas encore vérifié sur un vrai site.
- Google Tag Manager : la conversion est déposée dans le `dataLayer` même s'il n'existe pas encore, Tag Manager lisant toute sa file à son chargement.
- Conversions : vérifié dans Chromium (Playwright) avec les fichiers du plugin et un bouchon à la place des serveurs de Google et de Meta, pour un visiteur qui accepte, qui refuse et qui n'a pas encore répondu. Pas encore vérifié sur un vrai site avec un compte Google Analytics.
- Optimizr Pro 1.34.5 applique la même attente à Google Ads et à Meta.
- **Un script tiers qui lisait `detail.inputs`** de l'évènement `optimizr:conversion` pour autre chose que l'adresse e-mail ne reçoit plus ces champs : le filtre `haptic_conversions_form_inputs` rétablit les adresses e-mail, pas les autres champs.
- **Durée de 6 mois** : retenue comme la bonne pratique citée par la CNIL. À faire confirmer : la recommandation n'a pas été relue pour cette version.
- Les commandes WooCommerce restent comptées quand l'acheteur arrive sur la page de confirmation, et un remboursement ne retire rien : ce point n'est pas traité ici.
- Ajustements vérifiés dans Chromium (Playwright) avec un bouchon à la place des serveurs tiers : compte connecté (message affiché, rien d'envoyé), page de remerciement rechargée (pas recomptée), valeurs 1, 0 et 3 du consentement. L'écran de l'onglet Cookies et la carte de l'onglet Suivi n'ont pas été vus dans un vrai WordPress.

## [7.35.0] - 2026-12-06

### Ajouté
- **L'inscription à la lettre d'information par une case à cocher est comptée** (onglet Suivi, Google Analytics, Google Tag Manager, Optimizr Pro ; `functions/conversions-optin.php`, `js/optimizr-conversions.js`). Jusqu'ici, seule une inscription faite dans un formulaire MailPoet, Brevo ou Mailchimp for WordPress était vue. Une case « Je souhaite recevoir la newsletter » placée dans un autre formulaire passait inaperçue : l'outil d'emailing inscrit le visiteur côté serveur, sans rien annoncer dans la page. Optimizr reconnaît maintenant la case elle-même :
  - **formulaire de contact** (Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Elementor Pro, Ninja Forms, Formidable) : la case est lue au moment de l'envoi, l'inscription compte quand le message part vraiment, en plus du formulaire envoyé ;
  - **commande WooCommerce** (page de commande classique ou en blocs) : la case est notée sur la commande, l'inscription compte sur la page de confirmation, une seule fois par commande ;
  - **commentaire** et **création de compte WooCommerce** : l'inscription compte sur la page suivante, grâce à un jeton à usage unique ajouté à l'adresse puis retiré de la barre d'adresse. Un commentaire indésirable ne compte pas.
- La case est reconnue par son nom (celui des principaux outils : Mailchimp for WordPress et Mailchimp for WooCommerce, MailPoet, Brevo, Mailjet, Kit, ActiveCampaign, Klaviyo, Omnisend, MailerLite, Sendy, Mailster, AcyMailing, FluentCRM, GetResponse, Constant Contact, Newsletter, Jetpack ; ou un nom contenant newsletter, subscribe, optin…) ou par son libellé, en français comme en anglais (« newsletter », « lettre d'information », « tenez-moi informé », « recevoir vos actualités et offres », « recevoir des communications par e-mail », « Sign me up », « Keep me updated », « receive marketing emails »…). L'outil reconnu part dans le paramètre `method` de l'évènement `sign_up`.
- **Vos propres cases d'inscription** (assistant Suivi des campagnes › Conversions › « Vos cases d'inscription à la lettre », une par ligne) : pour une case au texte inhabituel, saisissez son texte (ou une partie, par exemple « la Gazette du Club ») ou le nom du champ. Elle est alors reconnue comme une inscription, toujours seulement si elle est cochée. Autre moyen, sans réglage : donner à la case, ou à son bloc, la classe CSS `optimizr-newsletter`. Le texte se compare sans tenir compte des majuscules ni de la forme de l'apostrophe (’ ou ').
- Test automatique `tests/conversions-optin.php` (77 vérifications).

### À savoir
- **Une case décochée ne compte jamais.** Les cases qui ne sont pas une inscription sont écartées : suivi des réponses aux commentaires, mémorisation du nom pour les commentaires, consentement SMS, désinscription, « recevoir une copie de ce message ».
- Pour un développeur : filtre `haptic_newsletter_optin_patterns` (motifs de reconnaissance).
- Un formulaire envoyé sans AJAX (page rechargée) compte toujours comme formulaire envoyé, mais sa case n'est pas lue : la page qui affiche la confirmation ne la connaît plus.
- Rien ne change pour les formulaires MailPoet, Brevo et Mailchimp for WordPress, déjà suivis.

## [7.34.1] - 2026-12-01

### Corrigé
- **Le logo d'Optimizr manquait à côté d'une mise à jour proposée** (Tableau de bord › Mises à jour, version distribuée hors WordPress.org ; `functions/github-updates.php`, `haptic_github_icons()`). Pour une extension de WordPress.org, ce logo est fourni par WordPress.org. Pour Optimizr, dont les mises à jour viennent de GitHub, c'est le plugin qui décrit la mise à jour à WordPress, et il n'y indiquait aucun logo : WordPress affichait une case vide. Il indique maintenant le logo livré avec le plugin (`images/optimizr-icon.svg`), servi par le site lui-même, sans requête vers un autre serveur.

### À savoir
- Le logo apparaît une fois cette version installée : c'est la version en place sur le site qui décrit la mise à jour suivante. La mise à jour vers la 7.34.1 s'affiche donc encore sans logo ; les suivantes l'auront.
- Rien ne change pour la version installée depuis WordPress.org, qui ne contient pas ce code.
- `tests/github-updates.php` passe à 60 vérifications. Vérifié sur un site de test, sur l'écran des mises à jour.

## [7.34.0] - 2026-12-01

Point F7 de l'audit du 1er décembre : trois détails du module SEO.

### Modifié
- **Un contenu masqué de Google reçoit `noindex, follow` au lieu de `noindex, nofollow`** (`functions/seo/seo-output.php`, `haptic_seo_noindex_robots()`). L'interrupteur « Visible dans Google » sert à sortir une page des résultats de recherche (mentions légales, page de remerciement). Jusqu'ici, Optimizr demandait en plus aux moteurs de ne suivre aucun lien de cette page : les pages qu'elle citait perdaient ces liens sans raison. La page reste masquée, ses liens sont de nouveau suivis. C'est ce que fait WordPress lui-même pour ses pages de recherche. Pour revenir à l'ancien comportement, sur tous les contenus masqués ou sur certains : filtre `haptic_seo_noindex_nofollow`.
- **La variable « Date de publication » suit le format de date du site** (Réglages › Général) au lieu du format `jj/mm/aaaa` imposé. Sur un site en français, « 01/12/2026 » devient par exemple « 1 décembre 2026 » ; sur un site en anglais, « December 1, 2026 ».

### Ajouté
- **Les variables des motifs s'écrivent aussi en anglais** : `{page_title}`, `{site_name}`, `{tagline}`, `{category}`, `{excerpt}`, `{author}`, `{content_type}`, `{publication_date}`. Les codes d'origine sont en français (`{titre_page}`, `{nom_site}`…), ce qui ne dit rien à qui écrit un motif à la main dans une autre langue. Les deux écritures donnent le même résultat et peuvent se mélanger. L'éditeur de motifs, où les variables sont des étiquettes traduites, continue d'enregistrer les codes d'origine : rien ne change pour les motifs existants.
- Test automatique `tests/seo-variables.php` (23 vérifications).

### À savoir
- Le changement de balise vaut dès la mise à jour pour tous les contenus déjà masqués. Le cache de pages est vidé à la mise à jour, comme à chaque mise à jour.
- Si un motif utilise la date de publication, les titres ou descriptions concernés changent de forme (pas de contenu) : Google les relira à son prochain passage.
- Vérifié sur un site de test : `<meta name='robots' content='noindex, follow' />` sur un contenu masqué, et les deux écritures des variables donnent le même texte.

## [7.33.0] - 2026-12-01

Point F12 de l'audit du 1er décembre : les clés d'API étaient enregistrées en clair dans la base de données.

### Ajouté
- **Les clés d'API sont chiffrées dans la base de données** (`functions/secrets.php`, nouveau). Une clé d'API est un réglage comme un autre, rangé dans la table des options de WordPress. En clair, elle se lit dans une sauvegarde de la base, dans un export SQL, ou par une faille d'un autre plugin. Elle est maintenant chiffrée avant d'être enregistrée (AES-256-GCM), avec une clé tirée des clés de sécurité de `wp-config.php`, qui ne sont pas dans la base : celui qui n'a que la base ne peut plus lire les clés d'API.
- Dans Optimizr, cela concerne la **clé Google de l'onglet Audit** (PageSpeed Insights). Optimizr Pro 1.34.4 y ajoute les siennes : fournisseurs d'IA, avis Google (Places) et jeton Cloudflare.
- Filtre `haptic_secret_options` : une extension y déclare ses propres réglages à chiffrer.
- Test automatique `tests/secrets.php` (39 vérifications), qui reproduit le parcours d'enregistrement de WordPress.

### Comment ça marche
- Rien ne change dans le reste du code ni dans l'interface : `get_option()` rend la clé en clair, `update_option()` la chiffre. Le chiffrement est branché sur deux filtres de WordPress (`option_…` à la lecture, `sanitize_option_…` à l'écriture, après la fonction de nettoyage du réglage).
- Les clés déjà enregistrées sont chiffrées toutes seules, à la première page d'administration affichée après la mise à jour.
- Une clé laissée telle quelle dans le formulaire ne provoque aucune écriture en base.

### À savoir
- **Si les clés de sécurité de `wp-config.php` changent** (régénération des clés, site recopié avec un autre `wp-config.php`), les clés d'API ne sont plus lisibles : les fonctions concernées se comportent comme si aucune clé n'était saisie, et il faut les ressaisir. C'est déjà le cas de la clé du compte de service Google Search Console d'Optimizr Pro.
- **Retour à une version précédente d'Optimizr** : elle ne sait pas lire une clé chiffrée, il faut aussi ressaisir les clés.
- L'export des réglages contient toujours la clé en clair quand on le demande (case à cocher), pour pouvoir l'importer sur un autre site ; à l'import, elle est chiffrée avec les clés du nouveau site.
- Sans OpenSSL sur le serveur (rare), les clés restent en clair, comme avant.
- Ce chiffrement protège contre la lecture de la base seule. Il ne protège pas contre quelqu'un qui a accès aux fichiers du site, puisque la clé de chiffrement s'y trouve.
- Vérifié sur un site de test : clés en clair chiffrées à la première page d'administration, champ laissé vide (clé gardée, base inchangée), nouvelle clé, suppression, export avec et sans clés, import, lecture par les modules.

## [7.32.4] - 2026-12-01

Trois points « faibles » de l'audit du 1er décembre (F5, F6 et F16).

### Ajouté
- **F5, bilan de l'onglet Sécurité : « Proxy détecté mais non déclaré »** (`functions/security-admin.php`, `haptic_sec_undeclared_proxy()`). Derrière Cloudflare, un CDN ou un répartiteur de charge qui n'est pas déclaré dans « Proxys de confiance », tous les visiteurs ont la même adresse pour Optimizr : celle du proxy. Si les tentatives de connexion sont limitées, quelques mots de passe faux suffisent alors à bloquer tout le monde. L'avertissement existait déjà sous le réglage, mais il fallait aller le lire. Il apparaît maintenant aussi en tête du bilan, seulement quand les deux conditions sont réunies (proxy détecté, tentatives limitées).

### Corrigé
- **F6, import des réglages : nettoyage général des réglages qui n'ont pas encore le leur** (`functions/tools.php`, `haptic_import_neutralize()`). Chaque réglage a sa fonction de nettoyage, fournie par son module. Quand le module est désactivé au moment de l'import, cette fonction n'est pas chargée, et le réglage était enregistré tel quel en attendant l'activation du module. Il passe maintenant par un nettoyage général : caractères nuls et texte mal encodé retirés, et, pour un compte qui n'a pas le droit d'écrire du HTML libre (administrateur d'un site d'un réseau multisite), balises limitées à celles d'un article. Un fichier d'import préparé ne permet donc plus à ce compte de placer un script dans un réglage. Rien ne change pour l'administrateur d'un site simple, qui a déjà ce droit dans WordPress, ni pour le nettoyage propre au réglage, toujours appliqué à l'activation du module.
- **F16, version distribuée hors WordPress.org : 5 secondes d'attente au pire quand GitHub ne répond pas** (`functions/github-updates.php`). Les écrans Extensions et Mises à jour interrogent GitHub pour connaître la dernière version. Si GitHub ne répondait pas, le plugin essayait ensuite sa solution de secours, soit deux autres requêtes : jusqu'à 15 secondes d'attente avant l'affichage. Quand la première requête n'aboutit pas (délai dépassé, pas de réseau), le secours n'est plus essayé sur un écran ; la tâche planifiée, que personne n'attend, l'essaie toujours. Le secours reste utilisé quand GitHub répond mais refuse (limite de 60 requêtes par heure), car il répond alors vite.

### À savoir
- `tests/github-updates.php` passe à 58 vérifications avec ces deux cas.
- F5 et F6 vérifiés sur un site de test : l'avertissement du bilan apparaît avec un en-tête `X-Forwarded-For` et disparaît une fois le proxy déclaré ; un réglage importé contenant `<script>` est nettoyé pour un compte sans droit au HTML libre et gardé tel quel pour un administrateur.
- F16 ne concerne pas la version installée depuis WordPress.org, qui ne contient pas ce code.

## [7.32.3] - 2026-12-01

Quatre points « faibles » de l'audit du 1er décembre (F1 à F4) : des détails de vie privée et de cache, sans gravité, mais simples à corriger.

### Corrigé
- **F1, boutiques WooCommerce : l'adresse e-mail de l'acheteur n'est plus écrite dans la page de confirmation de commande sans raison** (`functions/conversions.php`, `haptic_conversions_email_wanted()`). Cette adresse sert aux « conversions améliorées » d'Optimizr Pro (Google Ads). Jusqu'ici elle était écrite dans le code de la page pour toutes les commandes, même sans Optimizr Pro, même si le visiteur avait refusé les cookies : tous les scripts présents sur la page pouvaient la lire. Elle n'y figure plus que si les conversions améliorées sont activées dans Optimizr Pro et que le visiteur a accepté les données publicitaires dans le bandeau. Une extension peut la demander par le nouveau filtre `haptic_conversions_purchase_email` ; l'accord du visiteur reste exigé.
- **F4, adresse de connexion personnalisée : elle n'apparaît plus dans le formulaire des contenus protégés par mot de passe** (`functions/security.php`). Ce formulaire, affiché sur une page publique, envoyait le mot de passe à la nouvelle adresse de connexion : elle était donc lisible dans le code de la page par n'importe quel visiteur, alors que son intérêt est de rester discrète. Le formulaire envoie de nouveau vers `wp-login.php?action=postpass`, et `wp-login.php` répond à cette seule action (elle note le mot de passe dans un cookie et renvoie au contenu, sans jamais afficher le formulaire de connexion). Pour tout le reste, `wp-login.php` affiche toujours la page 404.
- **F2, cache des pages : l'en-tête `X-Forwarded-Proto` n'est plus cru sur un site en http** (`functions/cache-serve.php`, `functions/cache-files.php`). Cet en-tête est ajouté par un proxy qui gère le HTTPS à la place du serveur ; sans proxy, c'est le visiteur qui l'envoie, et il peut y mettre ce qu'il veut. Un visiteur pouvait ainsi faire enregistrer une variante « https » des pages d'un site en http. L'en-tête n'est maintenant pris en compte que si l'adresse du site est en https.

### Modifié
- **F3, cache des pages : avertissement au-delà de 12 heures de durée de vie** (`functions/cache.php`). WordPress place dans les formulaires un jeton de sécurité valable 12 à 24 heures : sur une page gardée en cache plus longtemps, le formulaire (contact, commentaire) peut être refusé. La description du réglage le dit, et un avertissement s'affiche sous le champ quand la durée dépasse 12 heures. Le réglage lui-même ne change pas : la valeur par défaut reste 10 heures et le maximum 720 heures, pour ne pas modifier un site qui a choisi une durée longue en connaissance de cause.

### Ajouté
- Test automatique `tests/conversions-email.php` (15 vérifications) : l'adresse de l'acheteur n'est écrite qu'avec les conversions améliorées et l'accord du visiteur. `tests/cache-paths.php` passe à 91 vérifications avec les cas de l'en-tête `X-Forwarded-Proto`.

### À savoir
- F1 : si le visiteur n'accepte le bandeau qu'une fois arrivé sur la page de confirmation, la conversion est envoyée sans adresse (elle est comptée normalement, seule l'amélioration manque pour cette commande).
- F2 : les réglages du cache sont réécrits à la première visite de l'administration après la mise à jour. D'ici là, l'ancien comportement est gardé, pour ne rien casser sur un site derrière un proxy.
- F4 vérifié sur un site de test : le contenu protégé s'ouvre avec son mot de passe, la nouvelle adresse n'est plus dans la page, et `wp-login.php` répond 404 pour toute autre demande (affichage, mot de passe perdu, lien de réinitialisation).

## [7.32.2] - 2026-12-01

Défaut trouvé pendant les corrections de l'audit, hors de sa liste. Il ne concerne que les sites qui ont Optimizr Pro et un identifiant Microsoft Clarity saisi dans l'onglet Cookies.

### Corrigé
- **Microsoft Clarity était chargé sans l'accord du visiteur** (`functions/cookies.php`). Clarity enregistre le parcours du visiteur sur la page (clics, défilement, mouvements de souris) : c'est un service qui demande un accord. Or il se chargeait dès l'arrivée sur le site, avant toute réponse au bandeau, et encore après un clic sur « Tout refuser ». Dans les deux cas, le site annonçait en plus à Clarity que le visiteur avait donné son accord (`clarity("consent")`), ce qui l'autorise à déposer ses cookies.
- La cause : Optimizr activait le « Bing Consent Mode » de Tarteaucitron (`bingConsentMode`). Dans Tarteaucitron 1.21.0, ce mode fait charger Clarity à chaque visite, quel que soit le choix du visiteur. Ce réglage est maintenant coupé. Clarity est chargé une fois que le visiteur l'a accepté, et seulement là, comme l'annonçait déjà la documentation d'Optimizr Pro.

### À savoir
- La correction est dans Optimizr : elle vaut pour toutes les versions d'Optimizr Pro, sans le mettre à jour.
- Le nombre de sessions enregistrées dans Clarity va baisser : seules les visites acceptées sont comptées. C'est le comportement attendu.
- Le cache de pages est vidé à la mise à jour du plugin, comme à chaque mise à jour : les pages déjà en cache ne gardent pas l'ancien réglage.
- Google Analytics 4 n'est pas concerné : il garde le Google Consent Mode v2, où la balise Google est chargée avant l'accord avec tous les consentements refusés, sans cookie.
- Vérifié sur un site de test, dans un navigateur, avec un identifiant Clarity : aucune requête vers `clarity.ms` avant la réponse ni après un refus, une requête après l'accord. Avant la correction : une requête dans les trois cas.

## [7.32.1] - 2026-12-01

Point M7 de l'audit du 1er décembre, côté gratuit : deux parties sensibles du code n'avaient aucun test automatique. Rien ne change sur les sites, le code du plugin est identique à celui de la 7.32.0. Ce qui change : ces deux parties sont maintenant vérifiées à chaque modification, de PHP 7.4 à PHP 8.4.

### Ajouté
- **Test de la double authentification** (`tests/security-2fa.php`, 68 vérifications). Les codes de l'application sont comparés aux valeurs de référence de la norme (RFC 6238). Un code n'est accepté que pendant son intervalle de 30 secondes, le précédent et le suivant, et jamais deux fois. Un code de secours ne sert qu'une fois, et seule son empreinte est enregistrée. Un code reçu par email est lié au compte. Les limites sont vérifiées : 5 codes faux en 15 minutes, 10 emails par heure.
- **Test des fichiers du cache de pages** (`tests/cache-paths.php`, 86 vérifications). Avant le chargement de WordPress, le cache choisit un fichier d'après ce que le visiteur envoie : adresse, nom de domaine, cookies. Le test vérifie qu'aucune adresse ne fait sortir ce fichier du dossier du cache (`..`, `//`, caractères inattendus), qu'un nom de domaine qui n'est pas celui du site ne lit ni n'écrit rien, qu'un visiteur connecté ou une adresse avec des paramètres ne reçoit jamais une page du cache, que http et https, ordinateur et mobile, `/page` et `/page/` ont chacun leur fichier, et que les adresses exclues dans les réglages le sont bien.
- Ce code refuse de répondre en ligne de commande, où une commande n'est pas une visite. Le test démarre donc le petit serveur web fourni avec PHP et lui envoie chaque cas : c'est la vraie fonction qui répond, sans modification.

### À savoir
- Le plugin compte maintenant cinq tests automatiques, 258 vérifications (`bin/run-tests.sh`). Le dossier `tests/` n'est ni dans l'archive des releases ni dans la version WordPress.org.
- Ces tests n'ont révélé aucun défaut dans le code vérifié. Pour s'assurer qu'ils servent, une protection a été retirée à la main trois fois (remontée de dossiers, nom de domaine, code déjà utilisé) : le test concerné a échoué à chaque fois.

## [7.32.0] - 2026-12-01

Point M2 de l'audit du 1er décembre : la mise à jour de la version GitHub pouvait, en théorie, être détournée. Cette version reprend aussi les améliorations de la pull request 64, restée en attente. Rien ne change pour la version WordPress.org.

### Sécurité
- **Optimizr ne se met plus à jour que depuis GitHub** (`optimizr.php`, `functions/github-updates.php`). À chaque vérification, WordPress demande à WordPress.org s'il existe une mise à jour pour chaque extension installée, en se fiant au nom de son dossier. Optimizr n'y est pas encore publié : si quelqu'un y publiait une autre extension sous le nom `optimizr`, WordPress aurait proposé, puis installé, cette extension à la place d'Optimizr. L'ancien code laissait même la main à WordPress.org dès qu'il répondait.
- Le fichier principal porte maintenant l'en-tête `Update URI: https://github.com/Corteo/Optimizr`. C'est le mécanisme prévu par WordPress (depuis la 5.8) pour ce cas : WordPress.org ne répond plus pour cette extension, et WordPress demande la mise à jour au filtre `update_plugins_github.com`, que ce fichier déclare et qui ne répond que pour Optimizr.
- Deuxième protection, dans le code : une réponse de WordPress.org pour le dossier `optimizr` est retirée des mises à jour, que GitHub réponde ou non (`haptic_github_apply_release()`, `haptic_github_is_wporg_item()`).
- `bin/build-wporg.sh` retire l'en-tête de la version WordPress.org et échoue s'il en reste un : le répertoire interdit les mises à jour venant d'ailleurs.

### Ajouté
- **Secours quand l'API GitHub refuse de répondre** (`haptic_github_latest_release_fallback()`). L'API limite les requêtes anonymes à 60 par heure et par adresse : sur un hébergement mutualisé, où des centaines de sites sortent par la même adresse, la limite est souvent déjà atteinte et la mise à jour n'apparaissait jamais. Le numéro de la dernière release est alors lu sur la page publique `github.com/Corteo/Optimizr/releases/latest`, puis la présence de l'archive `optimizr-X.Y.Z.zip` est vérifiée. Les notes de version ne sont pas disponibles par ce chemin : « Voir les détails » renvoie vers la page de la release.
- **Troisième test automatique** (`tests/github-updates.php`, 55 vérifications) : release ignorée si l'archive manque ou n'est pas hébergée sur `github.com`, réponse de WordPress.org retirée, filtre qui ne répond que pour Optimizr, secours, durées de cache, notes de release sans HTML.

### Modifié
- **Une nouvelle release apparaît sans attendre.** L'écran Mises à jour relit GitHub si la dernière lecture a plus de 5 minutes, et toujours après un clic sur « Vérifier à nouveau » ; l'écran Extensions, si elle a plus d'une heure. Avant, il fallait attendre jusqu'à 12 heures. La release connue est aussi inscrite à chaque lecture des mises à jour, pas seulement quand WordPress refait sa propre vérification.
- **GitHub a 5 secondes pour répondre** sur un écran de l'administration (10 dans une tâche planifiée, où personne n'attend), au lieu de 10 : un GitHub lent ne bloque plus l'écran Extensions.
- Après une mise à jour d'Optimizr, la release en cache est oubliée avant la vérification que WordPress relance lui-même : la version installée n'est plus proposée une seconde fois.

### À savoir
- Les sites déjà installés reçoivent cette version par l'ancien mécanisme, puis sont protégés. Rien à faire.
- La pull request 64 est remplacée par celle-ci et peut être fermée.
- Le jour où Optimizr est publié sur WordPress.org, les sites installés depuis GitHub y passeront par une dernière release GitHub faite de la version WordPress.org (sans l'en-tête ni `functions/github-updates.php`).
- Vérifié sur un site de test (WordPress 7.1) : release proposée avec l'archive de GitHub, y compris quand WordPress.org répond pour le dossier `optimizr` ; rien de proposé depuis WordPress.org quand GitHub est injoignable ; secours quand l'API est limitée.

## [7.31.1] - 2026-12-01

Point M6 de l'audit du 1er décembre. Rien ne change sur les sites : les fichiers livrés sont identiques, à l'octet près, à ceux de la 7.31.0. Ce qui change, c'est la façon de les produire.

### Modifié
- **Les retouches d'Optimizr dans Tarteaucitron sont appliquées par le script** (`bin/tarteaucitron-services.js`). Optimizr modifie quatre passages de la librairie : le refus du Consent Mode envoyé seulement après un vrai refus du visiteur (six services `gcm*`), la version ajoutée à l'adresse du fichier des services, le cas particulier de `cdn.jsdelivr.net` retiré, et l'envoi de statistiques à tarteaucitron.io retiré. Jusqu'ici, chaque mise à jour de Tarteaucitron obligeait à les refaire à la main, deux fois : dans le fichier lisible et dans le fichier compact (`.min.js`). Un oubli aurait par exemple rétabli l'appel à tarteaucitron.io sans que rien ne le signale.
- Le script part maintenant de la version d'origine de Tarteaucitron et produit les quatre fichiers livrés : `tarteaucitron.js`, `tarteaucitron.min.js`, `tarteaucitron.services.js` et `tarteaucitron.services.min.js`. Une retouche déjà en place est laissée telle quelle, donc le script peut être relancé sans risque. Si Tarteaucitron a changé un passage retouché, le script s'arrête et dit lequel, au lieu de livrer un fichier sans la retouche.
- Mise à jour de Tarteaucitron, désormais : copier la nouvelle version par-dessus `assets/tarteaucitron` (en gardant `imgs/facebook_btns`), puis lancer `node bin/tarteaucitron-services.js`.

### Ajouté
- **Contrôle dans l'intégration continue** (`node bin/tarteaucitron-services.js --check`, tâche « Tarteaucitron » de `ci.yml`). À chaque changement, il vérifie que les quatre fichiers livrés sont exactement ceux que le script produit : les 14 services attendus, les quatre retouches en place, rien de modifié à la main.

### À savoir
- Vérifié en repartant du paquet d'origine `tarteaucitronjs` 1.21.0 : le script reproduit à l'identique les quatre fichiers livrés, ainsi que le fichier des services d'Optimizr Pro.

## [7.31.0] - 2026-12-01

Moitié « gratuit » du point M3 de l'audit du 1er décembre : les en-têtes de sécurité manquaient sur les pages servies par le cache. Optimizr Pro 1.32.0 apporte l'autre moitié.

### Ajouté
- **Une extension peut faire renvoyer des en-têtes HTTP avec les pages en cache** (`functions/cache-files.php`, `functions/cache-serve.php`). Une page en cache est renvoyée avant le chargement de WordPress : c'est ce qui la rend rapide, mais le code PHP des extensions ne s'exécute plus, et les en-têtes qu'il ajoutait disparaissent. Les en-têtes de sécurité d'Optimizr Pro (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, HSTS) étaient ainsi absents de la plupart des visites dès que le cache était actif, alors que l'onglet Sécurité les affichait actifs. Deux nouveaux filtres :
  - `haptic_cache_headers` : en-têtes (`nom => valeur`) renvoyés avec toute page en cache ;
  - `haptic_cache_https_headers` : en-têtes renvoyés seulement en HTTPS.
- Ces en-têtes sont écrits dans les réglages du cache (`wp-content/cache/optimizr/config.php`) et renvoyés tels quels, y compris avec une réponse « 304, page inchangée ». Les réglages sont réécrits tout seuls quand la liste change : option cochée ou décochée, extension désactivée (`haptic_cache_headers_hash()`, gardée dans `haptic_cache_state`).
- Seuls des en-têtes bien formés sont gardés (`haptic_cache_clean_headers()`) : nom fait de lettres, chiffres et tirets, valeur d'une seule ligne. Les en-têtes que le cache règle lui-même (`Content-Type`, `Vary`, `Last-Modified`…) et ceux qui n'ont pas leur place dans une page en cache (`Set-Cookie`, `Location`) sont écartés.
- **Deuxième test automatique** (`tests/cache-headers.php`, 19 vérifications) : valeur avec retour à la ligne, nom mal formé ou en-tête réservé ne passent pas.

### À savoir
- Sans extension qui déclare des en-têtes, rien ne change : les pages en cache sont servies comme avant.
- Vérifié sur un site de test avec Optimizr Pro : une page servie par le cache porte les quatre en-têtes, HSTS seulement en HTTPS, et plus aucun une fois l'option décochée.

## [7.30.1] - 2026-12-01

Durcissement du compteur de conversions de l'onglet Suivi (point M1 de l'audit du 1er décembre).

### Sécurité
- **Le compteur public des conversions n'accepte plus n'importe quel signal** (`functions/conversions.php`, `functions/tracking.php`). À chaque conversion, le navigateur du visiteur prévient le site par un appel ouvert à tous : la page peut venir du cache, il ne peut donc y avoir ni connexion ni jeton à durée limitée. Jusqu'ici, un robot pouvait envoyer n'importe quelle action connue, même non suivie sur le site, avec une adresse de page et un élément inventés. Chaque combinaison créait une ligne gardée 400 jours : de quoi fausser l'onglet Suivi et faire grossir la table. Quatre garde-fous le bornent maintenant :
  - **actions suivies seulement** : une action qui n'est pas cochée dans l'assistant campagnes est refusée (`haptic_conversions_enabled_actions()`), de même que tout signal quand le bandeau de cookies est désactivé ;
  - **pages du site seulement** : le site écrit dans chaque page son chemin et une signature de ce chemin (`haptic_tracking_page_signature()`, calculée avec un secret propre au site). Le compteur ne garde le chemin que si la signature est bonne. Elle ne dépend ni du jour ni du visiteur : elle reste valable dans une page en cache et ne dit rien de celui qui la lit. Sans signature (page gardée par un cache externe depuis une version antérieure), seuls l'accueil et les contenus publiés sont acceptés. Une adresse inventée est refusée ;
  - **limite par visiteur et non par proxy** : les 30 signaux par minute sont comptés pour l'adresse du visiteur, lue comme le fait le module Sécurité derrière Cloudflare ou un proxy déclaré dans son onglet (`haptic_sec_client_ip()`). Avant, tous les visiteurs d'un site derrière Cloudflare partageaient la même limite, et de vraies conversions pouvaient être perdues ;
  - **plafond de lignes par jour** : 2 000 lignes créées par jour au plus (filtre `haptic_tracking_daily_rows`). Au-delà, les conversions restent comptées, sans appareil, heure ni élément. Au double, seules les lignes déjà créées ce jour-là sont incrémentées.
- Un robot qui recopie la signature d'une vraie page peut encore gonfler le compte de cette page, dans la limite de 30 signaux par minute et par adresse : c'est le prix d'un compteur sans cookie ni identifiant. Il ne peut plus créer de lignes à volonté.

### Ajouté
- **Point à vérifier « Signaux de conversion inhabituellement nombreux »** dans l'onglet Suivi, pendant sept jours après un jour où le plafond a été atteint.
- **Premier test automatique** (`tests/tracking-signal.php`, lancé par `bin/run-tests.sh` et par l'intégration continue de PHP 7.4 à PHP 8.4) : 30 vérifications sur les actions acceptées, la signature des pages, les adresses refusées et la limite par adresse. Le dossier `tests/` n'est ni dans l'archive des releases ni dans la version WordPress.org.

### Modifié
- `js/optimizr-conversions.js` envoie le chemin et la signature écrits par le site au lieu de l'adresse lue dans le navigateur.
- Vérifié sur un site de test : signal normal compté, action non suivie, adresse inventée et fausse signature refusées, 31e signal de la minute refusé, plafond de lignes respecté.

## [7.30.0] - 2026-12-01

Corrections demandées par la revue de WordPress.org. Elles avaient été préparées pour la 7.9.0 (PR 37) et n'étaient jamais arrivées dans le code publié : l'audit du 1er décembre l'a relevé. Elles sont reprises ici sur la version actuelle.

**Avec Optimizr Pro : mettez d'abord Optimizr Pro à jour.** Optimizr ne fournit plus que les services du bandeau de son module Cookies. Ceux d'Optimizr Pro (Clarity, Matomo, Hotjar, Google Ads, Pixel Meta, Google Fonts, Google Maps avec clé, reCAPTCHA, hCaptcha) doivent venir d'une version d'Optimizr Pro qui les apporte elle-même. Avec une version antérieure, ils ne se chargent plus et un avertissement le rappelle sur la page d'Optimizr et dans la liste des extensions.

### Ajouté
- **Couleurs du bandeau de cookies réglables dans Optimizr** (onglet Cookies, champ « Couleurs ») : fond du bandeau, fond du panneau, boutons Accepter, Refuser et Personnaliser, avec le rapport de lisibilité de chaque bouton. L'apparence « Couleurs du bandeau » était déjà proposée, mais ses couleurs ne se changeaient qu'avec Optimizr Pro : WordPress.org interdit de proposer dans une extension gratuite une fonction qui ne marche qu'en payant (règle 5). Les options sont les mêmes qu'avant : les couleurs déjà enregistrées avec Optimizr Pro sont conservées.
- `bin/tarteaucitron-services.js` : extrait de Tarteaucitron les seuls services utiles, et liste en tête les lignes de la librairie modifiées par Optimizr, à reporter à chaque mise à jour.
- Filtres `haptic_onboarding_textarea_fields` (champs de l'assistant sur plusieurs lignes) et `haptic_dashboard_versions_title` (titre de la carte « Versions »).

### Modifié
- **Tarteaucitron allégé** : `tarteaucitron.services.js` passe de 238 services à 14, ceux que le module Cookies peut activer (Google Analytics 4, Google Tag Manager, YouTube, Dailymotion, X, Facebook, Google Maps sans clé, Google Consent Mode v2). Le fichier chargé chez le visiteur passe de 191 Ko à 12 Ko. Les 224 autres services, que rien ne pouvait activer, chargeaient chacun le script d'un tiers non documenté.
- **Plus aucun appel au site de Tarteaucitron** : dans `tarteaucitron.js`, l'envoi de statistiques à `tarteaucitron.io` (`proPing`) et le cas particulier de `cdn.jsdelivr.net` sont retirés. Les deux n'étaient pas utilisés, mais leur code était présent.
- **readme.txt, section « External services »** : chaque service est décrit (ce qui est chargé, quand, liens vers ses conditions et sa politique de confidentialité). Google Analytics 4 y est décrit tel qu'il fonctionne avec Google Consent Mode v2 : la balise est chargée avant l'accord du visiteur, avec tous les consentements refusés et sans cookie. Le readme disait « chargé uniquement après accord », ce qui était inexact.
- **Données nettoyées dès leur réception** :
  - l'assistant de configuration nettoie tous les champs reçus (`sanitize_text_field()`, ou `sanitize_textarea_field()` pour les champs sur plusieurs lignes) avant de les valider et de les passer au filtre `haptic_onboarding_save` ;
  - le cache de pages nettoie chaque valeur de `$_SERVER` selon son type (`haptic_cache_server_var($key, $type)`), en PHP natif puisqu'il tourne avant WordPress. Une valeur que le nettoyage modifierait est écartée, comme avant : deux adresses différentes ne partagent jamais un fichier de cache ;
  - `wp_unslash()` ajouté sur deux paramètres de la double authentification.
- **Traductions** : la version WordPress.org ne contient plus que le modèle `optimizr.pot` et n'appelle plus `load_plugin_textdomain()` (lignes `build:github-only`, retirées par `bin/build-wporg.sh`). WordPress.org fournit les traductions par translate.wordpress.org. La version GitHub garde la traduction française.
- La carte « Versions et licence » du tableau de bord s'appelle « Versions » : sans Optimizr Pro, il n'y a pas de licence. Optimizr Pro rétablit son titre par le filtre.
- En-tête `Plugin URI` : `https://optimizr.fr/`, le domaine du plugin (il mène au site actuel).

### Corrigé
- **Avertissements PHP au premier chargement d'une nouvelle installation** : les migrations des anciennes versions vérifient que `sitemap.log` et le dossier `logs/` existent avant de les supprimer.
- **Rapport de lisibilité des couleurs du bandeau** : la pastille « AA 4,5:1 » à côté de chaque bouton restait vide et le script de la page s'arrêtait sur une erreur (« contrast is not a function », une variable portait le nom de la fonction de calcul dans `js/optimizr-admin.js`). L'aperçu du bandeau ne suivait donc plus les couleurs choisies. Le défaut existait déjà quand le champ venait d'Optimizr Pro.

## [7.29.0] - 2026-11-30

Le graphique de l'onglet Suivi devient le point d'entrée du détail, et de nouveaux croisements répondent à « quel jour, à quelle heure, sur quel appareil, avec quoi ? ».

Les premiers croisements viennent des comptes déjà enregistrés (jour, action, page, accord du visiteur). Trois informations s'y ajoutent à partir de cette version : le type d'appareil, l'heure et l'élément du site qui a servi. Elles décrivent le site et le moment, pas le visiteur : toujours ni cookie, ni adresse IP, ni rien d'écrit dans le navigateur.

### Ajouté
- **Infobulle au survol d'une barre** (ou au clavier : Tab amène au graphique, les flèches gauche et droite passent d'une barre à l'autre, Entrée ouvre le détail) : la date en toutes lettres, le nombre de conversions, l'écart avec la moyenne de la période (« +40 % par rapport à la moyenne »), les cinq premières actions du jour avec la couleur de leur famille, les ventes et les conversions que Google ne voit pas. Elle se place à côté de la barre, sans la cacher ni sortir de l'écran.
- **Clic sur une barre : le détail du jour**, sous le graphique. Sur 90 jours, une barre vaut une semaine et le détail est celui de la semaine, avec le compte de chacun de ses jours.
  - « Par action » : chaque action vue ce jour-là et son nombre.
  - « Par page » : les huit premières pages où ces actions ont eu lieu.
  - « Repères » : la moyenne de la période, le même jour de la semaine précédente, les conversions vues et non vues par Google, les ventes.
  - Deux flèches passent au jour précédent et au jour suivant ; la croix, ou un second clic sur la barre, referme le détail. La barre ouverte reste en couleur, les autres s'effacent.
- **Clic sur une valeur : un filtre.** Une famille (légende du graphique, tuiles de la synthèse, titres du tableau), une action (tableau, détail du jour) ou une page (« Pages qui convertissent », détail du jour) filtre l'onglet : le total, son évolution, le graphique, la part sans consentement et le détail du jour ne comptent plus que cette valeur.
  - Les filtres se cumulent : une famille ou une action, plus une page (par exemple « Contacts » sur `/contact/`). Ils apparaissent en étiquettes au-dessus de la synthèse ; un clic sur une étiquette, ou un second clic sur la valeur, retire le filtre, et « Tout afficher » les retire tous.
  - Le tableau des actions et la liste des pages restent complets pour pouvoir changer de filtre : la ligne choisie est mise en avant. Avec un filtre de page, le tableau donne les chiffres de cette page ; avec un filtre d'action, la liste donne les pages de cette action.
  - Filtrer sur « Ajout au panier » ou « Commande commencée » affiche ces étapes, qui restent hors du total sans filtre.
  - Les points à vérifier, la carte Boutique et les cartes d'Optimizr Pro restent calculés sur tout le site.
- **Carte « Jours de la semaine »** : la moyenne des conversions pour chaque jour de la semaine sur la période, en barres aux couleurs des familles, dans l'ordre de la semaine du site. Une phrase nomme le meilleur jour et le plus calme. Affichée sur 30 et 90 jours, dès que le comptage couvre deux semaines : les jours d'avant l'installation ne comptent pas comme des jours à zéro. La carte suit les filtres : filtrée sur « Clic sur un numéro de téléphone », elle dit quel jour on appelle le plus.
- **Carte « Ce que Google ne voit pas »** (quand Google Analytics ou Tag Manager est réglé) : les quatre actions et les quatre pages où la part de conversions de visiteurs qui ont refusé les cookies est la plus forte, à côté de la moyenne du site. C'est là que Google Analytics et Google Ads sous-estiment le plus les résultats. Une ligne n'apparaît qu'à partir de 5 conversions dont l'accord est connu ; chaque action et chaque page y est un filtre.
- **Évolution de chaque page** dans « Pages qui convertissent » : à côté du nombre, l'écart avec la période précédente (« +27 % », « nouveau » pour une page qui ne convertissait pas), avec le nombre d'avant au survol. Affichée quand Optimizr comptait déjà sur la période précédente.
- **Étapes d'achat dans le détail du jour** (WooCommerce) : sous les repères, les ajouts au panier, les commandes commencées et les commandes passées ce jour-là, pour voir quel jour les paniers sont abandonnés.
- **Trois informations de plus à chaque conversion**, notées à partir de la mise à jour (pas d'historique pour les conversions d'avant, qui restent comptées comme avant) :
  - le **type d'appareil** : mobile, tablette ou ordinateur. Le navigateur n'envoie que ce chiffre, pas son identité complète ;
  - l'**heure de la journée**, à l'heure du site ;
  - l'**élément du site qui a servi** : le numéro appelé, l'adresse email, le fichier téléchargé, le formulaire envoyé (son titre pour Contact Form 7 et WPForms), le texte du bouton marqué, le service de rendez-vous, d'itinéraire ou le réseau social, le produit ajouté au panier. Ce que le visiteur saisit n'est jamais relevé.
- **Carte « Appareils »** : les conversions par type d'appareil, aux couleurs des familles, avec leur part. Un clic sur un appareil filtre tout l'onglet (graphique, actions, pages, heures, éléments) : on voit par exemple que les appels viennent du mobile et les téléchargements de l'ordinateur.
- **Carte « Heures »** : les conversions par heure de la journée (24 barres), puis un tableau par jour de la semaine et créneau de trois heures, teinté selon le nombre, et le créneau le plus actif en toutes lettres. Utile pour savoir quand répondre au téléphone et quand diffuser des annonces.
- **Carte « Ce qui est utilisé »** : les éléments qui servent le plus, avec leur action. Filtrée sur « Téléchargement d'un fichier », elle donne le classement des fichiers ; sur « Clic sur un numéro de téléphone », celui des numéros.
- **Dans le détail du jour** : « Ce qui a servi » (les cinq premiers éléments) et « Par heure » (24 barres pour ce jour ou cette semaine).
- Ces cartes suivent les filtres. Quand la période commence avant la mise à jour, elles précisent depuis quel jour ces informations sont notées. Tant que rien n'a été noté, la carte « Appareils » annonce ce qui va l'être.
- **Visites à côté des conversions**, quand une extension les fournit (Optimizr Pro 1.30.0 les lit dans Google Analytics 4). Optimizr ne compte toujours pas les visites lui-même et ne dépose rien chez le visiteur.
  - **Courbe des visites sous le graphique**, sur les mêmes colonnes que les barres et avec sa propre échelle (conversions et visites ne se lisent pas sur le même axe). Au-dessus : le total des visites et le taux de conversion de la période. Survoler ou cliquer une colonne de la courbe agit comme sur sa barre.
  - **Taux de conversion** dans l'infobulle et dans les repères du détail du jour, avec le nombre de visites. L'outil de mesure ne voit que les visiteurs qui ont accepté les cookies : le taux rapporte à ses visites les conversions de ces mêmes visiteurs (celles sans consentement sont retirées), pas le total. Le jour en cours, dont les visites ne sont pas toutes comptées, est affiché « compte en cours » et laissé hors des taux, comme les jours d'avant le début du comptage.
  - **Colonnes « Visites » et « Taux »** dans « Pages qui convertissent » : on voit qu'une page peu visitée convertit bien, ou qu'une page très visitée convertit peu.
  - **« D'où venaient les visites »** dans le détail du jour : les six premières sources de ce jour (ou de cette semaine), puis le reste.
  - Les filtres s'appliquent : avec un filtre de page ou d'appareil, la courbe et les taux sont ceux de cette page ou de cet appareil ; avec un filtre de famille ou d'action, le taux est celui de cette famille ou de cette action.
  - **Recherches Google sous chaque page** de « Pages qui convertissent », quand une extension les fournit (Optimizr Pro : Search Console) : les trois recherches qui amènent le plus de clics sur la page pendant la période. Filtre `haptic_tracking_page_queries` : reçoit un tableau vide, les chemins des pages affichées et les données de l'onglet, renvoie `[chemin => [recherche => clics]]`.
  - Filtre `haptic_tracking_visits` : reçoit `null` et les données de l'onglet, renvoie `source` (nom de l'outil), `days` (`[jour => visites]`), `until` (dernier jour complet), `pages` (`[chemin => visites]`) et `sources` (`[jour => [source => visites]]`). Lecture par `haptic_tracking_visits()` ; taux par `haptic_tracking_rate()`.
- **La vue tient dans l'adresse** (`day`, `family`, `act`, `path`, `device`, en plus de `days`) : elle se garde en favori, se partage, et le bouton « Précédent » du navigateur revient à la vue d'avant. Les liens marchent sans JavaScript ; avec, `js/optimizr-tracking.js` ne remplace que le contenu de l'onglet, sans recharger la page ni perdre la position de défilement.
- Nouvelles fonctions (`functions/tracking.php`) : `haptic_tracking_current_view()`, `haptic_tracking_url()`, `haptic_tracking_toggle()`, `haptic_tracking_matches()`, `haptic_tracking_bars()`, `haptic_tracking_bar_detail()`, `haptic_tracking_bar_label()`, `haptic_tracking_bar_gap()`, `haptic_tracking_page_rows()`, `haptic_tracking_top_pages()`, `haptic_tracking_weekdays()`, `haptic_tracking_hidden_shares()`, `haptic_tracking_details()` (appareils, heures, éléments), `haptic_tracking_devices()`, `haptic_tracking_device_code()`, `haptic_tracking_element_label()`, `haptic_tracking_clean_element()`, `haptic_tracking_ready()`, `haptic_tracking_has_detail()`.

### Modifié
- **Table `{prefix}optimizr_conversions` en version 2** : colonnes `device` (0 inconnu, 1 mobile, 2 tablette, 3 ordinateur), `hour` (−1 inconnue), `element` et `element_key`, ajoutées à la clé primaire. La table est mise à jour toute seule, à la première page d'administration ou à la première conversion ; les comptes existants sont gardés tels quels. Si la mise à jour échoue (droits de la base), les conversions restent comptées sans ce détail, l'onglet le signale dans « À vérifier » et un nouvel essai a lieu chaque heure. Nouvelle option `haptic_tracking_detail_since` (jour de la mise à jour), effacée à la désinstallation.
- Le signal `haptic_conversion_seen` reçoit deux champs de plus, `device` et `element` ; `haptic_tracking_record()` les accepte en cinquième argument. `js/optimizr-conversions.js` les calcule sans rien lire ni écrire dans le navigateur.
- `haptic_tracking_report()` accepte une vue en deuxième argument (filtres), `haptic_tracking_daily()` un chemin de page et un appareil, et `haptic_tracking_pages()` une vue. Sans ces arguments, leur résultat est le même qu'avant. Le rapport gagne la clé `page_stats` : pour chaque page, son total, les conversions vues ou non par Google et le total de la période précédente, et la clé `since` (premier jour compté pour la vue).
- Dans « Pages qui convertissent », le chemin de la page filtre l'onglet ; la flèche à côté ouvre la page dans un nouvel onglet, comme le faisait le chemin.
- Les actions `haptic_tracking_main` et `haptic_tracking_aside` reçoivent toujours le rapport de tout le site, même quand l'onglet est filtré.

## [7.28.0] - 2026-11-30

### Ajouté
- **Indicateurs de suivi dans le widget du tableau de bord WordPress** (`functions/dashboard-widget.php`). Ils reprennent les chiffres de l'onglet Suivi sur les 30 derniers jours, avec l'évolution par rapport aux 30 jours précédents, et mènent à l'onglet Suivi. On les ajoute avec « Personnaliser », comme les autres indicateurs ; leur nom commence par « Suivi : » dans la liste.
  - **Conversions** (affiché d'office) : toutes les conversions, étapes d'achat exclues.
  - **Contacts**, **Rendez-vous et visites**, **Engagement** : conversions de chaque famille d'actions.
  - **Invisibles pour Google Analytics** : part des conversions de visiteurs qui ont refusé la mesure d'audience.
  - **Ventes** (WooCommerce, affiché d'office) : montant hors livraison et taxes, et nombre de commandes.
  - **Suivi : points à vérifier** : nombre de points de l'onglet Suivi (formulaire qui ne reçoit plus rien, action jamais vue…), avec le premier en détail.
  - Une seule lecture de la table des conversions par affichage du widget, quel que soit le nombre d'indicateurs de suivi choisis. Optimizr Pro 1.29.0 ajoute les visites et la première source de visites de Google Analytics.
- Les indicateurs « affichés d'office » ne s'ajoutent qu'aux comptes qui n'ont pas encore personnalisé leur widget : un choix déjà fait n'est pas modifié.

## [7.27.0] - 2026-11-30

### Ajouté
- **« Donner mon avis »** (`functions/feedback.php`) : un bouton de l'en-tête de la page d'options, sur tous les onglets, ouvre une fenêtre où l'administrateur écrit un retour à l'auteur d'Optimizr. Il choisit le sujet (quelque chose ne fonctionne pas, une idée, une question, autre chose), écrit son message et laisse, s'il veut une réponse, son adresse email (celle de son compte est proposée).
  - Les informations techniques sont jointes si la case reste cochée : adresse du site, versions d'Optimizr, d'Optimizr Pro, de WordPress et de PHP, thème, langue et modules actifs. La fenêtre les nomme avant l'envoi. Aucun mot de passe, réglage ni contenu du site n'est transmis.
  - Le retour part par email (`wp_mail()`, depuis le serveur du site) vers hello@hapticstudio.fr, aux couleurs d'Optimizr et toujours en français. « Répondre » dans la messagerie écrit directement à l'administrateur. Un message confirme l'envoi, ou dit que le site n'arrive pas à envoyer d'emails et donne l'adresse à laquelle écrire.
  - Limité à 5 envois par heure et par compte, 5 000 caractères par message. Réservé aux comptes qui peuvent régler Optimizr.
  - Destinataire modifiable par la constante `HAPTIC_OPTIMIZR_FEEDBACK_EMAIL` ou le filtre `haptic_feedback_recipient` (une adresse vide masque le bouton) ; informations jointes par le filtre `haptic_feedback_context`.
- `haptic_mail_send()` accepte des en-têtes supplémentaires (4e argument), par exemple `Reply-To`.

## [7.26.0] - 2026-11-29

### Ajouté
- **Widget « Optimizr » sur le tableau de bord de WordPress** (Tableau de bord › Accueil, `functions/dashboard-widget.php`, `css/optimizr-dashboard-widget.css`). Il résume l'état du site sans ouvrir Optimizr :
  - « Tout est en ordre » ou « N points à régler », avec les quatre premiers points et leur lien (mêmes vérifications que l'en-tête du tableau de bord d'Optimizr, `haptic_site_health_checks()`), puis « Et N autres points → ».
  - Des tuiles d'indicateurs cliquables, qui mènent chacune à son onglet. Par défaut : score Performance mobile du dernier audit (en vert, orange ou rouge) et pages en cache (module Cache actif).
  - **Indicateurs au choix** : le bouton « Personnaliser » (icône de réglages, en bas à droite) affiche la liste des indicateurs disponibles. On les glisse dans le widget, on les range par glisser-déposer et on les retire (bouton ×) ; au clavier, les boutons + et × font de même. Chaque changement est enregistré aussitôt pour le compte connecté (métadonnée `haptic_dashboard_widget_metrics`, AJAX `haptic_dashboard_widget_metrics`) ; « Rétablir par défaut » revient à la sélection d'origine. Glisser-déposer de jQuery UI Sortable, fourni par WordPress (`js/optimizr-dashboard-widget.js`).
  - Indicateurs d'Optimizr : Performance mobile, Performance ordinateur, Accessibilité, Bonnes pratiques et SEO (dernier audit), pages en cache. Sans donnée (pas encore d'audit…), la tuile affiche « – ». Le filtre `haptic_dashboard_widget_metrics` permet d'en ajouter : Optimizr Pro 1.28.0 y met Google Search (clics, impressions, CTR, position), la note Google, les redirections, les pages introuvables et les liens cassés.
  - Les actions rapides du tableau de bord d'Optimizr (`haptic_dashboard_actions`) : ouvrir Optimizr, lancer un audit, vider le cache, et avec Optimizr Pro régénérer le sitemap. Les boutons sont ceux de WordPress et suivent le jeu de couleurs de l'administration.
  - Le widget ne lit que des données déjà enregistrées : aucun appel à Google ni calcul lourd à l'ouverture du tableau de bord.
- Nouvelle icône `sliders` (`haptic_icon()`).
- **Réglage « Widget du tableau de bord WordPress »** dans l'onglet Outils (option `haptic_dashboard_widget`, activée par défaut). Le widget n'est affiché qu'aux comptes qui peuvent régler Optimizr (administrateurs) ; chacun peut aussi le masquer ou le déplacer dans les « Options de l'écran » du tableau de bord, comme tout widget. Filtre `haptic_dashboard_widget_show` pour le masquer par code.

## [7.25.0] - 2026-11-24

Première étape de la prise en charge des réseaux multisites (sous-domaines, sous-dossiers ou un domaine par site). Rien ne change sur un site simple.

### Ajouté
- **Cache de pages sur un réseau multisite.** Il y était refusé, car il ne connaissait qu'un seul domaine. Chaque site du réseau l'active, le règle et le vide désormais pour lui-même.
  - Un fichier de réglages par site (`wp-content/cache/optimizr/sites/<hôte>/<empreinte du chemin>.php`) et un dossier de pages par site (`pages/<hôte>--<numéro du site>/`). Avant le chargement de WordPress, `advanced-cache.php` retrouve le site d'après l'hôte, puis d'après le début du chemin sur un réseau en sous-dossiers (`/site2/…`).
  - `advanced-cache.php` et la constante `WP_CACHE` sont communs au réseau : un administrateur du réseau les met en place en activant le cache sur un site, n'importe lequel. Tant que ce n'est pas fait, l'administrateur d'un site voit un message qui le lui dit. Ils sont retirés quand plus aucun site n'utilise le cache.
  - Vider le cache d'un site ne touche pas aux pages des autres. Une mise à jour (extension, thème, WordPress) vide les pages de tout le réseau. La suppression d'un site ou le changement de son adresse retire ses réglages et ses pages.
  - Nouvelles fonctions : `haptic_cache_config_path()`, `haptic_cache_site_path()`, `haptic_cache_pages_dir_name()`, `haptic_cache_network_in_use()`, `haptic_cache_network_allowed()`, `haptic_cache_request_config_file()`.
- **Adresse de connexion personnalisée sur un réseau multisite.** Elle y était désactivée. Chaque site du réseau règle maintenant la sienne (Sécurité, et assistant de configuration) : sa page `wp-login.php` et son `/wp-admin/` affichent une page introuvable aux visiteurs, sans effet sur les autres sites.
  - Sur un réseau en sous-dossiers, le site principal ne peut pas choisir un identifiant qui est l'adresse d'un autre site. `wp-signup` et `wp-activate` sont réservés.
  - WordPress envoie « mot de passe perdu » vers la page de connexion du site principal : quand celui-ci la masque, ces liens restent sur le site courant (filtre `network_site_url`, toujours chargé).
  - Limite connue : sur un réseau où chaque site a son domaine, un compte connecté sur un site ne l'est pas sur les autres. Le lien « Mes sites » vers l'administration d'un site masqué y affiche donc une page introuvable tant qu'on ne s'est pas connecté par son adresse.
- **Écran « Optimizr » dans l'administration du réseau** (`functions/network.php`, chargé seulement sur un multisite, réservé aux administrateurs du réseau).
  - Tableau des sites : modules actifs, cache de pages, adresse de connexion masquée ou non, et un bouton vers les réglages de chaque site.
  - **Mêmes réglages sur plusieurs sites** : on choisit un site modèle, puis on copie ses réglages vers les sites cochés, comme un export suivi d'un import (les adresses du site modèle sont remplacées par celles de chaque site). Une case donne aussi ces réglages à chaque nouveau site du réseau (option de réseau `haptic_network_template`).
  - Ce qui appartient à un seul site n'est jamais copié : adresse de connexion, établissement et avis, SEO de la page d'accueil, connexions Google, accès accordés aux assistants IA et à la console, mode maintenance, journaux (`haptic_network_copy_excluded()`, filtre du même nom).

### Corrigé
- **Désactivation pour tout le réseau** : WordPress n'appelle la désactivation qu'une fois, sur le site d'où elle est lancée. Seul ce site était nettoyé ; les tâches planifiées et les fichiers générés (clé IndexNow, règle `.htaccess` des médias) des autres sites restaient. Chaque site du réseau est maintenant nettoyé (`haptic_options_deactivate()` parcourt les sites, `haptic_options_deactivate_site()` fait le travail d'un site).
- **Fichiers communs au réseau** : le `.htaccess` de la racine, `wp-config.php`, `wp-content/advanced-cache.php`, `wp-content/cache/optimizr`, le `robots.txt` et un ancien sitemap à la racine sont partagés par tous les sites. Un site autre que le principal pouvait y écrire les règles de cache navigateur, et les retirait pour tout le réseau en désactivant le module Cache ou le plugin chez lui. Seul le site principal écrit et retire désormais les règles du `.htaccess`, le `robots.txt` et l'ancien sitemap (`haptic_owns_shared_files()`) ; sur les autres sites, la carte « Cache navigateur » l'explique à la place de l'interrupteur.
- **Suppression d'un site du réseau** : ses tables `optimizr_redirects`, `optimizr_404` et `optimizr_conversions` restaient dans la base. Elles sont supprimées avec celles de WordPress (filtre `wpmu_drop_tables`).
- L'assistant de configuration ne s'ouvre plus après une activation pour le réseau (il règle un site, pas le réseau) ; il reste accessible depuis chaque site.
- Sur un site neuf (un nouveau site du réseau, par exemple), une migration tentait de nettoyer la table des pages introuvables avant qu'elle existe, ce qui écrivait une erreur de base de données dans le journal.
- Import depuis une autre extension SEO : le comptage des métadonnées (`haptic_migration_meta_stats()`) prépare sa requête avant de l'exécuter, au lieu de la choisir dans l'appel. Même résultat ; le contrôle Plugin Check, devenu plus strict, la refusait.

## [7.24.0] - 2026-11-24

### Modifié
- **Emails d'Optimizr aux couleurs d'Optimizr** : code de connexion (double authentification), alerte de connexion administrateur depuis une nouvelle adresse IP et nouvelle adresse de connexion. Ils sont maintenant en HTML, avec le même habillage que les emails de la console : bandeau nuit avec le logo, petit titre coloré (rouge pour une alerte), nom du site, code en grand à recopier, récapitulatif (compte, date, adresse IP, navigateur, adresse de connexion), encadré orange pour la consigne de sécurité et bouton en dégradé (« Changer mon mot de passe » en rouge, « Ouvrir la page de connexion » en bleu). Le pied dit quel site a envoyé l'email. Une version texte accompagne chaque email pour les messageries qui n'affichent pas le HTML.
- Mise en page commune dans `functions/mail-template.php` (`haptic_mail_send()`), logo `images/optimizr-mail-logo.png` chargé depuis le site.

## [7.23.0] - 2026-11-24

Première release depuis la 7.21.0 : elle comprend aussi la 7.22.0, qui n'a pas été publiée seule. Nouvelle carte « Page d'accueil » dans Optimizr › SEO : quand l'accueil affiche les derniers articles, son titre, sa description et son image de partage s'y règlent, et l'accueil reçoit sa balise `description` et ses balises OpenGraph ; quand l'accueil est une page statique, la carte renvoie vers la boîte « SEO & partage » de cette page.

### Ajouté
- **SEO de la page « Articles ».** Quand l'accueil est une page statique et qu'une page « Articles » est choisie (Réglages › Lecture), la boîte « SEO & partage » de cette page s'applique désormais sur le site à la liste des articles qu'elle affiche, pages suivantes comprises (`/blog/page/2/`) : titre, balise `description`, balises OpenGraph (adresse de la page) et « Visible dans Google ». Avant, WordPress ne la traitant pas comme un contenu seul, sa boîte était sans effet. Nouvelle fonction `haptic_seo_queried_post_id()`.
- La carte « Page d'accueil » de l'onglet SEO renvoie aussi vers la boîte de la page « Articles ».

## [7.22.0] - 2026-11-24

### Ajouté
- **Carte « Page d'accueil » dans Optimizr › SEO** (`functions/seo/seo-home.php`). Quand l'accueil affiche les derniers articles (Réglages › Lecture), aucune page ne porte sa boîte « SEO & partage » : son titre SEO, sa description et son image de partage se règlent désormais ici, avec des compteurs de caractères (50 à 60 pour le titre, 120 à 160 pour la description) et le bouton « Choisir… » de la médiathèque. Options `haptic_seo_home_title`, `haptic_seo_home_desc` et `haptic_seo_home_image`.
- Quand l'accueil est une page statique, la carte n'affiche pas de champs : elle nomme la page et renvoie vers sa boîte « SEO & partage », pour qu'il n'existe qu'un seul endroit où régler l'accueil. Les valeurs déjà saisies pour l'accueil « derniers articles » sont conservées si l'on change de mode.

### Modifié
- L'accueil « derniers articles » reçoit maintenant sa balise `description` (si elle est renseignée) et ses balises OpenGraph (titre, description, adresse de l'accueil, image), avec les mêmes interrupteurs que les autres pages. Avant, Optimizr n'y écrivait aucune balise. Un titre vide garde celui de WordPress (« Nom du site – Slogan ») ; une image vide reprend l'icône du site.

## [7.21.0] - 2026-11-24

### Ajouté
- **Boîte « SEO & partage » de l'éditeur en deux colonnes** : les champs à gauche, l'aperçu à droite, toujours visible pendant la saisie. Sous 880 px de large (éditeur étroit, mobile), l'aperçu passe sous les champs.
- **Résumé en tête de boîte** : trois pastilles (titre, description, image) disent ce qui reste à faire, et l'interrupteur « Visible dans Google » remplace la case « Ne pas indexer ». Un contenu masqué passe la boîte en orange et l'aperçu Google porte l'étiquette « Masqué : n'apparaîtra pas dans Google ».
- **Aperçu du partage** (Facebook, LinkedIn, messageries) à côté de l'aperçu Google, au choix par un contrôle segmenté.
- Liens **« Revenir au motif »** et « Revenir à l'image à la une », visibles seulement sur un champ personnalisé.
- **Image de partage choisie dans la médiathèque** (bouton « Choisir… », taille « large » si elle existe), avec une vignette ; l'adresse peut toujours être collée.

### Modifié
- **Boîte aux couleurs du système de design Optimizr.** `gutenberg/seo-preview.css` dépend désormais de `css/optimizr-tokens.css` (`haptic_tokens_style()`), chargée sur l'écran d'édition ; chaque couleur garde une valeur de secours si la feuille des jetons venait à manquer.
- Champs au style « Netteté » : coins de 10 px, bordure plus foncée au survol, halo bleu au focus, texte de motif grisé.
- Compteurs de caractères : barre de progression avec la zone idéale teintée, et pastille colorée. Orange sous le minimum conseillé (50 pour le titre, 120 pour la description), vert dans la zone idéale, rouge au-delà du maximum. Avant, une description de 150 caractères, pourtant idéale, s'affichait en orange.
- Bouton « Générer la description avec l'IA » (Optimizr Pro) en bouton secondaire avec étincelles, qui pulsent pendant la génération, placé à côté du compteur de la description.
- Aperçu dans Google proche d'un vrai résultat : icône (ou initiale) et nom du site, fil d'Ariane de l'adresse, titre en 20 px, image de partage en vignette à droite.
- Enregistrement : le formulaire envoie `haptic_seo_visible` (interrupteur) et le marqueur `haptic_seo_visibility` ; l'ancien champ `haptic_noindex` reste compris.

## [7.20.1] - 2026-11-23

### Modifié
- **Interface harmonisée avec le système de design Optimizr.** Nouvelle feuille `css/optimizr-tokens.css` : les couleurs, rayons et ombres y sont définis une fois, et la page d'options, l'assistant, l'écran « Sécurisez votre compte », la barre flottante et le panneau de la médiathèque les reprennent (fonction `haptic_tokens_style()`).
- Bouton principal de la page d'options en dégradé avec halo bleu, comme dans l'assistant ; interrupteurs activés et cases cochées en dégradé.
- Champs de formulaire au style « Netteté » : coins de 10 px, bordure plus foncée au survol, halo bleu de 4 px au focus, erreur sur fond rouge pâle (`aria-invalid="true"`), état désactivé grisé, chevron bleu des listes déroulantes, cases à cocher et boutons radio redessinés (l'élément natif reste en place pour le clavier et les lecteurs d'écran). Mêmes champs dans l'assistant et l'écran de bienvenue.
- Gris de l'assistant, de l'écran de bienvenue et de la barre flottante alignés sur ceux de la page d'options ; bleu clair du thème sombre ramené à une seule nuance.
- Panneau de la médiathèque : vert, orange et gris des états repris du système de design.
- Couleurs de l'illustration du tableau de bord reprises du système de design.
- Traduction française : « email » partout, au lieu de « e-mail ».

### Corrigé
- Le contrôle segmenté du dernier audit (tableau de bord) redéfinissait celui des réglages (format des images, bandeau de cookies, audit) : il devient la variante `optimizr-segmented--sm`, et les autres retrouvent leurs options de largeur égale.
- Pastilles d'état : les notes de l'audit partagent le style des pastilles (`optimizr-pill-status`), qui gagne une variante `--bad`.
- Échec d'un import de réglages (onglet Outils) : bandeau d'erreur rouge (`optimizr-notice--bad`, nouvelle variante) au lieu du bandeau orange.

## [7.20.0] - 2026-11-16

### Ajouté
- **Panneau « Optimizr » dans la médiathèque** (`functions/media-panel.php`) : dans la fiche de chaque image (fenêtre de la médiathèque en grille, modale média de l'éditeur, écran « Modifier le média »), Optimizr affiche :
  - le format et le poids de l'image ; si elle a été convertie, son format d'origine et le gain (« WebP · 84 Ko, converti depuis JPEG (412 Ko, 80 % plus léger) ») ;
  - sinon la raison : importée avant l'activation de la conversion, conversion désactivée (lien vers les réglages), GIF gardé pour son animation, image CMJN que le serveur ne sait pas convertir fidèlement, format exclu des réglages ;
  - l'état du texte alternatif, mis à jour pendant la saisie dans le champ de WordPress.
- Sans Optimizr Pro, une ligne présente ce que Pro ajoute au panneau (conversion de l'image, texte alternatif par IA).
- Points d'extension `haptic_media_panel_items`, `haptic_media_panel_actions` et `haptic_media_panel_enabled`, et `window.optimizrMediaPanel` (`setStatus()`, `refresh()`) pour le script des actions.

## [7.19.2] - 2026-11-15

### Modifié
- Seconde version de maintenance pour vérifier la mise à jour depuis les releases GitHub, maintenant que le dépôt est public : tant qu'il était privé, l'appel anonyme à l'API GitHub répondait 404 et aucune release n'était proposée. Aucun changement fonctionnel.

## [7.19.1] - 2026-11-15

### Modifié
- Version de maintenance, publiée pour vérifier sur des sites réels la mise à jour depuis les releases GitHub introduite en 7.19.0 (proposition dans Tableau de bord › Mises à jour, archive `optimizr-7.19.1.zip`, dossier racine `optimizr`). Aucun changement fonctionnel.

## [7.19.0] - 2026-11-13

### Ajouté
- **Mises à jour depuis les releases GitHub** (version GitHub seulement, `functions/github-updates.php`) : la dernière release publique du dépôt (tag `vX.Y.Z`, archive `optimizr-X.Y.Z.zip`) est proposée dans Tableau de bord › Mises à jour et Extensions, mises à jour automatiques comprises, et affichée dans la ligne Optimizr du tableau de bord. Une requête anonyme à l'API GitHub, en cache 12 heures (1 heure après un échec, cache ignoré par « Vérifier à nouveau ») ; aucune licence, aucun compte, aucune donnée du site envoyée. « Voir les détails » affiche les notes de la release. Une extension installée dans un dossier autre que `optimizr` est mise à jour en place. Filtre `haptic_github_updates_enabled`.
- Dès que la réponse de WordPress.org contient Optimizr (slug `optimizr`), ce module s'efface : les mises à jour viennent de WordPress.org.

### Modifié
- `bin/build-wporg.sh` retire `functions/github-updates.php` (`.distignore`) et la ligne qui le charge (`build:github-only`), et échoue s'il reste une adresse `api.github.com` dans la version WordPress.org.
- La désinstallation efface la release GitHub en cache.

## [7.18.1] - 2026-11-13

### Corrigé
- **Taux de consentement à 0 % dans Google Ads** (Google Consent Mode v2) : tant que le visiteur n'avait pas répondu au bandeau, les services `gcmadstorage`, `gcmadsuserdata`, `gcmanalyticsstorage`, `gcmfunctionality`, `gcmpersonalization` et `gcmsecurity` de Tarteaucitron envoyaient `gtag('consent', 'update', … 'denied')` à chaque page. Google lisait ces mises à jour comme des refus explicites, et le diagnostic de la balise annonçait 100 % de signaux refusés, y compris hors EEE. Désormais, sans réponse, seul le consentement par défaut (`denied`, `wait_for_update`) est envoyé ; « refusé » ne part qu'après un vrai refus (cookie `!service=false`), « accordé » ne change pas. Correctif appliqué à `assets/tarteaucitron/tarteaucitron.services.js` et `.min.js`.
- `tarteaucitron.services.min.js`, chargé par la librairie sans numéro de version, restait 30 jours dans le cache des navigateurs après une mise à jour : son adresse porte désormais `?ver=` (variable `window.tarteaucitronServicesVersion`, définie par `functions/cookies.php`, lue par `tarteaucitron.js` et `.min.js`).

## [7.18.0] - 2026-11-13

### Ajouté
- **Désactivation des commentaires** (onglet Sécurité, carte « Commentaires », option `haptic_sec_disable_comments`, désactivée par défaut, `functions/security-comments.php`) : commentaires et pings fermés sur tous les contenus (`comments_open`, `pings_open`, statut par défaut des nouveaux contenus, prise en charge `comments` et `trackbacks` retirée des types de contenu) ; commentaires existants masqués sur le site (modèle de commentaires vide, blocs de commentaires des thèmes en blocs, compteurs à zéro, script `comment-reply` et widget « Commentaires récents » retirés) ; flux de commentaires retirés des liens du `<head>` et redirigés en 301 vers la page ou l'accueil ; en-tête `X-Pingback` et méthodes `pingback.*` de XML-RPC retirés ; routes `/wp/v2/comments` de l'API REST supprimées ; menu Commentaires, écrans `edit-comments.php` et `comment.php` (redirigés vers le tableau de bord), widgets et compteurs de commentaires du tableau de bord masqués ; nœud Commentaires retiré de la barre d'administration et de la barre flottante. Rien n'est modifié en base : désactiver le réglage rend les commentaires tels qu'ils étaient. Filtre `haptic_comments_disabled`.

## [7.17.0] - 2026-11-10

### Modifié
- **Menu latéral à la place de la ligne d'onglets** (`haptic_render_tabs_nav()`, `haptic_admin_nav()`) : avec Optimizr Pro, la page comptait 16 onglets sur une ligne. Ils sont désormais rangés dans une colonne à gauche, par rubrique, dans l'ordre, avec les icônes et les couleurs des thèmes du tableau de bord : Tableau de bord et Suivi en tête, puis Sécurité et conformité, Visibilité, Performance, Contenu et outils. Dans une rubrique, les onglets suivent l'ordre des modules du thème. La rubrique d'un onglet est celle de son premier module, ou sa nouvelle clé `group` (`''` pour un lien en tête) : les onglets d'une extension trouvent leur place sans changement. Menu collant au défilement ; sur petit écran (960 px et moins), il devient une liste déroulante groupée par rubrique.
- **Onglet Images** (`tab=images`, rubrique Performance) : images à la une et formats d'image quittent l'onglet Contenus, qui devient **Types de contenu** (module d'Optimizr Pro, affiché seulement avec lui). Les réglages passent dans le groupe `haptic_group_images` ; l'ancienne adresse `tab=content` ouvre l'onglet Images quand Types de contenu est absent (filtre `haptic_admin_tab_aliases`).
- L'onglet Avancé s'appelle **Emails** (même adresse `tab=advanced`), dans la rubrique Sécurité et conformité.
- Un onglet n'est plus affiché pour un module inconnu (extension désactivée) même si le tableau de bord n'a jamais été enregistré.
- Cartes d'indicateurs du tableau de bord sur deux colonnes, et synthèse de l'onglet Suivi sur une colonne, plus tôt : la page est moins large à côté du menu.

### Retiré
- Flèches de défilement de la ligne d'onglets (`initTabsScroll`), devenues inutiles.

## [7.16.0] - 2026-11-10

### Ajouté
- **Onglet « Suivi »** (après le tableau de bord, module Cookies & RGPD, `functions/tracking.php`) : tableau de bord des conversions sur 7, 30 ou 90 jours. Synthèse (total, moyenne par jour, évolution par rapport à la période précédente, contacts, rendez-vous et visites, engagement, ventes WooCommerce), graphique empilé par jour (par semaine sur 90 jours), **part des conversions faites par des visiteurs qui ont refusé les cookies** (que Google Analytics et Google Ads ne voient pas), conversions par action avec évolution, courbe et dernière vue, **points à vérifier** (bandeau désactivé, action qui ne reçoit plus rien alors qu'elle en recevait, action suivie jamais vue en deux semaines, paniers abandonnés), pages qui convertissent, boutique (ventes, commandes, panier moyen, entonnoir panier → commande). Optimizr Pro y ajoute les sources de visiteurs de Google Analytics 4 (actions `haptic_tracking_main` et `haptic_tracking_aside`, filtres `haptic_tracking_alerts` et `haptic_tracking_action_groups`).
- **Comptes sur le site** : le signal anonyme `haptic_conversion_seen` porte désormais le chemin de la page (sans paramètres) et l'accord du visiteur pour la mesure d'audience (état tarteaucitron de Google Analytics ou Tag Manager), comptés par jour dans la table `{prefix}optimizr_conversions`. Ni cookie, ni adresse IP, ni donnée du visiteur ; au plus 30 signaux par minute et par adresse (hachée, gardée une minute). Le montant d'une commande est relu sur la commande (clé vérifiée), comptée une seule fois (méta `_haptic_conversion_counted`). Comptes de plus de 400 jours effacés chaque jour.
- La désinstallation avec « Journaux et historique » supprime aussi la table des comptes.

## [7.15.0] - 2026-11-10

### Ajouté
- **Formulaires de contact** : en plus de Contact Form 7, envois réussis de WPForms (`wpformsAjaxSubmitSuccess`), Gravity Forms (`gform_confirmation_loaded`), Fluent Forms (`fluentform_submission_success`), Elementor Pro (`submit_success`), Ninja Forms (`submit:response`) et Formidable (`frmFormComplete`), et message de confirmation de WPForms, Gravity Forms ou Formidable après un envoi sans AJAX. Paramètres `form_plugin` et `form_id` ; champs relevés à l'envoi et transmis en `inputs` (conversions améliorées d'Optimizr Pro). La carte de l'assistant indique les extensions détectées (`haptic_form_plugins()`).
- **Page de remerciement vue** (`thankyou`, `generate_lead` avec `page_path`) : chemins saisis dans l'assistant (adresse complète acceptée), pour les formulaires qui redirigent ou qu'Optimizr ne reconnaît pas.
- **Clic pour l'itinéraire** (`directions`, `click_directions`, Meta `FindLocation`) : Google Maps, `maps.app.goo.gl`, Waze, Plans d'Apple, liens `geo:`.
- **Clic sur un bouton marqué** (`cta`, `click_cta` avec `link_text`, Meta `Lead`) : tout élément portant la classe CSS `optimizr-conversion`.
- **Clic pour laisser un avis Google** (`review`, `click_review`) et **clic vers un réseau social** (`social`, `click_social`), décochés par défaut.
- **WooCommerce** (actions proposées quand WooCommerce est actif) : ajout au panier (`add_to_cart`, AJAX des listes et des blocs, ou formulaire classique gardé en session jusqu'à la page suivante), commande commencée (`begin_checkout`, montant du panier) et commande passée (`purchase`, une fois par commande grâce à la méta `_haptic_conversion_sent`, clé de commande vérifiée), avec `value` hors livraison et taxes, `currency`, `items` et `transaction_id`. Meta : `AddToCart`, `InitiateCheckout`, `Purchase` ; montants transmis à Google Ads et Meta par Optimizr Pro 1.19.0.
- Icônes `cart`, `share` et `star`.

## [7.14.0] - 2026-11-10

### Ajouté
- **Conversion « Inscription à la lettre d'information »** (`newsletter`) dans l'assistant de suivi des campagnes : inscriptions faites avec MailPoet, Brevo ou Mailchimp for WordPress, comptées seulement quand l'extension les confirme. Envoyées à Google Analytics 4 (évènement recommandé `sign_up`, avec `method` et `form_id`), à Google Tag Manager (`optimizr_conversion`), et avec Optimizr Pro à Google Ads (libellé de conversion propre) et au Pixel Meta (`CompleteRegistration`). Les champs du formulaire accompagnent l'évènement `optimizr:conversion` (`inputs`), comme pour Contact Form 7, pour les conversions améliorées.
- Détection (`js/optimizr-conversions.js`) : MailPoet (requête `subscribers` / `subscribe`) et l'extension Brevo (`sib_form_action=subscribe_form_submit`, statut `success` ou `update`) par l'évènement jQuery `ajaxSuccess` ; formulaire Brevo intégré depuis sibforms.com par son panneau de confirmation ; Mailchimp for WordPress par l'évènement `subscribed` de son API, en AJAX comme après rechargement de la page. Une adresse déjà inscrite n'est pas comptée.
- L'action est cochée d'office quand l'une de ces extensions est active, y compris sur un site dont le suivi était déjà réglé (`haptic_conversions_settings()` : une action absente des réglages enregistrés prend sa valeur par défaut). La carte de l'assistant indique les extensions détectées (`haptic_newsletter_plugins()`).

## [7.13.1] - 2026-11-10

### Corrigé
- La barre flottante ne s'affichait pas quand le thème ou une extension masque la barre d'administration de WordPress (`add_filter('show_admin_bar', '__return_false')`, `show_admin_bar(false)`) : son affichage ne dépend plus que de l'option, du rôle et de la préférence « Afficher la barre d'outils » du profil (`haptic_toolbar_should_show()`). La barre de WordPress est masquée en dernier (filtre `show_admin_bar`, priorité maximale).

## [7.13.0] - 2026-11-10

### Ajouté
- **Import depuis Yoast SEO, All in One SEO, Rank Math, SEOPress et The SEO Framework** (`functions/migration.php`, `js/optimizr-migration.js`), dans une carte de l'onglet Outils affichée seulement quand l'une de ces extensions est installée ou a laissé des données. Elle détaille ce qu'elle a trouvé, puis importe par lots (AJAX `haptic_migration_batch`, 100 contenus par lot) le titre SEO, la description, l'image de partage et le « noindex » de chaque contenu vers `_haptic_og_title`, `_haptic_og_desc`, `_haptic_og_image` et `_haptic_noindex`.
- Traduction des variables : `%%title%%` (Yoast), `#post_title` (All in One SEO), `%title%` (Rank Math) et `%%post_title%%` (SEOPress) deviennent `{titre_page}`, `%%sitename%%`, `#site_title`, `%sitename%` et `%%sitetitle%%` `{nom_site}`, le séparateur prend la valeur choisie dans l'extension, etc. The SEO Framework n'a pas de variables : le nom du site est ajouté au titre importé comme il le faisait (côté et séparateur repris), sauf pour un contenu où il était retiré. Les variables sans équivalent (numéro de page, année, champs personnalisés) sont retirées.
- Option « Reprendre ses modèles de titre et de description » (ceux des pages, sinon des articles), pour une seule source à la fois, cochée d'office pour la première seulement si ceux d'Optimizr n'ont jamais été modifiés.
- Option « Désactiver l'extension après l'import » (`deactivate_plugins()`, jamais de suppression). À la fin (AJAX `haptic_migration_finish`), le module SEO et ses balises automatiques sont activés, le cache vidé, et le résumé enregistré (option `haptic_migration_log`, exclue de l'export).
- **Réglages de Solid Security** (anciennement iThemes Security), dans la même carte : adresse de connexion masquée (`haptic_sec_login_slug`, si Optimizr n'en a pas déjà une), limite des tentatives (nombre d'essais et durée du blocage), adresses IP autorisées (ajoutées aux siennes ; les plages CIDR ne sont pas reprises), Cloudflare, double authentification (chaque compte la remet en place à sa prochaine connexion), et avec Optimizr Pro éditeur de fichiers, XML-RPC et énumération des comptes. Une protection n'est jamais désactivée. Le module Sécurité est activé.
- **Autres données** : filtre `haptic_migration_extras` (donnée rattachée à une source, résumé et import, AJAX `haptic_migration_extra`), utilisé par Optimizr Pro 1.18.0 pour les redirections. Une source peut n'avoir aucune donnée SEO (Solid Security). La carte s'intitule désormais « Importer depuis une autre extension » et range les données par extension, chacune avec sa case.
- Filtres `haptic_migration_sources` (autres extensions) et `haptic_migration_solid_settings`, action `haptic_migration_finished`.
- Une valeur déjà saisie dans Optimizr n'est jamais remplacée ; une valeur égale au résultat du modèle d'Optimizr n'est pas enregistrée, pour que le modèle continue de s'appliquer.
- Les données des autres extensions restent en base : les réactiver retrouve tout. Une extension n'est désactivée que si quelque chose en a été importé.

## [7.12.0] - 2026-11-10

### Ajouté
- **Barre flottante** (`functions/toolbar.php`, `css/optimizr-toolbar.css`, `js/optimizr-toolbar.js`), désactivée par défaut : sur le site, elle remplace la barre d'administration de WordPress par un module flottant qui garde l'essentiel. Modifier la page affichée (ou la catégorie, l'auteur, le modèle d'un thème de blocs), créer un contenu, état SEO de la page (aperçu Google, alerte `noindex` ou site masqué aux moteurs), vidage du cache de la page ou du site, audit de la page, commentaires en attente et mises à jour, rappel de maintenance d'Optimizr Pro, onglets d'Optimizr, raccourcis des autres extensions, compte et déconnexion. « Voir comme un visiteur » masque le module jusqu'à la touche Échap. Chaque élément n'apparaît que si le module correspondant est actif et que le compte a le droit de s'en servir.
- Trois designs au choix : **pastille** (bouton rond dans un coin qui ouvre un menu), **dock** (capsule en bas au centre) et **fiche de la page** (languette sur le bord qui ouvre une fiche). Thème clair ou sombre selon l'appareil.
- Carte **Barre flottante** dans l'onglet Outils : activation, design, côté de l'écran, rôles concernés (options `haptic_toolbar`, `haptic_toolbar_style`, `haptic_toolbar_side`, `haptic_toolbar_roles`). L'administration garde la barre de WordPress et son menu Optimizr ; un compte qui a masqué la barre d'outils dans son profil n'a pas non plus le module.
- Filtres `haptic_toolbar_show`, `haptic_toolbar_context`, `haptic_toolbar_collect_nodes` et `haptic_toolbar_other_nodes`.
- Onglet Audit : le paramètre `audit_url` (adresse du site) préremplit la page et lance l'audit à l'ouverture.

## [7.11.0] - 2026-11-10

### Ajouté
- **Menu « Optimizr » dans la barre d'administration** (`functions/admin-bar.php`), sur le site comme dans l'administration : il ouvre le tableau de bord du plugin et donne un lien vers chaque onglet affiché (modules actifs et onglets d'Optimizr Pro), puis vers l'assistant de configuration et le suivi des campagnes. Icône d'Optimizr, colorée comme les autres icônes de la barre, et visible aussi sur téléphone. Réservé aux comptes qui ont la capacité `manage_options` ; le filtre `haptic_admin_bar_show` permet de le masquer.

### Modifié
- Le menu « Cache » de la barre d'administration (vider tout le cache, vider la page affichée) passe sous Optimizr › Cache. Il reste seul dans la barre pour un compte qui peut vider le cache sans accéder aux réglages (filtre `haptic_cache_purge_capability`).

## [7.10.0] - 2026-11-04

### Ajouté
- **Carte « Google Search » du tableau de bord** (`haptic_render_dashboard_search()`, colonne des indicateurs) : remplie par une extension avec l'action `haptic_dashboard_search` (chiffres de la Search Console d'Optimizr Pro 1.17.0). Sans Optimizr Pro, elle présente la Search Console, avec un lien pour l'ouvrir ; « Masquer » la retire pour le compte (clé `search` de `haptic_dashboard_hidden`).
- Search Console dans la liste des fonctions d'Optimizr Pro.

## [7.9.0] - 2026-11-04

### Ajouté
- **Suivi des campagnes** (`functions/campaigns.php`, menu Optimizr › Suivi des campagnes) : parcours guidé plein écran pour mettre en place la mesure des campagnes Google (et Meta avec Optimizr Pro), avec la présentation et la navigation de l'assistant de configuration. Étapes : objectif, mesure d'audience (Google Analytics 4 ou Google Tag Manager, aide pour trouver chaque identifiant, format vérifié, mise en garde contre la double mesure), conversions, consentement (bandeau, politique de confidentialité, Google Consent Mode v2), récapitulatif. L'enregistrement active le module Cookies & RGPD et le bandeau ; l'écran final liste les vérifications à faire avant de lancer les campagnes.
- **Conversions** (`functions/conversions.php`, `js/optimizr-conversions.js`) : formulaire Contact Form 7 envoyé, clic sur un numéro de téléphone, une adresse e-mail, WhatsApp un service de prise de rendez-vous (domaines au choix) ou un fichier à télécharger (PDF, Word, Excel, PowerPoint, ZIP…). Envoyées à Google Analytics 4 (`generate_lead`, `click_phone`, `click_email`, `click_whatsapp`, `click_booking`, `click_download`) par `gtag()`, qui applique le Consent Mode v2, et à Google Tag Manager (évènement `optimizr_conversion`). API `window.optimizrConversion()` pour d'autres formulaires, évènement DOM `optimizr:conversion` pour les extensions.
- **État du suivi** dans le panneau latéral de l'onglet Cookies & RGPD : outils renseignés, conversions suivies et date de la dernière conversion vue sur le site (signal anonyme, option `haptic_conversions_seen`, exclue de l'export).
- Points d'extension `haptic_campaigns_*` et `haptic_conversion_*` (étapes Google Ads et Meta d'Optimizr Pro 1.16.0).

## [7.8.0] - 2026-10-30

### Ajouté
- **Nouveau tableau de bord** (`functions/dashboard.php`). En-tête illustré, dans le style de l'assistant de configuration (fond nuit, trame, dégradés) : salutation, nombre de points à régler avec leur bouton d'action, état par thème en pastilles, et illustration où chaque thème porte un point vert ou orange. Les vérifications réussies se déplient en dessous. Points à régler et pastilles viennent de `haptic_site_health_checks()`, dont chaque vérification peut indiquer son `module` ou son `group` (sinon déduit de l'onglet de son lien).
- **Modules rangés par thème** (filtre `haptic_dashboard_groups` : Sécurité et conformité, Visibilité, Performance, Contenu et outils, avec les modules d'Optimizr Pro), en liste compacte : icône teintée de la couleur du thème, description, état, lien « Configurer », modules actifs en tête. Un thème sans module n'est pas affiché.
- **Activation sans enregistrement** : l'interrupteur d'un module l'active ou le désactive aussitôt (AJAX `haptic_module_toggle`), met à jour les onglets et affiche une confirmation avec « Configurer → » ou « Annuler ». Le tableau de bord n'a plus de barre d'enregistrement.
- **Indicateurs** : dernier audit PageSpeed (scores mobile et ordinateur, courbe du score Performance sur les 7 derniers audits de l'historique), état du cache (pages en cache, protections, dernier vidage, bouton « Vider »).
- **Actions rapides** dans l'en-tête de la page (filtre `haptic_dashboard_actions`) : vider le cache, lancer un audit.
- **Carte « Versions et licence »** : version installée et mise à jour proposée par WordPress, lignes ajoutées par Optimizr Pro (action `haptic_dashboard_versions`, fonction `haptic_dashboard_version_row()`).
- « Plus tard » sur l'invitation à lancer l'assistant, et « Masquer » sur la présentation d'Optimizr Pro : retenus pour chaque compte (métadonnée `haptic_dashboard_hidden`).
- **Intégration continue** (`.github/workflows/ci.yml`) : à chaque pull request et à chaque push sur `main`, syntaxe PHP de PHP 7.4 à 8.4 (`bin/check-php.sh`), numéro de version identique partout (`bin/check-version.sh`) et Plugin Check sur la version WordPress.org.
- **Release automatisée** (`.github/workflows/release.yml`) : « Run workflow » avec le numéro `X.Y.Z` crée la release sur `main` (tag `vX.Y.Z`, titre `X.Y.Z`, notes reprises du CHANGELOG) et y ajoute `optimizr-X.Y.Z.zip` (dossier racine `optimizr`). Une release publiée à la main est vérifiée et complétée de la même façon. Branche `stable` jamais modifiée.
- `.github/` exclu des archives (`export-ignore`).

### Modifié
- Sans Optimizr Pro, ses fonctions sont présentées dans une seule carte, en fin de liste et sur la page d'Optimizr uniquement (aucun module verrouillé ni interrupteur désactivé), conformément aux règles 5, 9 et 11 du répertoire WordPress.org.
- Invitation à lancer l'assistant sur fond clair, avec les trois piliers en illustration.
- Icônes `gauge`, `plus` et `close` ; `haptic_icon_paths()` renvoie les tracés seuls.
- Cartes de modules (`.optimizr-module`) et bandeau `.optimizr-onboarding-cta` retirés au profit des nouveaux composants.

### Corrigé
- README : « Version actuelle » indiquait 7.6.1 au lieu de 7.7.0.

## [7.7.0] - 2026-10-26

### Ajouté
- **Apparence « Thème du site »** du bandeau de cookies (nouveau réglage **Apparence** de l'onglet Cookies, option `haptic_option_tarteaucitron_appearance`, `theme` ou `custom`). Le bandeau et le panneau « Personnaliser » reprennent le fond de la page, la couleur du texte, la police du texte et des titres, et le style des boutons du thème (couleur, arrondi, graisse, capitales, espacement). Ces valeurs sont lues sur la page par `js/optimizr-cookies-theme.js`, avec des éléments témoins hors écran : bouton de l'éditeur de blocs (`.wp-element-button`), sinon `.button`, sinon la couleur des liens. Fonctionne avec les thèmes blocs comme avec les thèmes classiques. « Tout accepter » et « Tout refuser » prennent le même style (même poids pour les deux choix), « Personnaliser » est en contour. Chaque couleur lue reste contrôlée : si le texte du thème n'atteint pas 4,5:1 sur son fond, le texte lisible calculé le remplace. Les couleurs Optimizr restent en secours si une valeur ne peut pas être lue.
- Apparence par défaut : « Thème du site », sauf sur un site où des couleurs ont déjà été enregistrées avec Optimizr Pro (il garde « Couleurs du bandeau »). L'aperçu de l'onglet suit le réglage, avec les couleurs des styles globaux du thème (`theme.json`).

### Modifié
- **Nouveau style du bandeau de cookies et du panneau « Personnaliser »**, dans une feuille dédiée (`css/optimizr-cookies.css`) chargée après celle de Tarteaucitron (`useExternalCss`, les deux feuilles sont désormais mises en file par WordPress). Bandeau : carte arrondie sur fond assombri et flouté (position centre), carte flottante sur toute la largeur (haut, bas), icône de cookie dessinée à la place des émojis ☝ 🍪, bouton × discret, lien vers la politique de confidentialité souligné. Panneau : fenêtre centrée (plein écran sur téléphone), en-tête avec « Tout accepter / Tout refuser », catégories dépliables avec chevron, une carte par service avec ses boutons Autoriser / Interdire (contour au repos, plein et coché quand c'est le choix enregistré, au lieu de l'opacité réduite), « Fermer » et « Enregistrer » dans une barre fixée en bas. Police du thème, zones cliquables de 44 px, focus visible, animations coupées si le visiteur les réduit.
- La position choisie est posée sur `<html data-optimizr-tac="top|middle|bottom">` par le script de configuration : Tarteaucitron donne la même classe aux positions haut et milieu. Les couleurs sont des variables `--otac-*` posées sur `:root`.
- Couleurs par défaut de l'apparence « Couleurs du bandeau » : bandeau et panneau blancs, bouton « Tout refuser » ardoise (`#1f2937`), bouton « Personnaliser » gris clair (`#eef0f3`). Les couleurs enregistrées avec Optimizr Pro sont conservées. Un bouton de la couleur du bandeau reçoit un contour.
- Aperçu de l'onglet Cookies : texte des boutons calculé comme sur le site, coins et ombre du nouveau bandeau. Le ratio de contraste affiché par Optimizr Pro mesure le texte réellement affiché sur le bouton (sombre ou blanc).

### Corrigé
- Textes illisibles du bandeau et du panneau : la croix, le lien vers la politique de confidentialité, le titre et le texte du panneau, « Préférences pour tous les services » et les titres de catégorie restaient en blanc sur les fonds clairs choisis.
- La couleur du bouton « Personnaliser » n'était jamais appliquée (le sélecteur visait une classe que Tarteaucitron ne pose pas sur ce bouton).
- La couleur du texte de chaque fond (bandeau, panneau, boutons) est choisie par `haptic_readable_text_color()` entre sombre et blanc selon le meilleur contraste, et passe au noir quand aucun des deux n'atteint 4,5:1 : le niveau AA est atteint quelle que soit la couleur choisie. Nouvelles fonctions `haptic_relative_luminance()` et `haptic_contrast_ratio()`.

## [7.6.2] - 2026-10-25

### Corrigé
- Adresse de connexion personnalisée : un visiteur non connecté qui ouvrait une adresse de l'administration (`/wp-admin/…`) voyait une page « Page introuvable » sans mise en forme, et non la page 404 du thème comme pour `wp-login.php` ou une adresse inexistante. `haptic_sec_not_found()` affiche désormais le modèle 404 du thème dans tous les cas (thèmes classiques et thèmes blocs, styles des blocs compris, `index.php` si le thème n'a pas de `404.php`, filtre `template_include` appliqué pour la page 404 d'Optimizr Pro). La page minimale ne sert plus qu'en dernier recours.

## [7.6.1] - 2026-10-24

### Modifié
- Le plugin s'appelle désormais **Optimizr** (en-tête `Plugin Name` et titre de `readme.txt`), au lieu de « Haptic Optimizr » : WordPress.org déduit le slug du nom, et `optimizr` doit rester égal au domaine de traduction et au dossier des sites déjà installés. Réglages, préfixe `haptic_`, dossier et slug inchangés.
- Script de l'écran « Sécuriser votre compte » (carte cochée, « Plus tard » qui devient « Continuer ») sorti du code PHP, où il tenait sur une ligne, dans `js/optimizr-welcome.js`.
- Script de Tarteaucitron enregistré sous le nom `optimizr-tarteaucitron` au lieu de `tarteaucitron`, pour ne pas entrer en conflit avec une autre extension qui le charge.

### Corrigé
- Plugin Check ne signale plus d'erreur : les valeurs de `$_SERVER` du cache des pages (`functions/cache-serve.php`, qui tourne avant WordPress) sont lues par une seule fonction, `haptic_cache_server_var()`, qui écarte celles contenant des caractères de contrôle ; lecture de la page en cache et appels volontaires de hooks de WordPress (`wp_login_failed`, `login_footer`, `login_redirect`, `set_time_limit()` de l'audit) justifiés dans le code.
- Cache des pages : une page dont l'adresse contient une apostrophe n'était jamais mise en cache, car WordPress échappe `$_SERVER` après le passage d'`advanced-cache.php` : l'adresse lue à l'écriture (`/l\'ete/`) ne correspondait plus à celle lue pour servir la page. La même valeur est désormais utilisée des deux côtés.
- `readme.txt` : l'assistant se relance depuis **Optimizr › Wizard** (et non « Assistant »).

## [7.6.0] - 2026-10-21

### Ajouté
- **Module Cache** et son onglet (`functions/cache.php`). Toutes ses fonctions sont désactivées par défaut ; sur un site existant, le module lui-même s'active depuis le tableau de bord.
- **Cache des pages** : les pages vues par les visiteurs non connectés sont enregistrées en HTML dans `wp-content/cache/optimizr/pages/<hôte>/` et servies avant le chargement de WordPress par `wp-content/advanced-cache.php`, qui charge `functions/cache-serve.php` (PHP natif). Optimizr ajoute `define('WP_CACHE', true);` en haut de `wp-config.php`, ou indique la ligne à ajouter s'il ne peut pas l'écrire. Réglages : durée de vie (10 heures par défaut), adresses exclues avec jokers, cache séparé pour les téléphones. Écartés : personnes connectées et cookies de commentaire, de contenu protégé ou de panier, recherches, aperçus, flux, pages introuvables, panier, commande et compte WooCommerce, adresses avec paramètres autres que ceux de suivi, réponses autres que 200 ou qui posent un cookie, constante `DONOTCACHEPAGE`. Seul l'hôte du site est servi et mis en cache (un en-tête Host forgé n'écrit aucun fichier). Pages écrites dans un fichier temporaire puis renommées ; en-tête `X-Optimizr-Cache: HIT` et réponse 304 si la page n'a pas changé.
- **Vidage automatique**, en fin de requête et une seule fois : la page d'un contenu modifié, l'accueil et ses archives ; tout le cache quand un contenu est publié, dépublié ou change d'adresse, et après un changement de menu, de widget, de thème, de catégorie, d'extension, de réglage de WordPress ou d'Optimizr, ou un import de réglages. Commentaires : la page du contenu commenté.
- **Vidage manuel** : bouton « Vider tout le cache » de l'onglet et menu « Cache » de la barre d'administration (tout le site, ou la page affichée), réservés à `manage_options` (filtre `haptic_cache_purge_capability`).
- **Cache navigateur et compression** : bloc « Optimizr Cache » du `.htaccess` (Apache, LiteSpeed), images, polices et vidéos gardées un an, styles et scripts un mois, compression gzip en option. Sur un autre serveur, l'onglet affiche les règles Nginx à transmettre à l'hébergeur.
- **Détection des conflits** (`functions/cache-files.php`) : une autre extension de cache active (WP Rocket, W3 Total Cache, WP Super Cache, LiteSpeed Cache, WP Fastest Cache, Cache Enabler, Hummingbird, SiteGround Speed Optimizer, Breeze, WP-Optimize, FlyingPress, Swift Performance, Comet Cache) ou un `advanced-cache.php` étranger empêche d'activer le cache des pages. Le cache de l'hébergeur (WP Engine, Kinsta, Pantheon, GoDaddy, Pressable, Varnish) est signalé, et vidé avec celui d'Optimizr pour WP Engine, Pantheon et l'extension Nginx Helper. Pas de cache des pages sur un multisite.
- Panneau « État du cache » (pages en cache, poids, dernier vidage), pastille du module et ligne « Cache des pages » dans l'état du site du tableau de bord. Module « Cache » dans l'étape Modules de l'assistant.
- Points d'extension : action `haptic_cache_purged` (utilisée par Optimizr Pro 1.8.0 pour le préchargement et Cloudflare), action `haptic_cache_aside`, filtres `haptic_cache_skip_request`, `haptic_cache_post_urls`, `haptic_cache_bypass_cookies`, `haptic_cache_ignored_query_args`, `haptic_cache_conflicting_plugins`, `haptic_cache_host_caches`, `haptic_cache_internal_options` ; fonctions `haptic_cache_purge_all()`, `haptic_cache_purge_urls()` et `haptic_cache_page_active()`. Icône `zap` dans `haptic_icon()`.
- La désactivation du réglage, du module ou du plugin, et la suppression du plugin, retirent `advanced-cache.php`, la ligne de `wp-config.php`, le bloc du `.htaccess` et les pages en cache. Les fichiers PHP écrits sont retirés d'OPcache. Après une mise à jour ou un déplacement du plugin, `advanced-cache.php` est réécrit à la visite suivante de l'administration.

## [7.5.0] - 2026-10-21

### Ajouté
- **Audit Lighthouse** (nouvel onglet Audit, `functions/audit.php`, `js/optimizr-audit.js`) : scores de performance, d'accessibilité, de bonnes pratiques et de SEO d'une page du site, sur mobile ou sur ordinateur, mesurés par Google avec l'API PageSpeed Insights. Affiche les mesures de laboratoire (FCP, LCP, TBT, CLS, Speed Index), les données réelles des visiteurs de Chrome (Chrome UX Report, LCP, INP, CLS) quand Google en a, et les 10 principaux points à améliorer de chaque catégorie avec leur explication, dans la langue de l'administration. Lien vers le rapport complet sur PageSpeed Insights.
- Le dernier audit de chaque appareil (`haptic_audit_results`) et l'historique des 30 derniers (`haptic_audit_history`) sont conservés : ni exportés, ni importés, effacés avec les journaux à la suppression du plugin.
- Clé API Google (`haptic_audit_api_key`), gratuite, réglée dans l'onglet : Google ne sert plus les requêtes sans clé. Exportée seulement avec « Inclure les clés API », comme les autres clés.
- Rien n'est envoyé à Google sans clic sur « Lancer l'audit » ; un seul audit à la fois. Un site à une adresse locale ou privée est signalé, puisque Google ne peut pas l'ouvrir. Service externe déclaré dans le readme.txt.

## [7.4.1] - 2026-10-15

### Corrigé
- **Formats d'image** : une image JPEG en CMJN (préparée pour l'impression, avec son profil ICC) convertie en WebP ou AVIF avait des couleurs très différentes de l'original (verts saturés, jaunes délavés). WebP et AVIF n'acceptent que le RVB, et ImageMagick y passait l'image sans tenir compte de son profil. Avec Imagick, l'image est maintenant convertie en sRGB avec son profil, comme le fait le navigateur pour afficher le JPEG (profil sRGB compact sous licence CC0 dans `assets/icc/`) ; avec GD, qui ignore les profils ICC, une image CMJN garde son format JPEG. Éditeurs `Haptic_Image_Editor_Imagick` et `Haptic_Image_Editor_GD` (`functions/class-haptic-image-editors.php`), utilisés à la place de ceux de WordPress tant que la conversion est active.
- Les images déjà converties avec ce défaut ne sont pas refaites : supprimez-les et importez-les de nouveau.

## [7.4.0] - 2026-10-15

### Ajouté
- **Formats d'image** (onglet Contenu, `functions/images.php`) : les images JPEG et PNG importées sont enregistrées en WebP ou en AVIF, taille « full » et tailles intermédiaires comprises, par l'éditeur d'images de WordPress (GD ou Imagick), sans service externe. Réglages : interrupteur « Convertir les images importées » (désactivé par défaut), format, qualité (82 par défaut) et formats d'origine à convertir. Le fichier d'origine est conservé et référencé comme image originale (`original_image`). Les GIF ne sont jamais convertis (animations) ; les photos HEIC, que WordPress convertit en JPEG, passent directement au format choisi.
- AVIF proposé seulement si le serveur sait l'écrire (WordPress 6.5+, GD ou Imagick compilés avec AVIF) ; s'il ne le peut plus, les images passent en WebP. Sans WebP ni AVIF, la carte le signale et les images sont importées telles quelles.
- Avant WordPress 6.7, qui ne convertit que les images redimensionnées ou pivotées, Optimizr enregistre lui-même la copie convertie de la taille « full ».
- Fonctions `haptic_image_target_mime()`, `haptic_image_source_mimes()`, `haptic_image_format_supported()` et `haptic_image_convert_attachment_file()`, utilisées par Optimizr Pro 1.7.0 pour convertir la médiathèque existante.

### Modifié
- Le module « Images à la une » devient « Images » : il regroupe les images à la une et les formats d'image. Son état (activé ou non) est conservé.

## [7.3.0] - 2026-10-15

### Ajouté
- **Assistant de configuration, étape Sécurité** : nouvelle section « Connexion des comptes » avec la double authentification (recommandée, cochée par défaut tant que le réglage n'a jamais été enregistré). Optimizr Pro 1.6.0 y ajoute les passkeys. Filtre `haptic_onboarding_account_toggles`, enregistré comme les protections (`haptic_sec_<clé>`).
- **Assistant de configuration, compte de l'administrateur** : après « Appliquer les réglages », avec le module Sécurité, un écran (`step=account`) fait mettre en place la double authentification (et la passkey d'Optimizr Pro) de son propre compte, avec les mêmes étapes que l'écran proposé à la connexion, puis mène à l'écran final. « Plus tard » y passe directement ; rien à proposer (déjà en place, protections désactivées) : l'écran final s'affiche aussitôt.
- Fonctions `haptic_sec_account_steps()` (étapes d'un compte, sans la condition « Plus tard »), `haptic_sec_account_enqueue()` et `haptic_sec_account_cards()` : les étapes de l'écran « Sécurisez votre compte » réutilisables ailleurs.
- Icônes `phone` et `key` dans `haptic_icon()`.

### Corrigé
- Écran « Sécurisez votre compte » (`wp-login.php?action=haptic_secure`) : la feuille de la page de connexion de WordPress, chargée après les styles de l'écran, en annulait les marges et les espacements (`.login *`) et faisait flotter les boutons principaux ; cartes collées, bouton « Ajouter une passkey » à côté du titre suivant, « Plus tard » décalé. Les styles passent dans `css/optimizr-welcome.css`, chargée après celle de la page de connexion et entièrement préfixée par `.optimizr-welcome`.

### Modifié
- Écran « Sécurisez votre compte » repensé : en-tête avec le prénom du compte, une carte par étape avec son icône et son badge (« Obligatoire »), choix de la méthode sous forme de cartes avec icône, QR code centré et clé lisible, champ du code et bouton « Activer » sur une ligne, codes de secours en grille, étape cochée en vert une fois faite, « Continuer » mis en avant quand tout est fait. Mise en page adaptée aux petits écrans.
- Choix de la méthode dans le profil : même icône par méthode.

## [7.2.0] - 2026-10-15

### Ajouté
- **Code par e-mail** : deuxième méthode de double authentification, au choix du compte à côté de l'application. Code à 6 chiffres envoyé avec `wp_mail`, valable 10 minutes, enregistré haché ; à la connexion, 3 envois au plus (30 secondes entre deux) et seul le dernier code est valable. Le code part toujours à l'adresse vérifiée à la mise en place, même si l'e-mail du compte change ensuite. Si l'envoi échoue, la page du code le dit et propose les codes de secours.
- Réglages « Code par e-mail » (activé par défaut) et « Application pour les rôles obligatoires » : un compte dont l'e-mail n'est plus permis est invité à choisir une autre méthode à sa prochaine connexion.
- **Écran « Sécurisez votre compte »** (`functions/security-welcome.php`, `wp-login.php?action=haptic_secure`) : juste après la connexion qui suit l'activation, la mise en place en quelques secondes (choix de la méthode, QR code ou code reçu, codes de secours), dans le style de la page de connexion, puis la page demandée. « Plus tard » le repousse d'une semaine ; un rôle obligatoire ne peut que la mettre en place, et son administration le ramène sur cet écran. Proposé aux comptes qui peuvent écrire des contenus. Optimizr Pro 1.5.0 y ajoute la passkey.
- Changement de méthode depuis le profil (l'actuelle reste valable jusqu'à l'activation de la nouvelle).
- Points d'extension : filtres `haptic_sec_welcome_user` et `haptic_sec_welcome_steps`, actions `haptic_sec_welcome_enqueue` et `haptic_sec_welcome_content`, fonction `haptic_sec_recent_auth()` et requête `haptic_sec_confirm` (session récente ou confirmée).
- Journal : activation et changement de méthode.

### Sécurité
- Nouveaux codes de secours : un code est désormais demandé. Avant, une session volée suffisait à en générer, puis à désactiver la double authentification avec l'un d'eux.
- Codes faux : 5 au plus par quart d'heure et par compte, toutes saisies confondues (connexion et profil), même sans la limitation des tentatives. Avant, se reconnecter avec le mot de passe redonnait 5 essais à chaque fois.
- Codes par e-mail : 10 envois au plus par heure et par compte, pour qu'un mot de passe connu ne permette pas d'inonder la boîte mail.
- Un administrateur ne peut plus réinitialiser sa propre double authentification sans code (la réinitialisation reste possible pour les autres comptes).
- Mot de passe d'application d'un compte protégé : création possible seulement dans les 10 minutes qui suivent la connexion (ou une confirmation), depuis le profil comme depuis l'écran « Autoriser l'application », pour qu'une session volée ne permette pas d'obtenir un accès à l'API sans code.

### Modifié
- Compte d'un rôle obligatoire sans double authentification : l'administration redirige vers l'écran « Sécurisez votre compte » (et non plus vers le profil), avec retour à la page demandée.

## [7.1.0] - 2026-10-14

### Ajouté
- **Double authentification** (onglet Sécurité, carte « Double authentification ») : après le mot de passe, un code à 6 chiffres donné par une application d'authentification (Google Authenticator, Microsoft Authenticator, 1Password, Bitwarden…). Codes TOTP (RFC 6238) calculés par le plugin, sans service externe ; le QR code de mise en place est dessiné dans le navigateur par la bibliothèque qrcode-generator (MIT), fournie dans `assets/qrcode-generator/`.
- Mise en place depuis le profil de chaque compte (`functions/security-2fa-profile.php`, `js/optimizr-2fa.js`) : QR code ou clé à saisir, vérification d'un premier code, 10 codes de secours à usage unique (affichés une fois, enregistrés hachés, régénérables). Désactivation avec un code ; réinitialisation par un administrateur depuis le profil d'un autre compte (téléphone perdu).
- Réglage « Obligatoire pour » : les rôles choisis doivent la mettre en place ; en attendant, leur administration se limite à leur profil.
- Page de saisie du code sur l'adresse de connexion (personnalisée ou `wp-login.php`), quel que soit le formulaire de connexion utilisé. Le jeton de la connexion en attente est dans un cookie, jamais dans l'adresse ; les sessions ouvertes par le mot de passe sont annulées tant que le code n'est pas validé. Un code n'est jamais accepté deux fois, 5 codes faux renvoient au mot de passe, et chaque code faux compte dans la limitation des tentatives.
- XML-RPC avec le mot de passe d'un compte protégé : refusé (les mots de passe d'application restent acceptés).
- Constante de secours `OPTIMIZR_DISABLE_2FA` (wp-config.php) pour se connecter avec le seul mot de passe.
- Journal : trop de codes faux, désactivation, réinitialisation. Bilan : « Double authentification ».
- Points d'extension : action `haptic_sec_login` (connexion terminée, après le code s'il y en a un), filtres `haptic_sec_two_factor_bypass` (connexion qui vaut déjà deux facteurs, comme une passkey d'Optimizr Pro 1.4.0) et `haptic_sec_log_labels` (libellés des évènements du journal).

### Modifié
- L'alerte de connexion d'un administrateur et la remise à zéro du compteur d'échecs ont lieu une fois la connexion terminée (action `haptic_sec_login`) : après le code de double authentification pour un compte protégé, et non plus dès le mot de passe.
- Suppression du plugin avec ses réglages : la double authentification des comptes (`haptic_2fa*`) et les passkeys d'Optimizr Pro (`haptic_passkeys`, `haptic_passkey_handle`) sont aussi effacées.

## [7.0.0] - 2026-10-14

### Retiré
- **Module Types de contenu** (type « Évènements » prêt à l'emploi et types personnalisés créés depuis l'administration) : il passe dans Optimizr Pro 1.3.0, qui n'a plus besoin d'ACF Pro pour les champs des évènements. Optimizr ne contient plus `functions/cpts.php` ni ses fonctions `haptic_*` (enregistrement des types, réglages, champs ACF).
- ACF Pro n'est plus mentionné dans les prérequis.

### Modifié
- Les types de contenu déjà créés sont conservés (options `haptic_custom_cpts` et `haptic_options_settings`, état activé ou non du module `cpts`), ainsi que leurs contenus : Optimizr Pro 1.3.0 les reprend tels quels, avec les mêmes identifiants et adresses. Sans Optimizr Pro, ces types ne sont plus enregistrés et leurs contenus ne sont plus accessibles, sans être effacés.
- Version minimale d'Optimizr Pro (`HAPTIC_OPTIMIZR_PRO_MIN_VERSION`) portée à 1.3.0 : un Optimizr Pro plus ancien affiche un avertissement demandant sa mise à jour. La mise en pause des redirections reste limitée à Optimizr Pro antérieur à 1.2.0.
- Onglet Contenu : il ne contient plus que le module Images à la une, et Optimizr Pro y ajoute les types de contenu. La liste des fonctionnalités Pro du tableau de bord mentionne les types de contenu.

## [6.0.1] - 2026-10-13

### Retiré
- `haptic_admin-page.php` et sa fonction `haptic_options_admin_init()` : les actions `haptic_before_admin_init`, `haptic_add_options_tabs` et `haptic_after_admin_init`, déclenchées sur `admin_init`, ne sont plus émises. Aucun code d'Optimizr ni d'Optimizr Pro ne s'y branchait ; les onglets s'ajoutent par le filtre `haptic_admin_tabs`.

## [6.0.0] - 2026-10-13

### Retiré
- **Mises à jour depuis GitHub** : Plugin Update Checker (`assets/plugin-update-checker/`) et `functions/updates.php` sont supprimés. La version GitHub ne lit plus la branche `stable` et ne contacte plus `cdn.alexandrevergnaud.fr/opti/token.php` pour obtenir un jeton. Les mises à jour viennent de WordPress.org, y compris pour les sites installés depuis GitHub (dossier `optimizr`), une fois le plugin publié sous ce slug ; d'ici là, ils se mettent à jour à la main.
- Constante `OPTIMIZR_GITHUB_TOKEN` et fonctions `haptic_initialize_updater()`, `haptic_update_channel()` et `haptic_get_github_token()`.

### Modifié
- À la mise à jour, le jeton GitHub mis en cache et l'état enregistré par Plugin Update Checker (d'Optimizr et d'Optimizr Pro) sont effacés.
- `bin/build-wporg.sh` ne s'arrête plus en silence quand aucun fichier ne contient de ligne `build:github-only` (cas depuis ce retrait).

## [5.0.1] - 2026-10-12

### Corrigé
- Erreurs de Plugin Check sur la version WordPress.org : `readme.txt` indique « Tested up to: 7.1 » (la version actuelle de WordPress), et le zip construit par `bin/build-wporg.sh` ne contient plus le dossier `.github` de Tarteaucitron. Le script échoue désormais s'il reste un fichier caché dans le zip.
- Avertissements de Plugin Check : paramètres d'URL `tab` et `step` passés par `wp_unslash()` et `sanitize_key()`, et justification en commentaire (`phpcs:ignore`) des cas voulus : requêtes SQL ponctuelles sur les options et tables du plugin (export, migration, désinstallation, nettoyage des métadonnées SEO), paramètres d'URL seulement lus pour l'affichage, fichier d'import, chargement des traductions fournies. Aucun changement de comportement.

## [5.0.0] - 2026-10-12

### Retiré
- **Module Redirections** (redirections et journal des pages introuvables) : il passe dans Optimizr Pro 1.2.0, sans la limite de 5 redirections. Optimizr ne contient plus ni onglet Redirections ni redirection appliquée aux visiteurs.
- Points d'extension `haptic_redirects_*` (limite, recherche, validation, textes et contenu de l'onglet) et fonctions `haptic_redirects_*`, désormais internes à Optimizr Pro.

### Modifié
- Les redirections et le journal des 404 déjà enregistrés sont conservés (tables `{prefix}optimizr_redirects` et `{prefix}optimizr_404`, réglage du journal) : Optimizr Pro 1.2.0 les reprend tels quels, et l'état activé ou non du module est gardé. La suppression d'Optimizr les efface toujours selon les choix de l'onglet Outils.
- Optimizr Pro antérieur à 1.2.0 : ses compléments de redirection sont mis en pause (ils s'appuyaient sur le module retiré) et un avertissement demande sa mise à jour.
- Le comportement du formulaire de redirection (type 410 sans destination) passe dans le script d'Optimizr Pro.

## [4.0.4] - 2026-10-06

### Retiré
- Choix du canal de mise à jour (Stable, Beta, Développement) dans la carte « Mises à jour » du tableau de bord. Tous les sites suivent désormais la branche `stable` ; à la mise à jour, le canal enregistré est supprimé. Un site qui suivait Beta ou Développement ne reçoit plus que les versions publiées sur `stable`. Optimizr Pro suit le même canal.

### Ajouté
- En-tête `Plugin URI` : la page Extensions affiche un lien vers le site d'Optimizr (https://optimizr.hapticstudio.fr/).

## [4.0.3] - 2026-10-06

### Modifié
- Le lien « En savoir plus sur Optimizr Pro » du tableau de bord mène à la page des offres du site d'Optimizr (optimizr.hapticstudio.fr/tarifs/), où Optimizr Pro s'achète avec sa licence.

## [4.0.2] - 2026-10-06

### Modifié
- Logo Optimizr dans l'en-tête de la page du plugin, dans l'assistant de configuration et comme icône du menu d'administration (à la place du « O » et de l'icône générique). L'icône du menu prend la couleur du jeu de couleurs de l'administration.

### Ajouté
- Dossier `.wordpress-org/` : icônes et bannières de la fiche WordPress.org (non incluses dans le plugin).

## [4.0.1] - 2026-10-06

### Retiré
- Boutons de mise à jour d'Optimizr : « Vérifier les mises à jour » et « Mettre à jour » en haut de la page du plugin, et le lien « Vérifier les mises à jour » de la page Extensions. WordPress continue de détecter les nouvelles versions et les propose dans **Extensions** et **Tableau de bord › Mises à jour**. Le choix du canal reste dans la carte « Mises à jour ».

## [4.0.0] - 2026-10-05

### Modifié (incompatible)
- Optimizr devient la version gratuite. Les fonctionnalités avancées passent dans l'extension séparée **Optimizr Pro** (dépôt `Corteo/Optimizr-pro`), qui nécessite Optimizr 4.0.0 et reprend les réglages existants sans migration. Sur un site mis à jour sans Optimizr Pro, ces fonctionnalités s'arrêtent mais leurs réglages restent en base : installer Optimizr Pro les rétablit tels quels.
- Cookies & RGPD : services limités à Google Analytics 4 et Google Tag Manager ; les autres services et les couleurs du bandeau passent dans Optimizr Pro (couleurs par défaut sans Pro).
- SEO : balises titre, description et OpenGraph et metabox de l'éditeur. Sitemap XML, plan du site, robots.txt, options d'indexation, codes de vérification, IndexNow et données structurées passent dans Optimizr Pro ; à la mise à jour sans Pro, le fichier sitemap.xml devenu obsolète est supprimé.
- Redirections : journal des pages introuvables et 5 redirections au plus. Les redirections déjà enregistrées au-delà continuent de fonctionner, mais aucune ne peut être ajoutée. Jokers, import/export CSV, redirection automatique des contenus déplacés et liens cassés passent dans Optimizr Pro.
- Sécurité : adresse de connexion, limitation des tentatives, messages neutres et alerte de connexion. Discrétion, fonctions inutilisées, en-têtes de sécurité et bilan passent dans Optimizr Pro.

### Retiré
- Modules SEO local, Pages spéciales (page 404, mode maintenance) et Assistant IA, désormais dans Optimizr Pro. Un site en maintenance rouvre à la mise à jour tant qu'Optimizr Pro n'est pas installé.

### Ajouté
- Points d'extension pour Optimizr Pro et toute autre extension : action `haptic_loaded`, filtres et actions des modules, onglets, cookies, metabox SEO, redirections, sécurité et assistant de configuration (liste dans le README).
- Tableau de bord : carte de présentation d'Optimizr Pro quand il n'est pas installé.

## [3.0.0] - 2026-10-05

### Modifié (incompatible)
- Préfixe `hpt_` remplacé par `haptic_` partout (fonctions, options, métadonnées, hooks, actions AJAX, nonces, tâches planifiées, constantes `HAPTIC_*`, classes CSS `haptic-*`), comme le demande WordPress.org (préfixe d'au moins 4 caractères). Les anciennes fonctions `haptic_GPT_*` suivent la même règle. Le code personnalisé qui utilise un filtre ou une action `hpt_*` doit être renommé. Les actions `before_hpt_options_*` et `after_hpt_options_*` deviennent `haptic_before_*` et `haptic_after_*`, `add_hpt_options_tabs` devient `haptic_add_options_tabs`. Le fichier principal `hpt_options.php` devient `optimizr.php` : sur les sites mis à jour, WordPress désactive le plugin, qu'il faut réactiver (réglages conservés). Les sites en 2.x ne voient pas cette mise à jour dans leur outil de mise à jour (il lit `hpt_options.php` sur GitHub) : elle s'installe manuellement.
- Migration automatique au premier chargement après la mise à jour : réglages, SEO des contenus, adresses IP connues des comptes et tâches planifiées passent sous le nouveau nom, sans rien perdre. Un export de réglages fait en 2.x s'importe toujours. Les anciennes adresses de la page d'options (`page=hpt-options`) redirigent vers la nouvelle.
- Plugin traduisible : textes sources en anglais (domaine `optimizr`), traduction française fournie dans `languages/` (PHP et scripts). Un site en français s'affiche comme avant ; un site dans une autre langue est en anglais. Les invites envoyées à l'IA suivent la langue de l'utilisateur.

### Retiré
- Module « Outils développeur » : mode debug, journal de debug (`wp-content/uploads/optimizr-logs/`, supprimé à la mise à jour), alerte des erreurs PHP et fonction `vd()`.

### Sécurité
- Toutes les sorties HTML sont échappées au moment de l'affichage (icônes et interrupteurs filtrés par `wp_kses()` avec la liste `haptic_kses_ui()`, contenu de la page de maintenance par `wp_kses_post()`…), comme l'exige la vérification Plugin Check de WordPress.org.
- Requêtes SQL préparées avec `$wpdb->prepare()`, noms de table compris (`%i`), y compris le traitement en masse de l'IA et la liste paginée des redirections.
- Données reçues (formulaires, adresse demandée, adresses IP des en-têtes) nettoyées et débarrassées des barres obliques ajoutées par WordPress avant usage. Les actions de l'onglet Redirections vérifient leur nonce directement.

### Modifié
- Bandeau cookies : la configuration de Tarteaucitron et les services sont ajoutés par `wp_add_inline_script()` juste après la librairie, et les couleurs par `wp_add_inline_style()`, au lieu de balises imprimées à la main dans le footer. Le comportement du bandeau ne change pas.
- Autres scripts en ligne (metabox SEO, types de contenu, assistant) imprimés avec `wp_print_inline_script_tag()` ; style du rappel de maintenance de la barre d'administration ajouté par `wp_add_inline_style()`.
- Fichiers (sitemap, robots.txt, clé IndexNow) supprimés et déplacés par l'API Filesystem de WordPress (`wp_delete_file()`, `haptic_filesystem()`) ; export et import CSV des redirections sans accès fichier direct.
- WordPress 6.2 minimum (marqueur `%i` de `$wpdb->prepare()`).

## [2.5.0] - 2026-10-05

### Ajouté
- Préparation de la publication sur le répertoire WordPress.org : `readme.txt` au format WordPress.org (en anglais, services externes déclarés : OpenAI, Anthropic, Google Gemini, IndexNow, services du bandeau cookies, vérification des liens) et script `bin/build-wporg.sh` qui construit une version sans le système de mise à jour GitHub, interdit sur le répertoire.

### Modifié
- En-tête du plugin : auteur « Haptic », licence « GPLv2 or later », versions minimales de WordPress (6.1) et de PHP (7.4) déclarées, Plugin URI retirée (elle doublait l'Author URI).
- Le bouton « Vérifier les mises à jour » et le choix du canal sont fournis par `functions/updates.php` (script dans `js/optimizr-updates.js`). Rien ne change sur les sites installés depuis GitHub ; dans la version WordPress.org, la carte « Mises à jour » renvoie vers les mises à jour de WordPress.
- Mode développeur : les fenêtres de `vd()` n'utilisent plus Bootstrap, qui était chargé depuis un CDN externe.

## [2.4.1] - 2026-10-04

### Sécurité
- Clés API de l'assistant IA : elles ne figurent plus dans le code HTML de l'onglet IA. Le champ reste vide (seuls les 4 derniers caractères sont rappelés) : le laisser vide conserve la clé, une case permet de la supprimer.
- Assistant IA : les générations facturées (description SEO, ALT, ALT automatique à l'import) sont réservées aux rôles qui peuvent publier (auteurs, éditeurs, administrateurs), modifiable par le filtre `hpt_ai_capability`. Les contributeurs ne voient plus les boutons.
- Liens cassés : les adresses externes sont vérifiées avec les requêtes « sûres » de WordPress ; les liens vers le réseau local ou un port inhabituel sont signalés sans être appelés.
- Journal de debug : déplacé du dossier du plugin, lisible publiquement, vers `wp-content/uploads/optimizr-logs/` (accès refusé par .htaccess, nom de fichier non devinable). L'ancien fichier est supprimé à la mise à jour.
- Journal des 404 : l'adresse est enregistrée sans sa requête (« ?… »), qui pouvait contenir des données personnelles ; les entrées existantes avec requête sont supprimées à la mise à jour.
- Export CSV des redirections : les cellules qui commencent par = + - @ sont neutralisées pour ne pas devenir des formules dans un tableur (l'import retire ce préfixe).
- Mode maintenance : l'API REST est fermée aux visiteurs, comme le site.
- Mode debug et mode développeur ne sont plus exportés ni importés : un site client n'hérite plus du mode debug d'un site de développement.

### Ajouté
- Sécurité : réglage « Proxys de confiance » (et option Cloudflare) pour les sites derrière un CDN ou un répartiteur de charge. La limitation des connexions lit alors l'adresse réelle du visiteur au lieu de verrouiller tout le monde ensemble. Sans réglage, rien ne change.
- SEO : bouton « Supprimer le fichier » quand un robots.txt physique masque le réglage.

### Modifié
- ALT automatique à l'import : la génération se fait en arrière-plan quelques secondes après l'import, au lieu de bloquer le téléversement. Elle est ignorée pendant les imports WordPress et sans clé API.
- Types de contenu personnalisés : l'identifiant d'un type est fixé à sa création. Le renommer ne change plus son adresse et ne masque plus ses contenus. Un identifiant trop long (plus de 20 caractères) ou réservé par WordPress est refusé avec un message.
- Redirections : un changement d'adresse d'une page parente crée aussi les redirections de ses pages enfants.
- Le robots.txt écrit par le bouton de l'onglet SEO est supprimé à la désactivation et à la suppression du plugin, s'il n'a pas été modifié depuis.
- Multisite : chaque site sert son propre sitemap (auparavant un fichier unique à la racine, commun à tout le réseau).
- Cookies : le service Google Maps ne demande plus que la clé API ; le lien vers la politique de confidentialité reprend la page définie dans WordPress.

### Performances
- Redirections : la liste des jokers est gardée en cache, au lieu d'une recherche dans toute la table à chaque page vue.
- SEO : les variables des motifs (titre, description, résumé…) sont calculées une fois par contenu et seulement si le motif les utilise.
- Onglet SEO : les tests d'accès au robots.txt et au sitemap sont gardés 5 minutes au lieu d'appeler le site à chaque affichage.
- Onglet IA : les estimations de coût sont gardées en cache.
- Liens cassés : chaque requête de l'analyse reste sous la durée maximale d'exécution de PHP.

### Corrigé
- Sitemap : sans fichier sitemap.xml (racine non accessible en écriture), chaque visite de /sitemap.xml relançait une génération complète et ajoutait une ligne à l'historique. Il est désormais servi depuis un cache. /sitemap.xml répond directement au lieu d'être redirigé vers /sitemap.xml/.
- Robots.txt : l'échec d'écriture du fichier est signalé au lieu d'afficher un succès.
- Traitement IA en masse : au-delà de 1 000 éléments en échec, les mêmes éléments étaient retraités (et facturés) en boucle.
- Journal de sécurité : les entrées de plus de 30 jours sont supprimées même sans nouvel évènement.
- Pages de médias redirigées : la redirection fonctionne aussi quand les fichiers sont sur un CDN.
- Données structurées Article : plus de lien vers la page auteur quand le module Sécurité la masque.
- Metabox SEO : le bouton IA se réactive après une erreur réseau, et l'aperçu n'affiche plus d'image cassée quand le champ image est vidé.
- Éditeur de blocs : le script de la metabox SEO n'est plus chargé deux fois.
- Le journal de debug est aussi écrit pendant les tâches planifiées et WP-CLI ; le gestionnaire d'erreurs du mode debug n'écrase plus celui des autres extensions.
- Import des réglages : les valeurs des modules désactivés sont nettoyées à l'activation du module.
- La notice « activé avec succès », jamais affichée, est retirée.
- La suppression du plugin depuis la liste des extensions provoquait une erreur fatale (depuis la 2.4.0) : les fichiers restaient en place et les choix de nettoyage n'étaient pas appliqués.
- Données structurées (JSON-LD) : un titre ou un résumé contenant « </script> » sous forme d'entités HTML pouvait injecter du code dans les pages publiques. Les chevrons sont désormais échappés.
- Redirections : un joker dont la destination fait partie des adresses redirigées (« /blog/* » vers « /blog/nouveau/* », ou « /* ») est refusé au lieu de créer une boucle infinie.
- Types de contenu personnalisés : les adresses d'un type ajouté ou renommé fonctionnent tout de suite, sans réenregistrer les permaliens.
- Premier enregistrement du tableau de bord ou de l'assistant : désactiver le module SEO supprime bien le sitemap généré, et activer Redirections crée bien ses tables.
- IndexNow : le fichier de clé est republié à la réactivation du plugin (la désactivation le supprime).
- SEO local : les barres obliques inverses saisies dans les champs ne disparaissent plus à l'enregistrement.
- Bandeau cookies : le numéro de version de Tarteaucitron transmis au navigateur correspond à la librairie embarquée (1.21.0), pour que le cache soit renouvelé.

## [2.4.0] - 2026-10-03

Version finale regroupant les versions 2.4.0-beta.1 à 2.4.0-beta.3.

### Ajouté
- Assistant de configuration en plein écran, en plusieurs étapes, avec illustrations animées sur la sécurité, la performance et l'optimisation. Il fait renseigner les vrais réglages : adresse de connexion, verrouillage et liste blanche d'IP, nom du site, motifs SEO et codes de vérification, établissement (SEO local), page 404, identifiants Analytics / Tag Manager / Clarity / Pixel Meta, fournisseur, modèle et contexte de l'assistant IA. Il s'ouvre à la première activation, puis depuis le menu Optimizr › Assistant ; le tableau de bord propose de le lancer tant qu'il n'a été ni terminé ni écarté.

### Corrigé
- Les actions d'activation et de désactivation du plugin ne s'exécutaient jamais. La désactivation supprime de nouveau le sitemap généré, le fichier de clé IndexNow et la règle .htaccess du module Sécurité.
- Sur mobile, les boutons de l'en-tête de la page d'options restent dans l'écran au lieu de déborder.

## [2.4.0-beta.3] - 2026-10-03

### Corrigé
- Sur mobile, le bandeau « Configurez l'essentiel » du tableau de bord n'est plus à l'étroit : le texte occupe toute la largeur et le bouton « Lancer l'assistant » passe en dessous.
- Sur mobile, les boutons de l'en-tête (« Assistant de configuration », « Vérifier les mises à jour ») restent dans l'écran au lieu de déborder.

## [2.4.0-beta.2] - 2026-10-03

### Modifié
- L'assistant de configuration fait renseigner les réglages au lieu de seulement activer des fonctions :
  - **Sécurité :** adresse de connexion personnalisée (avec proposition automatique, contrôle et rappel de la nouvelle adresse à la fin), nombre d'échecs et durée du verrouillage, adresses IP jamais verrouillées (bouton « Ajouter mon adresse »).
  - **Référencement :** nom et slogan du site, motifs du titre et de la description avec insertion des variables, codes de vérification Google Search Console et Bing.
  - **Établissement** (nouvelle étape, module SEO local) : activité, nom, adresse, téléphone et email publiés pour Google.
  - **Page 404** (nouvelle étape, module Pages spéciales) : page affichée et suggestions de contenus.
  - **Cookies & RGPD :** identifiants Microsoft Clarity et Pixel Meta en plus de Google Analytics et Tag Manager.
  - **Assistant IA :** choix du modèle et description de l'activité.
- Une étape ne se valide que si ses champs sont corrects (adresse de connexion, email, code pays).
- Orthographe « Beta » au lieu de « Bêta » (canal de mise à jour, carte « Mises à jour »).

## [2.4.0-beta.1] - 2026-10-03

### Ajouté
- Assistant de configuration en plein écran, en plusieurs étapes : choix des modules, protections de sécurité recommandées, référencement (balises, données structurées, contenus du sitemap), bandeau de cookies et identifiants Google Analytics / Tag Manager, fournisseur et clé de l'assistant IA, puis récapitulatif avant application. Illustrations animées sur la sécurité, la performance et l'optimisation (animations coupées si le système demande moins de mouvement). Il s'ouvre à la première activation du plugin, puis à la demande depuis le menu Optimizr › Assistant, le bouton « Assistant de configuration » de la page d'options ou la liste des extensions. Tant qu'il n'a été ni terminé ni écarté, le tableau de bord propose de le lancer.

### Corrigé
- Les actions d'activation et de désactivation du plugin ne s'exécutaient jamais (chemin du fichier principal mal résolu). La désactivation supprime de nouveau le sitemap généré, le fichier de clé IndexNow et la règle .htaccess du module Sécurité.

## [2.3.2] - 2026-10-03

### Modifié
- Orthographe « Beta » au lieu de « Bêta » (canal de mise à jour, carte « Mises à jour »).

## [2.3.1] - 2026-10-03

### Modifié
- Version de test du canal Développement : aucune modification fonctionnelle, sert à vérifier l'installation directe par le lien « Mettre à jour » ajouté en 2.3.0.

## [2.3.0] - 2026-10-03

### Ajouté
- Le lien « Mettre à jour » qui suit « Vérifier les mises à jour » installe directement la nouvelle version, sans passer par la page des mises à jour de WordPress. La page se recharge ensuite, ce qui exécute les migrations de la base prévues par la nouvelle version. Si WordPress n'a pas accès aux fichiers du site (accès FTP requis), le message l'indique.

## [2.2.1] - 2026-10-03

### Modifié
- Version de test du canal Développement : aucune modification fonctionnelle, sert à vérifier qu'un site réglé sur ce canal reçoit bien la mise à jour depuis `main`.

## [2.2.0] - 2026-10-03

### Ajouté
- Choix du canal de mise à jour dans le tableau de bord (carte « Mises à jour ») : **Stable** (par défaut), **Beta**, qui propose aussi les versions de test, ou **Développement**, qui suit la branche `main` pour tester une version avant de la publier. Réservé à qui peut installer les extensions ; sur un multisite, le canal du site principal vaut pour tout le réseau. Le canal n'est pas exporté avec les réglages.

## [2.1.1] - 2026-10-03

### Corrigé
- Bouton « Vérifier les mises à jour » : il annonçait toujours « Optimizr est à jour », même quand une nouvelle version était disponible. Il affiche maintenant la version proposée avec un lien vers la page des mises à jour, et l'erreur réelle si GitHub ne répond pas ou refuse l'accès.

## [2.1.0] - 2026-10-03

### Ajouté
- Suppression du plugin : un fichier `uninstall.php` efface les tâches planifiées, les caches (dont celui de l'outil de mise à jour) et les fichiers générés (sitemap, clé IndexNow, règle `.htaccess`). Réglages, redirections et SEO des contenus, et journaux ne sont effacés que si on l'a demandé ; par défaut, tout est conservé. Multisite pris en charge.
- La question est posée au clic sur « Désactiver » dans la liste des extensions (un plugin désactivé n'exécute plus de code), et les choix restent modifiables dans l'onglet **Outils**.

### Corrigé
- Onglet Outils : les cases à cocher s'affichaient au-dessus de leur texte.

## [2.0.0] - 2026-10-02

Première version finale de la 2.0 : nouvelle interface, cinq nouveaux modules et de nombreuses corrections. Une migration s'exécute automatiquement à la mise à jour ; aucun réglage existant n'est perdu. Le détail se trouve dans les versions de test ci-dessous (2.0.0-beta.1 à 2.0.0-beta.13).

**Mise à jour depuis la 1.5 :** la 1.5 ne détecte pas les mises à jour (adresse du dépôt mal formée). Installez la 2.0 une fois à la main (Extensions › Ajouter › Téléverser, « Remplacer la version installée ») ; les mises à jour suivantes seront automatiques.

### Ajouté
- Nouvelle interface d'administration : menu **Optimizr**, tableau de bord avec activation des modules et état du site, un onglet par module, barre d'enregistrement, onglets défilants.
- Module **Redirections & liens** : redirections 301/302/307/410 avec jokers et import/export CSV, redirection automatique des contenus déplacés, journal des pages introuvables, analyse des liens cassés.
- Module **SEO local** : fiche de l'établissement en données structurées LocalBusiness, horaires, liens d'avis Google et d'itinéraire, shortcodes de coordonnées.
- Module **Pages spéciales** : page 404 rédigée dans l'éditeur avec suggestions de contenus, mode maintenance (503) avec réouverture automatique.
- Module **Sécurité** : adresse de connexion personnalisée, limitation des tentatives de connexion, masquage de la version de WordPress et des comptes, désactivation de XML-RPC et de l'éditeur de fichiers, en-têtes de sécurité, bilan et journal.
- Onglet **Outils** : export et import des réglages entre sites.
- SEO : aperçus Google et réseaux sociaux en direct, éditeur de motifs au clavier et par glisser-déposer, balises OpenGraph complètes, sitemap régénéré en arrière-plan et découpé au-delà de 50 000 URL, shortcode `[optimizr_plan_du_site]`, options d'indexation, vérification Google/Bing, IndexNow, données structurées schema.org.
- Assistant IA : trois fournisseurs (OpenAI, Claude, Gemini), traitement en masse des balises ALT et des meta descriptions, estimation des coûts et consommation réelle.

### Modifié
- Chaque onglet enregistre ses propres réglages ; les réglages « Balises meta » et « OpenGraph » sont désormais respectés.
- Le motif « Titre » s'applique à la balise `<title>` ; les balises SEO du socle de thème Haptic sont remplacées, sans doublon.
- Un seul sitemap publié (celui de WordPress est désactivé quand le module SEO est actif) ; pages WooCommerce privées, contenus « ne pas indexer » et protégés exclus.

### Supprimé
- FontAwesome et Bootstrap ne sont plus inclus ni chargés par le plugin.
- Fichier statique `sitemap.html` (remplacé par le shortcode).
- Anciens modèles d'IA (GPT-4, GPT-3.5, GPT-4 Turbo…).

### Corrigé
- Les mises à jour du plugin n'étaient jamais détectées.
- Les motifs SEO n'étaient jamais enregistrés ; balises meta et OpenGraph en double sur les thèmes Haptic.
- Erreur JavaScript sur tout le site quand le bandeau cookies était désactivé ; Google reCAPTCHA ne se chargeait jamais.
- Contenu du robots.txt écrasé à chaque affichage.

### Sécurité
- Nonces et contrôle des droits sur toutes les actions d'administration et AJAX.
- Clés API jamais exportées par défaut ; journal du sitemap retiré de l'espace public.

## [2.0.0-beta.13] - 2026-10-02

### Modifié
- Barre d'onglets : quand la largeur manque, des flèches et un fondu signalent les onglets masqués ; défilement à la molette, onglet courant ramené à l'écran au chargement.

## [2.0.0-beta.12] - 2026-10-02

### Ajouté
- Module **Pages spéciales** :
  - page 404 rédigée dans l'éditeur, affichée dans le gabarit du thème avec le code 404, suggestions de contenus proches de l'adresse demandée et champ de recherche (shortcode `[optimizr_suggestions]`) ;
  - mode maintenance : code 503 et Retry-After, page autonome ou `maintenance.php` du thème, réouverture automatique à une date, accès normal pour les personnes connectées qui peuvent modifier le contenu, rappel dans la barre d'administration ;
  - pages choisies exclues du sitemap, non indexées et signalées dans la liste des pages.
- Toutes les pages 404 sont marquées noindex.
- Les réglages de ce module ne font pas partie de l'export : un import ne peut pas fermer un site.

## [2.0.0-beta.11] - 2026-10-02

### Ajouté
- Module **Redirections & liens** :
  - redirections 301, 302, 307 et 410 avec jokers, compteur de visites, recherche, import/export CSV ;
  - redirection automatique des contenus publiés dont l'adresse change (chaînes raccourcies, boucles supprimées) ;
  - journal des pages introuvables (sans adresse IP, 2 000 entrées au plus) avec création de redirection en un clic ;
  - analyse des liens et images cassés dans les contenus publiés.
- Module **SEO local** : fiche de l'établissement en données structurées LocalBusiness (horaires, coordonnées GPS, profils), liens d'avis Google et d'itinéraire, shortcodes de coordonnées et d'horaires, reprise des coordonnées du thème.
- SEO, options avancées (désactivées par défaut) : noindex des recherches, archives par date et étiquettes ; redirection des pages de médias ; codes de vérification Google et Bing ; IndexNow ; données structurées schema.org (WebSite, Organization, BreadcrumbList, Article, Event).

### Modifié
- L'option « ne pas indexer » d'un contenu passe par le filtre `wp_robots` : une seule balise meta robots par page.

## [2.0.0-beta.10] - 2026-10-01

### Ajouté
- Module **Sécurité** (onglet dédié, toutes les protections désactivées par défaut) :
  - adresse de connexion personnalisée, avec email de rappel à chaque changement, prise en charge des permaliens simples, blocage des raccourcis /login et /admin qui la révéleraient, et constante de secours `OPTIMIZR_DISABLE_CUSTOM_LOGIN` ;
  - limitation des tentatives de connexion par adresse IP (seuil, durée, liste blanche), messages d'erreur neutres, alerte email lors d'une connexion administrateur depuis une nouvelle adresse IP ;
  - version de WordPress masquée, blocage de l'énumération des comptes (`?author=`, API REST, oEmbed, sitemap natif) et des pages auteur ;
  - désactivation de XML-RPC, des mots de passe d'application et de l'éditeur de fichiers ; blocage de l'exécution de PHP dans les médias (Apache) ;
  - en-têtes HTTP de sécurité et HSTS en option ;
  - bilan de sécurité (HTTPS, compte « admin », affichage des erreurs, version de PHP) et journal des verrouillages et alertes conservé 30 jours.
- L'adresse de connexion et le journal de sécurité ne sont jamais inclus dans l'export des réglages.

## [2.0.0-beta.9] - 2026-10-01

### Ajouté
- OpenAI : GPT-5.6 Luna (0,20 $ / 1,20 $), Terra et Sol, utilisés sans réflexion (`reasoning_effort: none`).
- Gemini : Gemini 3.8 Flash (0,75 $ / 3,75 $, puis 1,50 $ / 7,50 $ au 1er janvier 2027).
- Changements de prix déjà annoncés pris en compte automatiquement à leur date dans les estimations et la consommation.

### Modifié
- Gemini : modèle par défaut Gemini 3.5 Flash-Lite, recommandé par Google pour les nouveaux projets. Gemini 3.1 Flash-Lite indique sa date d'arrêt (7 mai 2027).
- Un modèle enregistré qui n'est plus proposé est remplacé par le modèle par défaut du fournisseur au lieu d'être envoyé tel quel ; la liste des modèles l'indique.

### Supprimé
- Gemini 2.5 Flash-Lite, désormais réservé par Google aux comptes qui l'utilisaient déjà (erreur « no longer available to new users »).
- GPT-5 Nano et GPT-5 Mini, arrêtés par OpenAI le 11 décembre 2026 (remplacés par GPT-5.6 Luna et Terra).

## [2.0.0-beta.8] - 2026-09-30

### Ajouté
- Assistant IA **multi-fournisseur** : OpenAI, Anthropic (Claude) et Google (Gemini), chacun avec sa propre clé et son propre modèle. Le changement de fournisseur conserve les réglages des autres.
- Nouveaux modèles, avec leurs tarifs relevés le 30 septembre 2026 :
  - OpenAI : GPT-5 Nano (0,05 $ / 0,40 $) et GPT-5 Mini (0,25 $ / 2,00 $) ;
  - Anthropic : Claude Haiku 4.5 (par défaut), Claude Sonnet 5.5 et Claude Opus 5.5 ;
  - Google : Gemini 2.5 Flash-Lite (par défaut, 0,10 $ / 0,40 $), Gemini 3.1 Flash-Lite et Gemini 3.5 Flash-Lite.
- Comparatif des coûts étendu aux trois fournisseurs, avec le décompte des images propre à chacun (vérifié sur les exemples chiffrés des documentations officielles) et une estimation de la réflexion des modèles qui en font.
- Claude Sonnet 5.5 et Opus 5.5 : repli automatique côté serveur si le modèle refuse une demande.

### Modifié
- Appels aux API regroupés dans `functions/ai-providers.php`, en requêtes HTTP directes, sans dépendance. Les refus des filtres de sécurité sont signalés comme éléments ignorés ; une clé invalide, un quota atteint ou un service surchargé arrêtent le traitement en masse.
- L'export des réglages exclut par défaut toutes les clés API, quel que soit le fournisseur.
- Filtre `hpt_ai_pricing` remplacé par `hpt_ai_providers`.

## [2.0.0-beta.7] - 2026-09-30

### Modifié
- Assistant IA : informations de coût plus discrètes. Seule la ligne « Coût estimé » reste visible dans le traitement en masse ; un bouton (?) ouvre le détail (tarifs, comparatif des modèles, consommation réelle). La carte « Coûts » et les prix dans la liste des modèles sont retirés.

## [2.0.0-beta.6] - 2026-09-30

### Ajouté
- Assistant IA : **estimation du coût** avant chaque traitement en masse, calculée sur les images (dimensions réelles, méthode de décompte propre à chaque modèle) et les contenus du site, aux tarifs OpenAI relevés le 30 septembre 2026.
- **Comparatif des modèles** : coût d'une balise ALT, d'une description et de ce qui reste à traiter, pour chaque modèle proposé.
- **Consommation réelle** mesurée à partir des réponses d'OpenAI, affichée pendant les traitements et cumulée par mois (12 derniers mois).
- Réglage « ALT automatique à l'import » pour désactiver la génération facturée à chaque image importée.
- Filtre `hpt_ai_pricing` pour mettre à jour les tarifs.

### Modifié
- Liste des modèles : GPT-4.1 Mini (recommandé, nouveau modèle par défaut), GPT-4.1 Nano, GPT-4.1, GPT-4o et GPT-4o Mini, avec leurs tarifs. Les anciens modèles (GPT-4, GPT-3.5, GPT-4 Turbo) ne sont plus proposés ; un site qui en utilise un le conserve jusqu'à ce qu'un autre soit choisi.
- Pour les balises ALT, un ancien modèle qui ne lit pas les images est remplacé par GPT-4.1 Mini au lieu de GPT-4o, cinq fois plus cher.
- L'ALT automatique à l'import est générée une fois les tailles d'image créées : une version allégée est envoyée plutôt que l'original.

## [2.0.0-beta.5] - 2026-09-30

### Ajouté
- Onglet **Outils** : export des réglages dans un fichier JSON et import sur un autre site. La clé API n'est incluse que sur demande ; l'adresse du site d'origine est remplacée par celle du site courant ; seules les options d'Optimizr sont acceptées, et les options internes (version, historique du sitemap) ne sont jamais transférées.
- Assistant IA : **traitement en masse** des balises ALT manquantes et des meta descriptions manquantes, élément par élément, avec barre de progression, journal et arrêt à tout moment. Une clé refusée, un quota atteint ou une connexion impossible arrête le traitement ; un élément en erreur est ignoré sans bloquer les suivants.
- Filtre `hpt_settings_internal_options`.

### Modifié
- Les images sont envoyées à OpenAI en pièce jointe plutôt que par leur adresse : la génération des balises ALT fonctionne aussi en local et sur les sites protégés.
- Les erreurs d'OpenAI (clé invalide, quota, format d'image…) sont affichées au lieu d'un résultat vide.
- Les meta descriptions générées sont limitées à 160 caractères, coupées sur un mot.

## [2.0.0-beta.4] - 2026-09-29

Une migration s'exécute automatiquement : elle régénère le sitemap avec les nouvelles règles, supprime l'ancien fichier `sitemap.html` et l'ancien journal public.

### Ajouté
- Shortcode `[optimizr_plan_du_site]` : plan du site pour les visiteurs, affiché avec le style du thème (remplace le fichier `sitemap.html`).
- La page d'accueil figure en tête du sitemap.
- Découpage automatique en plusieurs fichiers réunis par un index au-delà de 50 000 URL.
- Historique des 20 dernières générations dans l'onglet SEO, avec le nombre d'URL.
- Alerte dans l'onglet SEO et sur le tableau de bord si le sitemap ne peut pas être écrit.
- Filtres `hpt_sitemap_excluded_ids` et `hpt_sitemap_max_urls`.

### Modifié
- Régénération en arrière-plan une minute après une modification de contenu : l'enregistrement n'est plus ralenti et plusieurs modifications rapprochées ne donnent qu'une régénération.
- Contenus chargés par lots de 500 : consommation mémoire maîtrisée sur les gros sites.
- Le sitemap natif de WordPress (`wp-sitemap.xml`) est désactivé quand le module SEO est actif : un seul sitemap publié.
- Écriture atomique des fichiers : un fichier incomplet n'est jamais servi.

### Corrigé
- Les pages privées de WooCommerce (panier, commande, compte), les contenus « ne pas indexer » et les contenus protégés par mot de passe figuraient dans le sitemap.
- Un sitemap périmé restait en ligne après la désactivation du plugin ou du module SEO.

### Supprimé
- Fichier statique `sitemap.html`, qui chargeait Bootstrap depuis un CDN externe sans consentement des visiteurs.

### Sécurité
- Le journal des générations n'est plus un fichier lisible publiquement.

## [2.0.0-beta.3] - 2026-09-29

Une migration s'exécute automatiquement : elle supprime les titres, descriptions et images que l'ancienne metabox avait enregistrés sans qu'ils soient choisis. Les personnalisations réelles sont conservées.

### Ajouté
- Balises `og:locale`, `og:type`, `og:url`, `og:site_name` et `twitter:card`.
- Image de partage par défaut : image à la une, sinon celle de la page d'accueil, sinon l'icône du site.
- Filtre `hpt_seo_disable_theme_tags` pour conserver les balises du thème si besoin.

### Modifié
- Le motif « Titre » s'applique désormais à la balise `<title>` (celle que Google affiche), et plus seulement au titre de partage. Fonctionne avec les thèmes modernes (`title-tag`) comme avec ceux qui écrivent `<title>` eux-mêmes.
- Metabox « SEO & partage » : les champs sont vides par défaut et affichent en gris le résultat du motif. Seule une valeur saisie volontairement est enregistrée ; un champ vidé revient au motif.
- Quand le module SEO est actif, les balises produites par le socle de thème Haptic (`wdm_add_social_tags`) sont désactivées : une seule source, plus de balises en double.
- Les séparateurs orphelins sont retirés quand une variable est vide (« {resume} - {nom_site} » sans résumé donne « cobalt » et non « - cobalt »).

### Corrigé
- Le titre provisoire « Brouillon auto » apparaissait comme titre de partage sur des pages publiées.
- Les motifs ne s'appliquaient plus aux contenus déjà enregistrés une fois, la metabox ayant figé leurs valeurs.
- `og:title` et la meta description apparaissaient en double, avec des valeurs différentes, sur les thèmes Haptic.

## [2.0.0-beta.2] - 2026-09-29

### Ajouté
- Motifs SEO : glisser-déposer des variables depuis la liste, déplacement des variables déjà placées (y compris d'un champ à l'autre) avec un repère à l'endroit du dépôt.
- Motifs SEO : « { » ouvre la liste des variables, filtrable et utilisable au clavier (flèches, Entrée, Échap).
- Motifs SEO : le collage se fait en texte brut et les variables collées sont reconnues.

### Corrigé
- Impossible de taper du texte au clavier dans les champs Titre et Description des balises meta.
- Une variable n'était reconnue que si elle était entourée d'espaces.
- L'aperçu Google ne se mettait à jour qu'en quittant le champ ; il suit maintenant chaque frappe.

## [2.0.0-beta.1] - 2026-09-29

Version majeure : nouvelle interface et nouvelle organisation des réglages. Une migration s'exécute automatiquement à la mise à jour ; aucun réglage existant n'est perdu.

### Ajouté
- Nouvelle interface d'administration : menu **Optimizr** avec tableau de bord, un onglet par thème, réglages présentés en cartes, interrupteurs et barre d'enregistrement qui signale les modifications en attente.
- Tableau de bord avec activation des modules (Cookies & RGPD, SEO, Assistant IA, Types de contenu, Images à la une, Emails, Outils développeur) et bloc « État du site ».
- SEO : aperçu Google et aperçu de partage social mis à jour en direct, avec compteur de caractères ; insertion des variables d'un clic.
- Cookies : aperçu du bandeau en direct, contrôle du contraste des couleurs des boutons, recherche dans la liste des services.
- Constante `OPTIMIZR_GITHUB_TOKEN` pour fournir le token des mises à jour depuis `wp-config.php`.
- Points d'extension `hpt_modules`, `hpt_admin_tabs`, `hpt_admin_aside_{onglet}` et `hpt_site_health_checks`.

### Modifié
- Chaque onglet enregistre ses propres réglages : enregistrer un onglet ne modifie plus les options des autres.
- Les réglages « Balises meta » et « Balises OpenGraph » sont désormais pris en compte. Ils sont activés automatiquement lors de la migration pour conserver le comportement précédent.
- Couleurs par défaut des boutons du bandeau cookies plus contrastées (Accepter `#1e7f4f`, Refuser `#b3261e`, Personnaliser `#9a4a00`). Les couleurs déjà enregistrées sont conservées.
- Le texte du bandeau cookies prend automatiquement une couleur lisible selon la couleur de fond.
- Le sitemap n'est plus régénéré pour les révisions, les brouillons automatiques et les types de contenu exclus du sitemap.
- Le bouton ALT par IA est disponible partout où la médiathèque s'ouvre.
- Les outils de debug ne chargent leurs styles que pour les administrateurs en mode développeur.
- Décocher tous les types de contenu dans « Images à la une » retire désormais l'image à la une partout.
- Le bouton flottant qui rouvre les préférences cookies est un vrai bouton, utilisable au clavier et lu par les lecteurs d'écran.

### Supprimé
- FontAwesome n'est plus chargé sur le site ni inclus dans le plugin. Un thème qui utilise ses icônes doit désormais le charger lui-même.
- Bootstrap n'est plus inclus dans le plugin.
- Code inutilisé : générateur de script Tarteaucitron, aide des boutons Facebook, anciens styles et scripts d'administration.

### Corrigé
- Les motifs de titre et de description SEO n'étaient jamais enregistrés.
- Erreur JavaScript sur tout le site quand le bandeau Tarteaucitron était désactivé.
- Le contenu personnalisé du robots.txt était écrasé à chaque affichage de la page ; la ligne `Sitemap:` apparaissait en double.
- Google reCAPTCHA ne se chargeait jamais.
- Les mises à jour du plugin n'étaient jamais détectées : l'adresse du dépôt, mal formée (suffixe `.git`), faisait échouer chaque requête à GitHub, et la vérification n'était lancée qu'à la main. Les sites en 1.5 doivent donc être mis à jour manuellement une fois vers la 2.0.
- L'éditeur de motifs SEO, le journal de debug et les redirections après régénération du sitemap ne fonctionnaient plus depuis le passage de la page d'options dans son propre menu.
- La fonction de journalisation console produisait un message erroné.
- La tâche planifiée du sitemap restait active après la désactivation du plugin.

### Sécurité
- Nonce et contrôle des droits sur les actions AJAX (génération IA, vérification des mises à jour).
- Nonce sur la régénération du sitemap, le vidage de son journal et l'écriture du robots.txt.
- Identifiants des services cookies échappés avant leur insertion dans le JavaScript du site.
- Le gestionnaire d'erreurs du mode debug n'intercepte plus les erreurs PHP de tout le site : elles sont de nouveau écrites dans `debug.log`.

## [1.5]

### Ajouté
- Services connectés à ChatGPT (OpenAI).
- Génération des meta descriptions SEO et des balises ALT des images.
- Champ « Contexte du site » pour améliorer les demandes à l'IA.

## [1.4]

### Ajouté
- Gestion et personnalisation des métadonnées SEO.
- Affichage des erreurs PHP pour les administrateurs sous forme de fenêtre d'alerte.

## [1.3]

### Ajouté
- Gestion des types de contenu personnalisés (CPT).

## [1.2]

### Ajouté
- Gestion des erreurs et outils de debug pour les administrateurs.

## [1.1]

### Ajouté
- Prise en charge de Tarteaucitron.js pour la conformité RGPD, avec plusieurs services tiers.

## [1.0]

### Ajouté
- Version initiale du plugin.
- Gestion des images à la une par type de contenu.
