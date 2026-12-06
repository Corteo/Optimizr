<?php

/*
 * Test sans WordPress : l'inscription à la lettre d'information par une case à cocher (functions/conversions-optin.php).
 *
 * Ce que le test protège :
 * - une case cochée des principaux outils d'emailing est reconnue, avec le bon outil (Mailchimp for WordPress,
 *   MailPoet, Brevo, Mailjet, Kit, ActiveCampaign, Klaviyo, Omnisend, MailerLite, Newsletter, Jetpack…) ;
 * - une case décochée (absente, « 0 », false) ne compte jamais, ni un champ caché « _present » ;
 * - une case désignée dans l'assistant (nom de champ) est reconnue, seulement cochée ;
 * - les libellés courants, en français et en anglais, sont reconnus ;
 * - les cases qui ne sont pas une inscription sont écartées (suivi des commentaires, cookies, SMS, désinscription) ;
 * - la commande WooCommerce (classique ou en blocs) note l'outil sur la commande, seulement si le suivi est actif ;
 * - le commentaire et la création de compte ajoutent un jeton à l'adresse, lu une seule fois ;
 * - un commentaire indésirable ne compte pas.
 *
 * Usage : php tests/conversions-optin.php   (lancé par bin/run-tests.sh et par l'intégration continue)
 */

define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);

/* ---------- Doublures de WordPress ---------- */

$GLOBALS['test_hooks'] = [];
$GLOBALS['test_transients'] = [];
$GLOBALS['test_tracked'] = true;
$GLOBALS['test_custom'] = [];

function add_action($hook, $callback, $priority = 10, $args = 1)
{
    $GLOBALS['test_hooks'][$hook] = $callback;
}

function add_filter($hook, $callback, $priority = 10, $args = 1)
{
    $GLOBALS['test_hooks'][$hook] = $callback;
}

function apply_filters($hook, $value)
{
    return $value;
}

function __($text, $domain = 'default')
{
    return $text;
}

function get_option($name, $default = false)
{
    return $name === 'haptic_option_enable_tarteaucitron' ? $GLOBALS['test_tracked'] : $default;
}

function haptic_conversions_enabled_actions()
{
    return $GLOBALS['test_tracked'] ? ['form', 'newsletter'] : ['form'];
}

// Cases propres au site, saisies dans l'assistant
function haptic_conversions_settings()
{
    return ['optin' => $GLOBALS['test_custom']];
}

function wp_unslash($value)
{
    return $value;
}

function sanitize_text_field($value)
{
    return is_scalar($value) ? trim((string) $value) : '';
}

function wp_generate_password($length = 12, $special = true)
{
    return substr(str_repeat('AbCdEf0123', 3), 0, $length);
}

function set_transient($name, $value, $ttl)
{
    $GLOBALS['test_transients'][$name] = $value;
}

function get_transient($name)
{
    return $GLOBALS['test_transients'][$name] ?? false;
}

function delete_transient($name)
{
    unset($GLOBALS['test_transients'][$name]);
}

function add_query_arg($key, $value, $url)
{
    return $url . (strpos($url, '?') === false ? '?' : '&') . $key . '=' . $value;
}

class Test_Order
{
    public $meta = [];
    public $saved = 0;

    public function get_id()
    {
        return 12;
    }

    public function update_meta_data($key, $value)
    {
        $this->meta[$key] = $value;
    }

    public function save_meta_data()
    {
        $this->saved++;
    }
}

class Test_Request
{
    private $params;

    public function __construct($params)
    {
        $this->params = $params;
    }

    public function get_param($key)
    {
        return $this->params[$key] ?? null;
    }
}

require __DIR__ . '/../functions/conversions-optin.php';

/* ---------- Vérifications ---------- */

$checks = 0;
$failures = 0;

function check($label, $expected, $actual)
{
    global $checks, $failures;
    $checks++;
    if ($expected !== $actual) {
        $failures++;
        echo "ÉCHEC : $label\n  attendu : " . var_export($expected, true) . "\n  obtenu  : " . var_export($actual, true) . "\n";
    }
}

