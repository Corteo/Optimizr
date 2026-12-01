<?php

/*
 * Test sans WordPress : les en-têtes qu'une extension fait renvoyer avec les pages en cache sont bien formés.
 *
 * Depuis la 7.31.0, une extension déclare des en-têtes HTTP (filtres haptic_cache_headers et
 * haptic_cache_https_headers) qu'Optimizr écrit dans les réglages du cache et renvoie avec chaque page servie depuis
 * le cache. Optimizr Pro s'en sert pour ses en-têtes de sécurité. Ce test vérifie qu'une valeur mal formée (retour à
 * la ligne, nom fantaisiste, en-tête réservé au cache) ne peut pas se glisser dans la réponse.
 *
 * Usage : php tests/cache-headers.php   (lancé par bin/run-tests.sh et par l'intégration continue)
 */

define('ABSPATH', __DIR__ . '/');
define('WP_CONTENT_DIR', __DIR__);
define('HOUR_IN_SECONDS', 3600);

/* ---------- Doublures de WordPress ---------- */

$GLOBALS['test_filters'] = [];

function add_action($hook, $callback, $priority = 10, $args = 1)
{
}

function add_filter($hook, $callback, $priority = 10, $args = 1)
{
}

function apply_filters($hook, $value)
{
    return array_key_exists($hook, $GLOBALS['test_filters']) ? $GLOBALS['test_filters'][$hook] : $value;
}

function wp_json_encode($value)
{
    return json_encode($value);
}

require dirname(__DIR__) . '/functions/cache-files.php';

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

/* ---------- En-têtes gardés ---------- */

$security = [
    'X-Content-Type-Options' => 'nosniff',
    'X-Frame-Options'        => 'SAMEORIGIN',
    'Referrer-Policy'        => 'strict-origin-when-cross-origin',
    'Permissions-Policy'     => 'camera=(), microphone=(), geolocation=(self)',
];
test_same($security, haptic_cache_clean_headers($security), 'en-têtes de sécurité gardés tels quels');
test_same(['X-Essai' => '12'], haptic_cache_clean_headers(['X-Essai' => 12]), 'valeur numérique convertie en texte');
test_same(['X-Essai' => 'a b'], haptic_cache_clean_headers(['X-Essai' => '  a b  ']), 'espaces autour de la valeur retirés');

/* ---------- En-têtes écartés ---------- */

test_same([], haptic_cache_clean_headers(['X-Essai' => "a\r\nSet-Cookie: x=1"]), 'retour à la ligne dans la valeur (injection d\'en-tête)');
test_same([], haptic_cache_clean_headers(['X-Essai' => "a\x00b"]), 'caractère de contrôle dans la valeur');
test_same([], haptic_cache_clean_headers(["X-Essai\r\nX-Autre" => 'a']), 'retour à la ligne dans le nom');
test_same([], haptic_cache_clean_headers(['X Essai' => 'a', 'X-Essai:' => 'a', '' => 'a', '1X' => 'a']), 'noms mal formés');
test_same([], haptic_cache_clean_headers(['nosniff', 'SAMEORIGIN']), 'liste sans noms');
test_same([], haptic_cache_clean_headers(['X-Essai' => '']), 'valeur vide');
test_same([], haptic_cache_clean_headers(['X-Essai' => ['a']]), 'valeur en tableau');
test_same([], haptic_cache_clean_headers(['X-Essai' => str_repeat('a', 1001)]), 'valeur trop longue');
test_same([], haptic_cache_clean_headers(['Set-Cookie' => 'a=1', 'Location' => '/', 'content-type' => 'text/plain', 'Vary' => '*', 'X-Optimizr-Cache' => 'MISS']), 'en-têtes réservés');
test_same([], haptic_cache_clean_headers('nosniff'), 'valeur qui n\'est pas un tableau');
test_same([], haptic_cache_clean_headers(null), 'rien de déclaré');

/* ---------- Ce qui est écrit dans les réglages du cache ---------- */

test_same(['always' => [], 'https' => []], haptic_cache_response_headers(), 'aucune extension : aucun en-tête');
test_same('', haptic_cache_headers_hash(), 'aucune extension : empreinte vide');

$GLOBALS['test_filters'] = ['haptic_cache_headers' => $security + ['Set-Cookie' => 'a=1'], 'haptic_cache_https_headers' => ['Strict-Transport-Security' => 'max-age=31536000']];
test_same(['always' => $security, 'https' => ['Strict-Transport-Security' => 'max-age=31536000']], haptic_cache_response_headers(), 'en-têtes déclarés, nettoyés');
$hash = haptic_cache_headers_hash();
test_same(32, strlen($hash), 'empreinte des en-têtes déclarés');
$GLOBALS['test_filters']['haptic_cache_https_headers'] = [];
test_same(false, $hash === haptic_cache_headers_hash(), 'l\'empreinte change avec les en-têtes (réglages du cache réécrits)');

if ($GLOBALS['test_failed'] > 0) {
    echo $GLOBALS['test_failed'] . ' vérification(s) en échec sur ' . $GLOBALS['test_count'] . ".\n";
    exit(1);
}
echo 'cache-headers : ' . $GLOBALS['test_count'] . " vérifications réussies.\n";
