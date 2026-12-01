<?php

/*
 * Test sans WordPress : le compteur public des conversions n'accepte que ce que le site a prévu.
 *
 * L'appel qui compte une conversion (functions/conversions.php, haptic_conversion_seen()) est ouvert à tous : la page
 * peut venir du cache, il n'y a donc ni connexion ni nonce. Ce test vérifie les garde-fous posés en 7.30.1 :
 * - seules les actions suivies sur le site sont acceptées ;
 * - une page n'est comptée que si son chemin est signé par le site, ou s'il mène à l'accueil ou à un contenu publié ;
 * - la limite de 30 signaux par minute suit l'adresse du visiteur, pas celle du proxy.
 *
 * functions/tracking.php et functions/conversions.php sont chargés avec quelques fonctions de WordPress remplacées
 * par des doublures.
 *
 * Usage : php tests/tracking-signal.php   (lancé par bin/run-tests.sh et par l'intégration continue)
 */

define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);

/* ---------- Doublures de WordPress et d'Optimizr ---------- */

$GLOBALS['test_options'] = [];
$GLOBALS['test_transients'] = [];
$GLOBALS['test_settings'] = [];
$GLOBALS['test_posts'] = ['http://exemple.test/contact/' => [12, 'publish'], 'http://exemple.test/brouillon/' => [13, 'draft']];
$GLOBALS['test_client_ip'] = null;

function add_action($hook, $callback, $priority = 10, $args = 1)
{
}

function add_filter($hook, $callback, $priority = 10, $args = 1)
{
}

function apply_filters($hook, $value)
{
    return $value;
}

function get_option($name, $default = false)
{
    return array_key_exists($name, $GLOBALS['test_options']) ? $GLOBALS['test_options'][$name] : $default;
}

function add_option($name, $value)
{
    if (array_key_exists($name, $GLOBALS['test_options'])) {
        return false;
    }
    $GLOBALS['test_options'][$name] = $value;
    return true;
}

function get_transient($name)
{
    return $GLOBALS['test_transients'][$name] ?? false;
}

function set_transient($name, $value, $expiration = 0)
{
    $GLOBALS['test_transients'][$name] = $value;
    return true;
}

function wp_generate_password($length = 12, $special = true)
{
    return bin2hex(random_bytes((int) ceil($length / 2)));
}

function wp_salt($scheme = 'auth')
{
    return 'sel-de-test';
}

function wp_unslash($value)
{
    return $value;
}

function wp_parse_url($url, $component = -1)
{
    return parse_url($url, $component);
}

function sanitize_text_field($value)
{
    return trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $value)));
}

function home_url($path = '')
{
    return 'http://exemple.test' . $path;
}

function url_to_postid($url)
{
    return $GLOBALS['test_posts'][$url][0] ?? 0;
}

function get_post_status($post_id)
{
    foreach ($GLOBALS['test_posts'] as $post) {
        if ($post[0] === $post_id) {
            return $post[1];
        }
    }
    return false;
}

/** Réglages de l'assistant campagnes (functions/campaigns.php). */
function haptic_conversions_settings()
{
    return $GLOBALS['test_settings'];
}

require dirname(__DIR__) . '/functions/tracking.php';
require dirname(__DIR__) . '/functions/conversions.php';

/* ---------- Outils du test ---------- */

$GLOBALS['test_failed'] = 0;
$GLOBALS['test_count'] = 0;

function test_same($expected, $actual, $label)
{
    $GLOBALS['test_count']++;
    if ($expected === $actual) {
        return;
    }
    $GLOBALS['test_failed']++;
    echo 'ÉCHEC : ' . $label . ' (attendu ' . var_export($expected, true) . ', obtenu ' . var_export($actual, true) . ")\n";
}

/* ---------- Actions acceptées ---------- */

$GLOBALS['test_settings'] = ['actions' => ['form' => 1, 'phone' => 1, 'email' => 0, 'booking' => 1, 'thankyou' => 1, 'inconnue' => 1], 'booking' => [], 'thankyou' => []];
test_same(['form', 'phone'], haptic_conversions_enabled_actions(), 'actions cochées seulement, sans rendez-vous ni remerciement non réglés, sans action inconnue');
$GLOBALS['test_settings']['booking'] = ['calendly.com'];
$GLOBALS['test_settings']['thankyou'] = ['/merci'];
test_same(['form', 'phone', 'booking', 'thankyou'], haptic_conversions_enabled_actions(), 'rendez-vous et remerciement acceptés une fois réglés');
$GLOBALS['test_settings'] = ['actions' => [], 'booking' => [], 'thankyou' => []];
test_same([], haptic_conversions_enabled_actions(), 'aucune action suivie : rien n\'est accepté');

/* ---------- Chemin de page ---------- */

