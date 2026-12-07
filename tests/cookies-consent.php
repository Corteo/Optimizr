<?php

/*
 * Test sans WordPress : ce que le bandeau de cookies déclare à Tarteaucitron (functions/cookies.php,
 * haptic_tarteaucitron_inline_script()).
 *
 * Ce que le test protège (7.36.0) :
 * - mode de consentement Google « basique » (par défaut) : Tarteaucitron reçoit softConsentMode à vrai, donc ne
 *   charge pas le script de Google avant l'accord du visiteur ni après un refus ; « avancé » : softConsentMode à faux ;
 * - une valeur inconnue du réglage vaut « basique » ;
 * - les contenus intégrés (YouTube, Facebook, X…) ne sont plus déclarés d'office : chacun l'est seulement si la page
 *   contient sa balise, sauf demande du filtre haptic_tarteaucitron_embeds (true : partout, false : jamais) ;
 * - les six services du Google Consent Mode restent déclarés, après les services réglés dans l'onglet Cookies ;
 * - un identifiant mal formé (Google Analytics, Tag Manager, Google Ads, pixel Meta) n'est pas enregistré : l'ancien
 *   reste en place ; un identifiant en minuscules ou entouré d'espaces est corrigé ; un champ vidé reste vide ;
 * - le choix du visiteur est gardé 182 jours, réglable par le filtre haptic_tarteaucitron_expire_days.
 *
 * Usage : php tests/cookies-consent.php   (lancé par bin/run-tests.sh et par l'intégration continue)
 */

define('ABSPATH', __DIR__ . '/');
define('HAPTIC_OPTIMIZR_VERSION', '0.0.0');

/* ---------- Doublures de WordPress ---------- */

$GLOBALS['test_options'] = [];
$GLOBALS['test_embeds'] = null;
$GLOBALS['test_expire'] = null;

function add_action($hook, $callback, $priority = 10, $args = 1)
{
}

function add_filter($hook, $callback, $priority = 10, $args = 1)
{
}

function apply_filters($hook, $value)
{
    if ($hook === 'haptic_tarteaucitron_expire_days' && $GLOBALS['test_expire'] !== null) {
        return $GLOBALS['test_expire'];
    }
    return $hook === 'haptic_tarteaucitron_embeds' && $GLOBALS['test_embeds'] !== null ? $GLOBALS['test_embeds'] : $value;
}

function get_option($name, $default = false)
{
    return array_key_exists($name, $GLOBALS['test_options']) ? $GLOBALS['test_options'][$name] : $default;
}

function __($text, $domain = null)
{
    return $text;
}

function get_privacy_policy_url()
{
    return '';
}

function esc_url_raw($url)
{
    return $url;
}

function sanitize_key($key)
{
    return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key));
}

function sanitize_text_field($text)
{
    return trim(preg_replace('/\s+/', ' ', strip_tags((string) $text)));
}

function wp_json_encode($value, $flags = 0)
{
    return json_encode($value, $flags);
}

require dirname(__DIR__) . '/functions/cookies.php';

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

/** Configuration passée à tarteaucitron.init() dans le script du bandeau. */
function test_config($js)
{
    preg_match('/tarteaucitron\.init\((\{.*?\})\);/s', $js, $match);
    return json_decode($match[1] ?? 'null', true);
}

/** Services déclarés d'office (tarteaucitron.job.push("…")), dans l'ordre. */
function test_jobs($js)
{
    preg_match_all('/^tarteaucitron\.job\.push\("([a-z_]+)"\);$/m', $js, $matches);
    return $matches[1];
}

/** Contenus intégrés déclarés selon la page : [service => sélecteur ou true]. */
function test_embeds($js)
{
    return preg_match('/\}\)\((\{[^\n]*\})\);\n/', $js, $match) ? json_decode($match[1], true) : [];
}

$gcm = ['gcmadstorage', 'gcmanalyticsstorage', 'gcmfunctionality', 'gcmpersonalization', 'gcmadsuserdata', 'gcmsecurity'];

/* ---------- Mode de consentement Google ---------- */

test_same('basic', haptic_tac_google_consent_mode(), 'sans réglage, le mode est basique');
test_same(true, test_config(haptic_tarteaucitron_inline_script())['softConsentMode'], 'mode basique : le script de Google n\'est pas chargé sans accord');
test_same(true, test_config(haptic_tarteaucitron_inline_script())['googleConsentMode'], 'mode basique : le Consent Mode v2 reste transmis');

$GLOBALS['test_options']['haptic_option_google_consent_mode'] = 'advanced';
test_same('advanced', haptic_tac_google_consent_mode(), 'mode avancé enregistré');
test_same(false, test_config(haptic_tarteaucitron_inline_script())['softConsentMode'], 'mode avancé : signaux sans cookie avant l\'accord');

foreach (['', 'ADVANCED', 'soft', 1, null, ['advanced']] as $value) {
    $GLOBALS['test_options']['haptic_option_google_consent_mode'] = $value;
    test_same('basic', haptic_tac_google_consent_mode(), 'valeur inconnue : mode basique (' . var_export($value, true) . ')');
}
unset($GLOBALS['test_options']['haptic_option_google_consent_mode']);

/* ---------- Services déclarés ---------- */