// Cases cochées reconnues, avec l'outil d'emailing
$cases = [
    'Mailchimp for WordPress, commentaire'  => [['_mc4wp_subscribe_wp-comment-form' => '1'], 'Mailchimp'],
    'Mailchimp for WordPress, CF7'          => [['_mc4wp_subscribe_contact-form-7' => '1'], 'Mailchimp'],
    'Mailchimp for WooCommerce'             => [['mailchimp_woocommerce_newsletter' => '1'], 'Mailchimp'],
    'MailPoet, commentaire'                 => [['mailpoet' => ['subscribe_on_comment' => '1']], 'MailPoet'],
    'MailPoet, commande'                    => [['mailpoet_woocommerce_checkout_optin_present' => '1', 'mailpoet_woocommerce_checkout_optin' => '1'], 'MailPoet'],
    'Brevo, commande'                       => [['ws_opt_in' => 'on'], 'Brevo'],
    'Mailjet, commande'                     => [['mailjet_woo_subscribe_ok' => 'on'], 'Mailjet'],
    'Kit, commande'                         => [['ckwc_opt_in' => 'yes'], 'Kit'],
    'ActiveCampaign, commande'              => [['activecampaign_for_woocommerce_accepts_marketing' => '1'], 'ActiveCampaign'],
    'Klaviyo, commande'                     => [['kl_newsletter_checkbox' => 'on'], 'Klaviyo'],
    'Omnisend, commande'                    => [['omnisend_newsletter_checkbox' => '1'], 'Omnisend'],
    'MailerLite, commande'                  => [['woo_ml_subscribe' => '1'], 'MailerLite'],
    'Newsletter (listes nl[])'              => [['nl' => ['2', '3']], 'Newsletter'],
    'Jetpack, nouveaux articles'            => [['subscribe_blog' => 'subscribe'], 'Jetpack'],
    'Champ ajouté au thème'                 => [['billing_newsletter' => '1'], 'WooCommerce'],
    'Champ « optin » sans outil'            => [['opt-in' => 'oui'], 'WooCommerce'],
    'Blocs : MailPoet (booléen JSON)'       => [['extensions' => ['mailpoet' => ['optin' => true]]], 'MailPoet'],
    'Blocs : champ ajouté'                  => [['additional_fields' => ['agence/newsletter' => true]], 'WooCommerce'],
];
foreach ($cases as $label => list($data, $expected)) {
    check($label, $expected, haptic_newsletter_optin_detect($data, 'WooCommerce'));
}

// Cases décochées ou sans rapport : aucune inscription
$none = [
    'Rien de coché'                         => ['billing_email' => 'a@b.fr', 'billing_first_name' => 'Ana'],
    'Case MailPoet décochée (champ caché)'  => ['mailpoet_woocommerce_checkout_optin_present' => '1'],
    'Valeur « 0 »'                          => ['newsletter' => '0'],
    'Valeur « non »'                        => ['newsletter' => 'non'],
    'Valeur vide'                           => ['newsletter' => ''],
    'Booléen faux (blocs)'                  => ['extensions' => ['mailpoet' => ['optin' => false]]],
    'Suivi des commentaires (Jetpack)'      => ['subscribe_comments' => 'subscribe'],
    'Subscribe to Comments Reloaded'        => ['subscribe-reloaded' => 'yes'],
    'Cookies du commentaire'                => ['wp-comment-cookies-consent' => 'yes'],
    'Consentement SMS (Klaviyo)'            => ['kl_sms_consent_checkbox' => 'on'],
    'Désinscription'                        => ['unsubscribe' => '1'],
    'Champ « option »'                      => ['shipping_option' => '1'],
];
foreach ($none as $label => $data) {
    check($label, '', haptic_newsletter_optin_detect($data, 'WooCommerce'));
}

// Libellés des cases (lus dans le navigateur, même jeu de motifs), en français et en anglais
$patterns = haptic_newsletter_optin_patterns();
$is_optin_label = function ($label) use ($patterns) {
    return haptic_newsletter_optin_match($patterns['labels'], $label) && !haptic_newsletter_optin_match($patterns['exclude_labels'], $label);
};
foreach ([
    'Je souhaite m’inscrire à la newsletter', 'Je souhaite recevoir la lettre d’information', 'Inscrivez-moi à votre liste de diffusion',
    'Je veux recevoir vos actualités par e-mail', 'Abonnez-moi', 'Tenez-moi informé', 'J’accepte de recevoir des communications par email',
    'Oui, je veux être informée des promotions', 'Recevoir nos bons plans', 'Prévenez-moi de tous les nouveaux articles par e-mail',
    'Sign me up for the newsletter!', 'Subscribe to our mailing list', 'Keep me updated', 'I would like to receive marketing emails',
    'Email me with news and offers', 'Yes, add me to your mailing list', 'I agree to receive emails from you', 'Notify me of new posts by email',
] as $label) {
    check('Libellé reconnu : ' . $label, true, $is_optin_label($label));
}
foreach ([
    'Recevoir une copie de ce message', 'Recevoir une confirmation par e-mail', 'Envoyez-moi une copie par email',
    'M’avertir des nouveaux commentaires par e-mail', 'Notify me of follow-up comments by email', 'J’accepte la politique de confidentialité',
    'Enregistrer mon nom, mon e-mail et mon site dans le navigateur pour mon prochain commentaire.',
    'Save my name, email, and website in this browser for the next time I comment.', 'J’accepte les conditions générales de vente',
] as $label) {
    check('Libellé écarté : ' . $label, false, $is_optin_label($label));
}

