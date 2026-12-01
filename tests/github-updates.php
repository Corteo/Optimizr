<?php

/*
 * Test sans WordPress : la mise à jour de la version GitHub d'Optimizr (functions/github-updates.php).
 *
 * Ce fichier décide quelle archive WordPress installera à la place d'Optimizr : une erreur ici installerait le
 * mauvais code sur tous les sites. Ce que le test protège :
 * - seule une release publiée, avec son archive optimizr-X.Y.Z.zip hébergée sur github.com, est proposée ;
 * - une réponse de WordPress.org pour le dossier « optimizr » est toujours retirée (7.32.0) : si une autre extension
 *   y prenait ce nom, ses mises à jour ne remplaceraient pas Optimizr ;
 * - le filtre update_plugins_github.com ne répond que pour Optimizr ;
 * - le secours sans l'API GitHub, les durées de cache, la version installée retenue ;
 * - les notes de release affichées sans laisser passer de HTML.
 *
 * Usage : php tests/github-updates.php   (lancé par bin/run-tests.sh et par l'intégration continue)
 */

define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
define('HAPTIC_OPTIMIZR_VERSION', '7.32.0');
define('HAPTIC_OPTIMIZR_FILE', '/site/wp-content/plugins/optimizr/optimizr.php');

/* ---------- Doublures de WordPress ---------- */

$GLOBALS['test_hooks'] = [];
$GLOBALS['test_transients'] = [];
$GLOBALS['test_ttl'] = [];
$GLOBALS['test_http'] = [];
$GLOBALS['test_requests'] = [];
$GLOBALS['test_cron'] = false;

class WP_Error
{
}

function is_wp_error($thing)
{
    return $thing instanceof WP_Error;
}

function add_action($hook, $callback, $priority = 10, $args = 1)
{
    $GLOBALS['test_hooks'][$hook][] = $callback;
}

function add_filter($hook, $callback, $priority = 10, $args = 1)
{
    $GLOBALS['test_hooks'][$hook][] = $callback;
}

function apply_filters($hook, $value)
{
    return $value;
}

function plugins_url($path, $plugin)
{
    return 'https://exemple.test/wp-content/plugins/' . basename(dirname($plugin)) . '/' . $path;
}

function plugin_basename($file)
{
    return 'optimizr/optimizr.php';
}

function wp_doing_cron()
{
    return $GLOBALS['test_cron'];
}

function get_site_transient($name)
{
    return $GLOBALS['test_transients'][$name] ?? false;
}

function set_site_transient($name, $value, $expiration = 0)
{
    $GLOBALS['test_transients'][$name] = $value;
    $GLOBALS['test_ttl'][$name] = $expiration;
    return true;
}

function delete_site_transient($name)
{
    unset($GLOBALS['test_transients'][$name]);
    return true;
}

/** Réponses HTTP préparées par le test : adresse => [code, corps, en-têtes], ou WP_Error. */
function test_http($method, $url, $args)
{
    $GLOBALS['test_requests'][] = [$method, $url, $args['timeout']];
    return $GLOBALS['test_http'][$url] ?? new WP_Error();
}

function wp_remote_get($url, $args = [])
{
    return test_http('GET', $url, $args);
}

function wp_remote_head($url, $args = [])
{
    return test_http('HEAD', $url, $args);
}

function wp_remote_retrieve_response_code($response)
{
    return is_array($response) ? $response[0] : '';
}

function wp_remote_retrieve_body($response)
{
    return is_array($response) ? $response[1] : '';
}

function wp_remote_retrieve_header($response, $header)
{
    return is_array($response) ? ($response[2][$header] ?? '') : '';
}

