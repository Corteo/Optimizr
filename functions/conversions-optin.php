<?php

if (!defined('ABSPATH')) {
    exit;
}

/*
 * Inscription à la lettre d'information par une case à cocher (« Je souhaite recevoir la newsletter ») placée dans
 * un autre formulaire : formulaire de contact, commande WooCommerce, commentaire, création de compte WooCommerce.
 *
 * Les extensions d'emailing (Mailchimp for WordPress, MailPoet, Brevo, Mailjet, Kit, ActiveCampaign, Klaviyo,
 * Omnisend, MailerLite, Sendy, Newsletter, FluentCRM…) inscrivent le visiteur côté serveur, sans rien annoncer dans
 * la page. Optimizr reconnaît donc la case elle-même, et ne compte l'inscription que si elle est cochée et que le
 * formulaire est réellement envoyé :
 * - formulaire de contact (Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Elementor Pro, Ninja Forms,
 *   Formidable) : case lue dans le navigateur à l'envoi, conversion au succès de l'envoi (js/optimizr-conversions.js) ;
 * - commande WooCommerce (page de commande classique ou en blocs) : case lue par le serveur, notée sur la commande,
 *   conversion sur la page de confirmation, une seule fois par commande ;
 * - commentaire et création de compte WooCommerce : case lue par le serveur, conversion sur la page où le visiteur
 *   arrive ensuite, grâce à un jeton à usage unique ajouté à l'adresse (paramètre optimizr-signup).
 *
 * Une case est reconnue par son nom (newsletter, subscribe, optin, nom propre à l'extension…) ou, dans le
 * navigateur, par son libellé (« newsletter », « lettre d'information », « m'inscrire à la liste »…). Les cases qui
 * ne sont pas une inscription sont écartées : suivi des réponses aux commentaires, désinscription, cookies, SMS.
 * Une case au texte inhabituel se désigne dans l'assistant (Conversions › Vos cases d'inscription : texte ou nom du
 * champ), ou par la classe CSS optimizr-newsletter sur la case ou son bloc. Pour un développeur : filtre
 * haptic_newsletter_optin_patterns.
 */

/**
 * Expressions qui reconnaissent une case d'inscription. Écrites pour PCRE et pour JavaScript (sans délimiteur,
 * insensibles à la casse) : le même jeu sert au serveur et au navigateur (window.optimizrConversions.optin).
 * - names / exclude_names : nom du champ ;
 * - labels / exclude_labels : libellé de la case (navigateur seulement) ;
 * - tools : outil d'emailing d'après le nom du champ (paramètre method de l'évènement GA4 sign_up).
 */
function haptic_newsletter_optin_patterns()
{
    return apply_filters('haptic_newsletter_optin_patterns', [
        'names'          => 'newsletter|subscribe|opt[-_ ]?in|accepts?[-_ ]?marketing|marketing[-_ ]?(consent|opt|e?-?mails?)|mailing[-_ ]?list|infolettre|lettre[-_ ]?(d[-_ ]?)?info|abonn|^nl(\\[|$)',
        'exclude_names'  => 'unsubscribe|subscribe[-_ ]?(to[-_ ]?)?comments?|subscribe-reloaded|cookies?-consent|sms|_present$',
        'labels'         => 'newsletter|news-letter|lettre d.{0,2}info|infolettre|liste de diffusion|mailing|abonne|inscri[a-zé]*.{0,40}(lettre|liste|actualit|offre|nouveaut|promo|bons? plans?)|recevoir.{0,60}(actualit|offres|nouveaut|promo|bons? plans?|lettre|informations commerciales|e-?mails?|courriels?)|communications? (par|by) (e-?mail|courriel)|ten(ir|ez)[- ]moi inform|inform[ée]+s? (de|des|sur)|promotions|bons plans|nouveaux articles|subscribe|sign me up|keep me (updated|informed|posted)|marketing|promotional|special offers|news (and|&) offers|e-?mail me|receive.{0,40}e-?mails?|new posts|suscrib|bolet[ií]n|iscriv|abbonar|abonnieren',
        'exclude_labels' => '(nouveaux|new|follow-?up|de suivi)\\s+comment|r[ée]ponses? [àa] (mon|ce|mes)|replies|copie|copy of|confirmation|unsubscribe|d[ée]sabonn|d[ée]sinscri|sms',
        'tools'          => [
            'Mailchimp'        => 'mc4wp|mailchimp',
            'MailPoet'         => 'mailpoet',
            'Brevo'            => 'brevo|sendinblue|^sib_|^ws_opt_in',
            'Mailjet'          => 'mailjet',
            'Kit'              => 'convertkit|^ckwc|^ck_',
            'ActiveCampaign'   => 'activecampaign',
            'Klaviyo'          => 'klaviyo|^kl_',
            'Omnisend'         => 'omnisend',
            'MailerLite'       => 'mailerlite|woo_ml',
            'Sendy'            => 'sendy',
            'Mailster'         => 'mailster',
            'AcyMailing'       => 'acymailing|^acy',
            'FluentCRM'        => 'fluentcrm|fluent_crm|^fcrm',
            'GetResponse'      => 'getresponse',
            'Constant Contact' => 'constant[-_]?contact|^ctct',
            'Newsletter'       => '^nl(\\[|$)',
            'Jetpack'          => 'subscribe_blog',
        ],
    ]);
}