test_same('/contact/', haptic_tracking_clean_page('/contact/?utm_source=x#haut'), 'paramètres et ancre retirés');
test_same('/contact/', haptic_tracking_clean_page('https://ailleurs.test/contact/'), 'domaine retiré');
test_same('/', haptic_tracking_clean_page(''), 'chemin vide');
test_same('/commande/order-received/', haptic_tracking_clean_page('/commande/order-received/1234/'), 'numéro de commande retiré');
test_same(190, strlen(haptic_tracking_clean_page('/' . str_repeat('a', 500))), '190 caractères au plus');

/* ---------- Signature ---------- */

$signature = haptic_tracking_page_signature('/contact/');
test_same(1, preg_match('/^[0-9a-f]{20}$/', $signature), 'signature de 20 caractères hexadécimaux');
test_same($signature, haptic_tracking_page_signature('/contact/'), 'signature stable (valable dans une page en cache)');
test_same(false, $signature === haptic_tracking_page_signature('/contact'), 'signature propre à chaque chemin');
$secret = $GLOBALS['test_options']['haptic_tracking_secret'] ?? '';
test_same(true, strlen($secret) >= 32, 'secret créé à la première signature');
haptic_tracking_page_signature('/autre/');
test_same($secret, $GLOBALS['test_options']['haptic_tracking_secret'], 'secret créé une seule fois');
$GLOBALS['test_options']['haptic_tracking_secret'] = str_repeat('x', 64);
test_same(false, $signature === haptic_tracking_page_signature('/contact/'), 'signature propre à chaque site (secret différent)');
$GLOBALS['test_options']['haptic_tracking_secret'] = $secret;

/* ---------- Page acceptée ou refusée ---------- */

// Chemin signé : gardé tel quel, même s'il ne mène à aucun contenu (archive, recherche, page de commande)
$archive = '/categorie/actualités/';
test_same($archive, haptic_tracking_page_allowed($archive, haptic_tracking_page_signature($archive)), 'archive signée acceptée');
// Adresse inventée
test_same(null, haptic_tracking_page_allowed('/page-inventee-123/', ''), 'adresse inventée sans signature refusée');
test_same(null, haptic_tracking_page_allowed('/page-inventee-123/', $signature), 'adresse inventée avec la signature d\'une autre page refusée');
test_same(null, haptic_tracking_page_allowed('/page-inventee-123/', str_repeat('0', 20)), 'signature fausse refusée');
// Sans signature (page gardée en cache par un autre outil avant la mise à jour) : accueil et contenus publiés
test_same('/', haptic_tracking_page_allowed('/', ''), 'accueil sans signature accepté');
test_same('/contact/', haptic_tracking_page_allowed('/contact/', ''), 'contenu publié sans signature accepté');
test_same('/contact/', haptic_tracking_page_allowed('/contact/?x=1', 'mauvaise'), 'contenu publié avec une mauvaise signature : accepté, chemin nettoyé');
test_same(null, haptic_tracking_page_allowed('/brouillon/', ''), 'brouillon sans signature refusé');
// Valeurs inattendues
test_same(null, haptic_tracking_page_allowed(['/'], $signature), 'tableau refusé');
test_same(null, haptic_tracking_page_allowed('', ''), 'valeur vide refusée');
test_same(null, haptic_tracking_page_allowed('/' . str_repeat('a', 2000), ''), 'valeur trop longue refusée');
test_same('/contact/', haptic_tracking_page_allowed('/contact/', ['x']), 'signature en tableau : traitée comme absente');

/* ---------- Limite par adresse IP ---------- */

// Sans le module Sécurité : adresse de la connexion
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$allowed = 0;
for ($i = 0; $i < 35; $i++) {
    $allowed += haptic_tracking_throttled() ? 0 : 1;
}
test_same(30, $allowed, '30 signaux par minute et par adresse');
$_SERVER['REMOTE_ADDR'] = '203.0.113.11';
test_same(false, haptic_tracking_throttled(), 'une autre adresse garde sa propre limite');

// Avec le module Sécurité : adresse du visiteur derrière le proxy (haptic_sec_client_ip())
if (true) {
    function haptic_sec_client_ip()
    {
        return $GLOBALS['test_client_ip'];
    }
}
$GLOBALS['test_transients'] = [];
$_SERVER['REMOTE_ADDR'] = '198.51.100.1'; // le proxy, le même pour tous
$GLOBALS['test_client_ip'] = '203.0.113.20';
for ($i = 0; $i < 30; $i++) {
    haptic_tracking_throttled();
}
test_same(true, haptic_tracking_throttled(), 'visiteur limité derrière le proxy');
$GLOBALS['test_client_ip'] = '203.0.113.21';
test_same(false, haptic_tracking_throttled(), 'un autre visiteur derrière le même proxy n\'est pas limité');

if ($GLOBALS['test_failed'] > 0) {
    echo $GLOBALS['test_failed'] . ' vérification(s) en échec sur ' . $GLOBALS['test_count'] . ".\n";
    exit(1);
}
echo 'tracking-signal : ' . $GLOBALS['test_count'] . " vérifications réussies.\n";