function esc_html($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function esc_url($url)
{
    return preg_match('#^https?://#i', (string) $url) ? str_replace(['"', '<', '>', "'"], '', (string) $url) : '';
}

require dirname(__DIR__) . '/functions/github-updates.php';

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

const TEST_API = 'https://api.github.com/repos/Corteo/Optimizr/releases/latest';
const TEST_PAGE = 'https://github.com/Corteo/Optimizr/releases/latest';
const TEST_BASE = 'optimizr/optimizr.php';

/** Release telle que la renvoie l'API GitHub. */
function test_release($version, array $changes = [])
{
    return $changes + [
        'tag_name'     => 'v' . $version,
        'name'         => $version,
        'html_url'     => 'https://github.com/Corteo/Optimizr/releases/tag/v' . $version,
        'body'         => "### Corrigé\n- Un point",
        'published_at' => '2026-12-01T10:00:00Z',
        'assets'       => [['name' => 'optimizr-' . $version . '.zip', 'browser_download_url' => 'https://github.com/Corteo/Optimizr/releases/download/v' . $version . '/optimizr-' . $version . '.zip']],
    ];
}

/** Remet le test à zéro, avec la réponse de l'API donnée. */
function test_reset($api = null)
{
    $GLOBALS['test_transients'] = [];
    $GLOBALS['test_ttl'] = [];
    $GLOBALS['test_requests'] = [];
    $GLOBALS['test_http'] = $api === null ? [] : [TEST_API => $api];
}

/** Données de mise à jour de WordPress, avec ce que WordPress.org a répondu pour le dossier « optimizr ». */
function test_transient($wporg = null, $checked = HAPTIC_OPTIMIZR_VERSION)
{
    $transient = (object) ['checked' => [TEST_BASE => $checked, 'autre/autre.php' => '1.0'], 'response' => [], 'no_update' => []];
    if ($wporg) {
        $transient->{$wporg}[TEST_BASE] = (object) ['id' => 'w.org/plugins/optimizr', 'slug' => 'optimizr', 'plugin' => TEST_BASE, 'new_version' => '9.9.9', 'package' => 'https://downloads.wordpress.org/plugin/optimizr.9.9.9.zip'];
    }
    $transient->response['autre/autre.php'] = (object) ['id' => 'w.org/plugins/autre', 'new_version' => '2.0'];
    return $transient;
}

function test_filter($hook, ...$args)
{
    $value = $args[0];
    foreach ($GLOBALS['test_hooks'][$hook] as $callback) {
        $args[0] = $value;
        $value = call_user_func_array($callback, $args);
    }
    return $value;
}

/* ---------- Release lue sur GitHub ---------- */

$parsed = haptic_github_parse_release(test_release('7.40.0'));
test_same(['7.40.0', 'https://github.com/Corteo/Optimizr/releases/download/v7.40.0/optimizr-7.40.0.zip'], [$parsed['version'], $parsed['package']], 'release publiée : numéro et archive');
test_same('7.40.0', haptic_github_parse_release(test_release('7.40.0', ['tag_name' => 'stable']))['version'] ?? null, 'numéro lu dans le titre si le tag n\'en est pas un');
foreach ([
    'brouillon'                           => test_release('7.40.0', ['draft' => true]),
    'pré-version'                         => test_release('7.40.0', ['prerelease' => true]),
    'sans numéro'                         => test_release('7.40.0', ['tag_name' => 'dernier', 'name' => 'Nouveautés']),
    'numéro suivi d\'autre chose'         => test_release('7.40.0', ['tag_name' => 'v7.40.0-beta', 'name' => '7.40.0 beta']),
    'sans archive'                        => test_release('7.40.0', ['assets' => []]),
    'archive d\'un autre nom'             => test_release('7.40.0', ['assets' => [['name' => 'Source code.zip', 'browser_download_url' => 'https://github.com/x.zip']]]),
    'archive d\'une autre version'        => test_release('7.40.0', ['assets' => [['name' => 'optimizr-7.39.0.zip', 'browser_download_url' => 'https://github.com/x.zip']]]),
    'archive hébergée ailleurs'           => test_release('7.40.0', ['assets' => [['name' => 'optimizr-7.40.0.zip', 'browser_download_url' => 'https://ailleurs.test/optimizr-7.40.0.zip']]]),
    'archive sur un faux github.com'      => test_release('7.40.0', ['assets' => [['name' => 'optimizr-7.40.0.zip', 'browser_download_url' => 'https://github.com.ailleurs.test/optimizr-7.40.0.zip']]]),
    'archive en http'                     => test_release('7.40.0', ['assets' => [['name' => 'optimizr-7.40.0.zip', 'browser_download_url' => 'http://github.com/optimizr-7.40.0.zip']]]),
    'réponse qui n\'est pas une release'  => 'erreur',
    'réponse vide'                        => null,
] as $label => $data) {
    test_same(null, haptic_github_parse_release($data), 'release ignorée : ' . $label);
}

/* ---------- Lecture, cache et secours ---------- */

test_reset([200, json_encode(test_release('7.40.0'))]);
test_same('7.40.0', haptic_github_latest_release()['version'] ?? null, 'release lue par l\'API');
test_same(12 * HOUR_IN_SECONDS, $GLOBALS['test_ttl'][HAPTIC_OPTIMIZR_GITHUB_CACHE], 'release connue : gardée 12 heures');
haptic_github_latest_release();
haptic_github_latest_release(HOUR_IN_SECONDS);
test_same(1, count($GLOBALS['test_requests']), 'cache récent : GitHub n\'est pas relu');
haptic_github_latest_release(true);
test_same(2, count($GLOBALS['test_requests']), 'lecture forcée : GitHub relu');
$GLOBALS['test_transients'][HAPTIC_OPTIMIZR_GITHUB_CACHE]['time'] = time() - 10 * MINUTE_IN_SECONDS;
haptic_github_latest_release(5 * MINUTE_IN_SECONDS);
test_same(3, count($GLOBALS['test_requests']), 'cache plus vieux que l\'âge accepté : GitHub relu');
test_same('7.40.0', haptic_github_cached_release()['version'] ?? null, 'release en cache relue sans requête');
test_same(5, $GLOBALS['test_requests'][0][2], 'écran de l\'administration : 5 secondes d\'attente au plus');
$GLOBALS['test_cron'] = true;
haptic_github_latest_release(true);
test_same(10, end($GLOBALS['test_requests'])[2], 'tâche planifiée : 10 secondes');
$GLOBALS['test_cron'] = false;

// Aucune release publiée (404) : pas de secours, nouvel essai dans une heure
test_reset([404, '{}']);
test_same(null, haptic_github_latest_release(), 'aucune release publiée');
test_same([1, HOUR_IN_SECONDS], [count($GLOBALS['test_requests']), $GLOBALS['test_ttl'][HAPTIC_OPTIMIZR_GITHUB_CACHE]], 'aucune release : une seule requête, nouvel essai dans une heure');
test_same(null, haptic_github_cached_release(), 'aucune release en cache');

// API limitée (403) : numéro lu sur la page publique, archive vérifiée
test_reset([403, '{}']);
$GLOBALS['test_http'][TEST_PAGE] = [302, '', ['location' => 'https://github.com/Corteo/Optimizr/releases/tag/v7.41.0']];
$GLOBALS['test_http']['https://github.com/Corteo/Optimizr/releases/download/v7.41.0/optimizr-7.41.0.zip'] = [302, '', []];
$release = haptic_github_latest_release();
test_same(['7.41.0', 'https://github.com/Corteo/Optimizr/releases/download/v7.41.0/optimizr-7.41.0.zip'], [$release['version'] ?? null, $release['package'] ?? null], 'API limitée : release trouvée par la page publique');

// Secours : archive absente, ou redirection vers autre chose qu'une release
test_reset([403, '{}']);
$GLOBALS['test_http'][TEST_PAGE] = [302, '', ['location' => 'https://github.com/Corteo/Optimizr/releases/tag/v7.41.0']];
$GLOBALS['test_http']['https://github.com/Corteo/Optimizr/releases/download/v7.41.0/optimizr-7.41.0.zip'] = [404, '', []];
test_same(null, haptic_github_latest_release(), 'secours : archive pas encore envoyée, release ignorée');
test_reset([403, '{}']);
$GLOBALS['test_http'][TEST_PAGE] = [302, '', ['location' => 'https://github.com/Corteo/Optimizr/releases']];
test_same(null, haptic_github_latest_release(), 'secours : pas de release sur la page');
test_reset();
test_same(null, haptic_github_latest_release(), 'GitHub injoignable : rien, sans erreur');
test_same(HOUR_IN_SECONDS, $GLOBALS['test_ttl'][HAPTIC_OPTIMIZR_GITHUB_CACHE], 'GitHub injoignable : nouvel essai dans une heure');

// API injoignable (délai dépassé, pas de réseau) : sur un écran, on n'attend pas en plus les deux requêtes du secours
test_reset();
$GLOBALS['test_http'][TEST_PAGE] = [302, '', ['location' => 'https://github.com/Corteo/Optimizr/releases/tag/v7.41.0']];
$GLOBALS['test_http']['https://github.com/Corteo/Optimizr/releases/download/v7.41.0/optimizr-7.41.0.zip'] = [302, '', []];
test_same(null, haptic_github_latest_release(), 'API injoignable sur un écran : pas de secours');
test_same(1, count($GLOBALS['test_requests']), 'API injoignable sur un écran : une seule requête, 5 secondes au pire');
// La tâche planifiée, que personne n'attend, essaie le secours
test_reset();
$GLOBALS['test_http'][TEST_PAGE] = [302, '', ['location' => 'https://github.com/Corteo/Optimizr/releases/tag/v7.41.0']];
$GLOBALS['test_http']['https://github.com/Corteo/Optimizr/releases/download/v7.41.0/optimizr-7.41.0.zip'] = [302, '', []];
$GLOBALS['test_cron'] = true;
$release = haptic_github_latest_release();
$GLOBALS['test_cron'] = false;
test_same(['7.41.0', 3], [$release['version'] ?? null, count($GLOBALS['test_requests'])], 'API injoignable dans la tâche planifiée : secours essayé');

/* ---------- Données de mise à jour de WordPress ---------- */

$release = haptic_github_parse_release(test_release('7.40.0'));

$result = haptic_github_apply_release(test_transient(), $release);
test_same(['https://github.com/Corteo/Optimizr', '7.40.0', $release['package']], [$result->response[TEST_BASE]->id, $result->response[TEST_BASE]->new_version, $result->response[TEST_BASE]->package], 'release plus récente : proposée, avec l\'archive de GitHub');
// Logo de la mise à jour (Tableau de bord › Mises à jour) : celui livré avec le plugin, qui existe bien sur le disque
$logo = 'https://exemple.test/wp-content/plugins/optimizr/images/optimizr-icon.svg';
test_same(['svg' => $logo, 'default' => $logo], $result->response[TEST_BASE]->icons, 'mise à jour proposée : logo du plugin');
test_same(true, is_file(dirname(__DIR__) . '/images/optimizr-icon.svg'), 'le fichier du logo est livré avec le plugin');
test_same('2.0', $result->response['autre/autre.php']->new_version, 'les autres extensions ne sont pas touchées');

// Le nom « optimizr » pris par une autre extension sur WordPress.org
$result = haptic_github_apply_release(test_transient('response'), $release);
test_same($release['package'], $result->response[TEST_BASE]->package, 'réponse de WordPress.org remplacée par la release GitHub');
$result = haptic_github_apply_release(test_transient('response'), null);
test_same(false, isset($result->response[TEST_BASE]), 'réponse de WordPress.org retirée même si GitHub ne répond pas');
test_same(true, isset($result->response['autre/autre.php']), 'la réponse de WordPress.org pour une autre extension reste');
$result = haptic_github_apply_release(test_transient('no_update'), null);
test_same(false, isset($result->no_update[TEST_BASE]), 'entrée « à jour » de WordPress.org retirée aussi');
$result = haptic_github_apply_release(test_transient('response'), haptic_github_parse_release(test_release('7.32.0')));
test_same([false, 'https://github.com/Corteo/Optimizr', ''], [isset($result->response[TEST_BASE]), $result->no_update[TEST_BASE]->id, $result->no_update[TEST_BASE]->package], 'site à jour : la 9.9.9 de WordPress.org n\'est pas proposée');

// Version installée : la plus haute entre le code chargé et ce que WordPress a lu sur le disque
$result = haptic_github_apply_release(test_transient(null, '7.40.0'), $release);
test_same([false, '7.40.0'], [isset($result->response[TEST_BASE]), $result->no_update[TEST_BASE]->new_version], 'juste après la mise à jour : la version installée n\'est plus proposée');
$result = haptic_github_apply_release(test_transient(null, '7.10.0'), $release);
test_same(true, isset($result->response[TEST_BASE]), 'version lue plus ancienne que le code chargé : release proposée');

test_same([true, false, false, false], [
    haptic_github_is_our_item((object) ['id' => 'https://github.com/Corteo/Optimizr']),
    haptic_github_is_our_item((object) ['id' => 'w.org/plugins/optimizr']),
    haptic_github_is_our_item((object) ['id' => 'https://github.com/autre/extension']),
    haptic_github_is_our_item(null),
], 'entrée reconnue comme la release d\'Optimizr');

/* ---------- Filtres branchés sur WordPress ---------- */

// Filtre officiel de l'en-tête « Update URI » : appelé pour toute extension qui désigne github.com
test_reset([200, json_encode(test_release('7.40.0'))]);
$update = test_filter('update_plugins_github.com', false, ['Version' => '7.32.0'], TEST_BASE, []);
test_same(['7.40.0', $release['package'], 'optimizr'], [$update['version'] ?? null, $update['package'] ?? null, $update['slug'] ?? null], 'filtre update_plugins_github.com : release d\'Optimizr');
test_same(false, test_filter('update_plugins_github.com', false, ['Version' => '1.0'], 'autre/autre.php', []), 'filtre update_plugins_github.com : rien pour une autre extension');
test_reset([404, '{}']);
test_same(false, test_filter('update_plugins_github.com', false, [], TEST_BASE, []), 'filtre update_plugins_github.com : rien sans release');

// Enregistrement de la vérification : release lue si besoin, réponse de WordPress.org retirée
test_reset([200, json_encode(test_release('7.40.0'))]);
$result = test_filter('pre_set_site_transient_update_plugins', test_transient('response'));
test_same($release['package'], $result->response[TEST_BASE]->package, 'vérification de WordPress : release GitHub, pas celle de WordPress.org');
test_reset();
$result = test_filter('pre_set_site_transient_update_plugins', test_transient('response'));
test_same(false, isset($result->response[TEST_BASE]), 'vérification de WordPress, GitHub injoignable : réponse de WordPress.org retirée');
test_same(false, test_filter('pre_set_site_transient_update_plugins', false), 'valeur inattendue rendue telle quelle');

// Lecture des mises à jour : release en cache, sans requête
test_reset([200, json_encode(test_release('7.40.0'))]);
$result = test_filter('site_transient_update_plugins', test_transient('response'));
test_same([false, 0], [isset($result->response[TEST_BASE]), count($GLOBALS['test_requests'])], 'lecture sans cache : réponse de WordPress.org retirée, GitHub non interrogé');
haptic_github_latest_release();
$result = test_filter('site_transient_update_plugins', test_transient());
test_same([$release['package'], 1], [$result->response[TEST_BASE]->package ?? null, count($GLOBALS['test_requests'])], 'lecture avec cache : release inscrite, sans nouvelle requête');

// Après la mise à jour d'Optimizr, la release en cache est oubliée
foreach ($GLOBALS['test_hooks']['upgrader_process_complete'] as $callback) {
    $callback(null, ['type' => 'plugin', 'plugins' => ['autre/autre.php']]);
}
test_same(true, isset($GLOBALS['test_transients'][HAPTIC_OPTIMIZR_GITHUB_CACHE]), 'mise à jour d\'une autre extension : cache gardé');
foreach ($GLOBALS['test_hooks']['upgrader_process_complete'] as $callback) {
    $callback(null, ['type' => 'plugin', 'plugins' => [TEST_BASE]]);
}
test_same(false, isset($GLOBALS['test_transients'][HAPTIC_OPTIMIZR_GITHUB_CACHE]), 'mise à jour d\'Optimizr : cache oublié');

/* ---------- Notes de release ---------- */

test_same('<h4>Corrigé</h4><ul><li>Un <strong>point</strong> et du <code>code</code></li><li>Deux</li></ul><p>Fin</p>', haptic_github_markdown_to_html("### Corrigé\n- Un **point** et du `code`\n- Deux\n\nFin"), 'titres, listes, gras et code');
test_same('<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>', haptic_github_markdown_to_html('<script>alert(1)</script>'), 'HTML des notes neutralisé');
test_same('<p><a href="https://exemple.test/page" target="_blank" rel="noopener">lien</a></p>', haptic_github_markdown_to_html('[lien](https://exemple.test/page)'), 'lien https');
test_same(false, strpos(haptic_github_markdown_to_html('[clic](javascript:alert(1))'), '<a '), 'lien javascript: laissé en texte');
test_same(false, strpos(haptic_github_markdown_to_html('[clic](https://exemple.test/"onmouseover="x)'), '"onmouseover'), 'guillemets d\'une adresse neutralisés');

if ($GLOBALS['test_failed'] > 0) {
    echo $GLOBALS['test_failed'] . ' vérification(s) en échec sur ' . $GLOBALS['test_count'] . ".\n";
    exit(1);
}
echo 'github-updates : ' . $GLOBALS['test_count'] . " vérifications réussies.\n";