$js = haptic_tarteaucitron_inline_script();
test_same($gcm, test_jobs($js), 'sans service réglé, seuls les services du Consent Mode sont déclarés d\'office');
test_same(
    ['facebook', 'maps_noapi', 'twitterwidgetsapi', 'dailymotion', 'youtube'],
    array_keys(test_embeds($js)),
    'les contenus intégrés dépendent de la page, sauf l\'API YouTube'
);
test_same('.youtube_player', test_embeds($js)['youtube'], 'YouTube : déclaré si la page contient un lecteur');
test_same(false, strpos($js, 'tarteaucitron.job.push("youtube")'), 'YouTube n\'est plus déclaré sur toutes les pages');
test_same(false, strpos($js, 'youtubeapi'), 'l\'API YouTube n\'est plus déclarée');

$GLOBALS['test_options']['haptic_option_service_google_analytics'] = ['ID' => ' G-AB12CD34EF '];
$GLOBALS['test_options']['haptic_option_service_google_tags'] = ['ID' => 'GTM-AB12CD3'];
$js = haptic_tarteaucitron_inline_script();
test_same(array_merge(['gtag', 'googletagmanager'], $gcm), test_jobs($js), 'Google Analytics et Tag Manager réglés : déclarés avant le Consent Mode');
test_same(true, strpos($js, 'tarteaucitron.user["gtagUa"] = "G-AB12CD34EF";') !== false, 'identifiant Google Analytics transmis sans espaces');

/* ---------- Filtre haptic_tarteaucitron_embeds ---------- */

$GLOBALS['test_embeds'] = ['youtube' => true, 'youtubeapi' => true, 'facebook' => false, 'dailymotion' => '', 'maps_noapi' => '  ', 'vimeo' => '.vimeo_player'];
test_same(
    ['youtube' => true, 'youtubeapi' => true, 'vimeo' => '.vimeo_player'],
    test_embeds(haptic_tarteaucitron_inline_script()),
    'filtre : true partout, false ou vide jamais, sélecteur selon la page'
);
$GLOBALS['test_embeds'] = [];
$js = haptic_tarteaucitron_inline_script();
test_same([], test_embeds($js), 'filtre vide : aucun contenu intégré');
test_same(array_merge(['gtag', 'googletagmanager'], $gcm), test_jobs($js), 'filtre vide : les autres services sont inchangés');
$GLOBALS['test_embeds'] = ['youtube' => '</script><script>alert(1)'];
test_same(false, strpos(haptic_tarteaucitron_inline_script(), '</script>'), 'un sélecteur ne peut pas fermer la balise du script');

/* ---------- Identifiants des services ---------- */

test_same([['ID' => 'G-AB12CD34EF'], []], haptic_cookie_service_clean('google_analytics', ['ID' => ' g-ab12cd34ef '], []), 'identifiant Google Analytics corrigé (espaces, minuscules)');
test_same([['ID' => 'G-OLD12345'], ['ID' => 'UA-12345-1']], haptic_cookie_service_clean('google_analytics', ['ID' => 'UA-12345-1'], ['ID' => 'G-OLD12345']), 'ancien identifiant Universal Analytics refusé : l\'ancienne valeur reste');
test_same([['ID' => ''], ['ID' => 'GTM']], haptic_cookie_service_clean('google_tags', ['ID' => 'GTM'], []), 'identifiant incomplet refusé, rien à garder');
test_same([['ID' => ''], []], haptic_cookie_service_clean('google_tags', ['ID' => ''], ['ID' => 'GTM-AB12CD3']), 'un champ vidé reste vide');
test_same([['ID' => 'GTM-AB12CD3'], []], haptic_cookie_service_clean('google_tags', ['ID' => 'GTM-AB12CD3'], []), 'identifiant Tag Manager accepté');
test_same([['ID' => 'AW-123456789'], []], haptic_cookie_service_clean('google_ads', ['ID' => 'aw-123456789'], []), 'identifiant Google Ads accepté');
test_same([['ID' => ''], ['ID' => 'AW-123456789/AbCd']], haptic_cookie_service_clean('google_ads', ['ID' => 'AW-123456789/AbCd'], []), 'identifiant Google Ads suivi du libellé de conversion refusé');
test_same([['Pixel ID' => '1234567890123456'], []], haptic_cookie_service_clean('facebook_pixel', ['Pixel ID' => '1234567890123456'], []), 'pixel Meta accepté');
test_same([['Pixel ID' => ''], ['Pixel ID' => 'fbq-123']], haptic_cookie_service_clean('facebook_pixel', ['Pixel ID' => 'fbq-123'], []), 'pixel Meta mal formé refusé');
test_same([['ID' => 'ce que je veux'], []], haptic_cookie_service_clean('clarity', ['ID' => 'ce que je veux'], []), 'un service sans forme connue n\'est pas contrôlé');
test_same([[], []], haptic_cookie_service_clean('google_analytics', 'texte', []), 'une valeur qui n\'est pas une liste est vidée');

/* ---------- Durée de conservation du choix ---------- */

test_same(182, haptic_tarteaucitron_expire_days(), 'le choix du visiteur est gardé 6 mois');
$GLOBALS['test_expire'] = 90;
test_same(90, haptic_tarteaucitron_expire_days(), 'durée réglable par le filtre');
foreach ([0, 365, 400, -3, 'abc'] as $value) {
    $GLOBALS['test_expire'] = $value;
    test_same(0, haptic_tarteaucitron_expire_days(), 'durée hors limites : réglage de Tarteaucitron conservé (' . var_export($value, true) . ')');
}
$GLOBALS['test_expire'] = null;

if ($GLOBALS['test_failed']) {
    echo 'cookies-consent : ' . $GLOBALS['test_failed'] . ' échec(s) sur ' . $GLOBALS['test_count'] . " vérifications.\n";
    exit(1);
}
echo 'cookies-consent : ' . $GLOBALS['test_count'] . " vérifications réussies.\n";