/**
 * Cases propres au site, saisies dans l'assistant (Conversions › Vos cases d'inscription) : texte écrit à côté de la
 * case (ou une partie), ou nom du champ. Elles passent avant les exclusions : c'est le propriétaire qui les désigne.
 */
function haptic_newsletter_optin_custom()
{
    return function_exists('haptic_conversions_settings') ? array_values(array_filter(array_map('strval', (array) (haptic_conversions_settings()['optin'] ?? [])))) : [];
}

/** Nom de champ désigné par une case propre au site ? (nom exact, ou partie d'un nom sans espace) */
function haptic_newsletter_optin_custom_name($name)
{
    $name = strtolower((string) $name);
    foreach (haptic_newsletter_optin_custom() as $entry) {
        $entry = strtolower(trim($entry));
        if ($entry !== '' && ($name === $entry || (strpos($entry, ' ') === false && strpos($name, $entry) !== false))) {
            return true;
        }
    }
    return false;
}

/** Expression PCRE d'un motif de haptic_newsletter_optin_patterns(). */
function haptic_newsletter_optin_match($pattern, $subject)
{
    return $pattern !== '' && (bool) preg_match('~' . str_replace('~', '\\~', $pattern) . '~iu', (string) $subject);
}

/** Données d'un formulaire mises à plat : ['parent[enfant]' => valeur]. */
function haptic_newsletter_optin_flatten($data, $prefix = '')
{
    $fields = [];
    foreach ((array) $data as $key => $value) {
        $name = $prefix === '' ? (string) $key : $prefix . '[' . $key . ']';
        if (is_array($value) || is_object($value)) {
            $fields += haptic_newsletter_optin_flatten((array) $value, $name);
        } else {
            $fields[$name] = $value;
        }
    }
    return $fields;
}

/** Case cochée ? Une case décochée n'est pas envoyée, mais un champ caché ou un booléen JSON peuvent dire non. */
function haptic_newsletter_optin_checked($value)
{
    if (is_bool($value)) {
        return $value;
    }
    if (!is_scalar($value)) {
        return false;
    }
    $value = strtolower(trim((string) $value));
    return $value !== '' && !in_array($value, ['0', 'no', 'non', 'off', 'false', 'n'], true);
}

/** Outil d'emailing d'après le nom du champ, ou chaîne vide. */
function haptic_newsletter_optin_tool($name)
{
    foreach (haptic_newsletter_optin_patterns()['tools'] as $tool => $pattern) {
        if (haptic_newsletter_optin_match($pattern, $name)) {
            return $tool;
        }
    }
    return '';
}

/**
 * Case d'inscription cochée dans les données envoyées ? Renvoie l'outil d'emailing reconnu, $fallback si la case
 * ne dit pas lequel, ou une chaîne vide s'il n'y a pas de case cochée.
 */
function haptic_newsletter_optin_detect($data, $fallback)
{
    $patterns = haptic_newsletter_optin_patterns();
    foreach (haptic_newsletter_optin_flatten($data) as $name => $value) {
        if (!haptic_newsletter_optin_checked($value)) {
            continue;
        }
        if (!haptic_newsletter_optin_custom_name($name)
            && (!haptic_newsletter_optin_match($patterns['names'], $name) || haptic_newsletter_optin_match($patterns['exclude_names'], $name))) {
            continue;
        }
        $tool = haptic_newsletter_optin_tool($name);
        return $tool !== '' ? $tool : $fallback;
    }
    return '';
}