// Cases propres au site (assistant) : nom de champ exact ou partie d'un nom, toujours cochées seulement
check('Champ inconnu sans réglage : rien', '', haptic_newsletter_optin_detect(['club_gazette' => '1'], 'WooCommerce'));
$GLOBALS['test_custom'] = ['club_gazette', 'Je veux la Gazette du Club'];
check('Champ désigné dans l\'assistant', 'WooCommerce', haptic_newsletter_optin_detect(['club_gazette' => '1'], 'WooCommerce'));
check('Partie d\'un nom désignée', 'WooCommerce', haptic_newsletter_optin_detect(['billing_club_gazette_ok' => 'on'], 'WooCommerce'));
check('Champ désigné mais décoché', '', haptic_newsletter_optin_detect(['club_gazette' => '0'], 'WooCommerce'));
check('Texte de case (avec espaces) : pas comparé aux noms', '', haptic_newsletter_optin_detect(['je_veux' => '1'], 'WooCommerce'));
$GLOBALS['test_custom'] = ['sms_offres'];
check('Champ désigné passe avant les exclusions', 'WooCommerce', haptic_newsletter_optin_detect(['sms_offres' => '1'], 'WooCommerce'));
$GLOBALS['test_custom'] = [];

// Commande classique : outil noté sur la commande
$order = new Test_Order();
$_POST = ['billing_email' => 'a@b.fr', '_mc4wp_subscribe_woocommerce' => '1'];
($GLOBALS['test_hooks']['woocommerce_checkout_order_processed'])(12, [], $order);
check('Commande classique : outil noté', 'Mailchimp', $order->meta['_haptic_newsletter_optin'] ?? null);
check('Commande classique : méta enregistrée', 1, $order->saved);

$order = new Test_Order();
$_POST = ['billing_email' => 'a@b.fr'];
($GLOBALS['test_hooks']['woocommerce_checkout_order_processed'])(12, [], $order);
check('Commande sans case cochée : rien de noté', [], $order->meta);

// Commande en blocs
$order = new Test_Order();
($GLOBALS['test_hooks']['woocommerce_store_api_checkout_update_order_from_request'])($order, new Test_Request([
    'extensions' => ['mailpoet' => ['optin' => true]],
]));
check('Commande en blocs : outil noté', 'MailPoet', $order->meta['_haptic_newsletter_optin'] ?? null);

// Suivi coupé : rien n'est noté
$GLOBALS['test_tracked'] = false;
$order = new Test_Order();
$_POST = ['ws_opt_in' => 'on'];
($GLOBALS['test_hooks']['woocommerce_checkout_order_processed'])(12, [], $order);
check('Suivi coupé : rien de noté', [], $order->meta);
$_POST = ['mailpoet' => ['subscribe_on_comment' => '1']];
check('Suivi coupé : commentaire sans jeton', 'https://exemple.test/article/#comment-3',
    ($GLOBALS['test_hooks']['comment_post_redirect'])('https://exemple.test/article/#comment-3', (object) ['comment_approved' => '1']));
$GLOBALS['test_tracked'] = true;

// Commentaire : jeton ajouté à l'adresse, lu une seule fois
$_POST = ['comment' => 'Bonjour', 'mailpoet' => ['subscribe_on_comment' => '1']];
$location = ($GLOBALS['test_hooks']['comment_post_redirect'])('https://exemple.test/article/?unapproved=3', (object) ['comment_approved' => '0']);
check('Commentaire : jeton ajouté', 'https://exemple.test/article/?unapproved=3&optimizr-signup=AbCdEf0123AbCdEf0123', $location);
$_GET = ['optimizr-signup' => 'AbCdEf0123AbCdEf0123'];
check('Commentaire : inscription lue', ['method' => 'MailPoet', 'element' => 'Comment (MailPoet)'], haptic_newsletter_optin_pending());
check('Commentaire : jeton à usage unique', null, haptic_newsletter_optin_pending());
$_GET = ['optimizr-signup' => 'inventé'];
check('Jeton inventé : rien', null, haptic_newsletter_optin_pending());
$_GET = [];

$_POST = ['comment' => 'Pub', 'mailpoet' => ['subscribe_on_comment' => '1']];
check('Commentaire indésirable : pas de jeton', 'https://exemple.test/article/',
    ($GLOBALS['test_hooks']['comment_post_redirect'])('https://exemple.test/article/', (object) ['comment_approved' => 'spam']));

$_POST = ['comment' => 'Bonjour', 'subscribe_comments' => 'subscribe'];
check('Commentaire avec suivi des réponses seulement : pas de jeton', 'https://exemple.test/article/#comment-4',
    ($GLOBALS['test_hooks']['comment_post_redirect'])('https://exemple.test/article/#comment-4', (object) ['comment_approved' => '1']));

// Création de compte WooCommerce
$_POST = ['email' => 'a@b.fr', '_mc4wp_subscribe_woocommerce' => '1'];
$location = ($GLOBALS['test_hooks']['woocommerce_registration_redirect'])('https://exemple.test/mon-compte/');
check('Compte : jeton ajouté', 'https://exemple.test/mon-compte/?optimizr-signup=AbCdEf0123AbCdEf0123', $location);
$_GET = ['optimizr-signup' => 'AbCdEf0123AbCdEf0123'];
check('Compte : inscription lue', ['method' => 'Mailchimp', 'element' => 'Account creation (Mailchimp)'], haptic_newsletter_optin_pending());

echo $failures ? "$failures échec(s) sur $checks vérifications\n" : "conversions-optin : $checks vérifications réussies\n";
exit($failures ? 1 : 0);