/** Les inscriptions sont-elles suivies sur ce site ? (bandeau de cookies actif et action cochée dans l'assistant) */
function haptic_newsletter_optin_tracked()
{
    return get_option('haptic_option_enable_tarteaucitron') && in_array('newsletter', haptic_conversions_enabled_actions(), true);
}

/* ---------- Commande WooCommerce ---------- */

/** Note sur la commande l'outil d'emailing de la case cochée, lu sur la page de confirmation. */
function haptic_newsletter_optin_remember_order($order, $data)
{
    if (!$order || !is_object($order) || !method_exists($order, 'update_meta_data') || !haptic_newsletter_optin_tracked()) {
        return;
    }
    $method = haptic_newsletter_optin_detect($data, 'WooCommerce');
    if ($method === '') {
        return;
    }
    $order->update_meta_data('_haptic_newsletter_optin', $method);
    if ($order->get_id()) {
        $order->save_meta_data();
    }
}

// Page de commande classique : champs du formulaire (WooCommerce a vérifié son nonce)
add_action('woocommerce_checkout_order_processed', function ($order_id, $posted_data = [], $order = null) {
    if (!is_object($order) && function_exists('wc_get_order')) {
        $order = wc_get_order($order_id);
    }
    haptic_newsletter_optin_remember_order($order, wp_unslash($_POST)); // phpcs:ignore WordPress.Security.NonceVerification.Missing
}, 10, 3);

// Page de commande en blocs : données des extensions (MailPoet, Mailchimp…) et champs ajoutés à la commande
add_action('woocommerce_store_api_checkout_update_order_from_request', function ($order, $request) {
    if (!is_object($request) || !method_exists($request, 'get_param')) {
        return;
    }
    haptic_newsletter_optin_remember_order($order, [
        'extensions'        => (array) $request->get_param('extensions'),
        'additional_fields' => (array) $request->get_param('additional_fields'),
    ]);
}, 10, 2);

/* ---------- Commentaire, création de compte : jeton à usage unique ---------- */

/**
 * Inscription faite par un envoi suivi d'une redirection : gardée 10 minutes sous un jeton aléatoire, ajouté à
 * l'adresse de la page suivante. La page qui le lit efface le jeton : une adresse partagée ou rechargée ne compte
 * rien de plus. L'adresse avec paramètre n'est pas servie depuis le cache de pages.
 */
function haptic_newsletter_optin_redirect($location, $method, $source)
{
    if ($method === '' || !is_string($location) || $location === '') {
        return $location;
    }
    $token = wp_generate_password(20, false);
    set_transient('haptic_signup_' . $token, ['method' => $method, 'element' => $source . ($method !== $source ? ' (' . $method . ')' : '')], 10 * MINUTE_IN_SECONDS);
    return add_query_arg('optimizr-signup', $token, $location);
}

// Commentaire publié ou en attente de modération (pas un indésirable)
add_filter('comment_post_redirect', function ($location, $comment) {
    if (!haptic_newsletter_optin_tracked() || !is_object($comment) || in_array((string) $comment->comment_approved, ['spam', 'trash'], true)) {
        return $location;
    }
    $method = haptic_newsletter_optin_detect(wp_unslash($_POST), 'WordPress'); // phpcs:ignore WordPress.Security.NonceVerification.Missing
    return haptic_newsletter_optin_redirect($location, $method, __('Comment', 'optimizr'));
}, 20, 2);

// Compte client WooCommerce créé depuis la page Mon compte (la page de commande passe par la commande)
add_filter('woocommerce_registration_redirect', function ($location) {
    if (!haptic_newsletter_optin_tracked()) {
        return $location;
    }
    $method = haptic_newsletter_optin_detect(wp_unslash($_POST), 'WooCommerce'); // phpcs:ignore WordPress.Security.NonceVerification.Missing
    return haptic_newsletter_optin_redirect($location, $method, __('Account creation', 'optimizr'));
}, 20);

/** Inscription annoncée par le jeton de l'adresse, lue une seule fois : ['method', 'element'] ou null. */
function haptic_newsletter_optin_pending()
{
    $token = isset($_GET['optimizr-signup']) ? preg_replace('/[^A-Za-z0-9]/', '', sanitize_text_field(wp_unslash($_GET['optimizr-signup']))) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if (strlen($token) !== 20) {
        return null;
    }
    $signup = get_transient('haptic_signup_' . $token);
    if (!is_array($signup) || empty($signup['method'])) {
        return null;
    }
    delete_transient('haptic_signup_' . $token);
    return ['method' => (string) $signup['method'], 'element' => (string) ($signup['element'] ?? '')];
}
