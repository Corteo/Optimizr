<?php

/*
 * Test sans WordPress : le fichier où le cache de pages range (et relit) la page d'une requête
 * (functions/cache-serve.php, fonction haptic_cache_request_file()).
 *
 * Ce code tourne avant WordPress, sur chaque visite, à partir de ce que le visiteur envoie : adresse, nom de
 * domaine, cookies. Ce que le test protège :
 * - aucune adresse ne fait sortir le fichier du dossier du cache (« .. », « // », caractères inattendus) ;
 * - un nom de domaine qui n'est pas celui du site ne lit et n'écrit aucun fichier (en-tête Host forgé) ;
 * - un visiteur connecté, ou une adresse avec des paramètres, ne reçoit jamais une page du cache ;
 * - deux pages différentes (http et https, ordinateur et mobile, « /page » et « /page/ ») ont deux fichiers ;
 * - les adresses exclues dans les réglages ne sont pas mises en cache.
 *
 * Particularité : la fonction refuse de répondre en ligne de commande (PHP_SAPI « cli »), car une commande n'est
 * pas une visite. Le test démarre donc le petit serveur web fourni avec PHP, qui exécute ce même fichier : la
 * première partie ci-dessous lui répond, la seconde lui envoie les cas à vérifier.
 *
 * Usage : php tests/cache-paths.php   (lancé par bin/run-tests.sh et par l'intégration continue)
 */

define('ABSPATH', __DIR__ . '/');
define('WP_CONTENT_DIR', '/site/wp-content');

/* ---------- Côté serveur : une requête du test, à laquelle répond la vraie fonction ---------- */

if (PHP_SAPI === 'cli-server') {
    // Le cas à vérifier arrive dans un en-tête : ce que le visiteur est censé avoir envoyé, et les réglages du cache
    $case = json_decode(base64_decode($_SERVER['HTTP_X_TEST_CASE'] ?? ''), true);
    foreach (array_keys($_SERVER) as $key) {
        if (strpos($key, 'HTTP_') === 0 || in_array($key, ['HTTPS', 'SERVER_PORT', 'REQUEST_METHOD', 'REQUEST_URI'], true)) {
            unset($_SERVER[$key]);
        }
    }
    $_SERVER = $case['server'] + $_SERVER;
    $_COOKIE = $case['cookies'];

    require dirname(__DIR__) . '/functions/cache-serve.php';

    header('Content-Type: application/json');
    echo json_encode(['file' => haptic_cache_request_file($case['config'])]);
    return;
}

/* ---------- Côté test ---------- */

require dirname(__DIR__) . '/functions/cache-serve.php';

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

/** Démarre le serveur web de PHP sur un port libre de cette machine ; rend le processus et son adresse. */
function test_start_server()
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);

    $command = [PHP_BINARY, '-d', 'display_errors=stderr', '-S', $address, __FILE__];
    $process = proc_open($command, [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
    for ($i = 0; $i < 100; $i++) {
        $try = @stream_socket_client('tcp://' . $address, $errno, $error, 0.2);
        if ($try) {
            fclose($try);
            return [$process, $address];
        }
        usleep(50000);
    }
    proc_terminate($process);
    echo "ÉCHEC : le serveur web de PHP n'a pas démarré.\n";
    exit(1);
}

/**
 * Réglages du cache d'un site (ceux qu'écrit functions/cache-files.php), avec les changements donnés.
 * Un réglage donné à null est retiré : c'est le cas des réglages écrits par une version plus ancienne.
 */
function test_config(array $changes = [])
{
    return array_filter($changes + [
        'enabled'      => true,
        'host'         => 'exemple.test',
        'https'        => false,
        'ttl'          => 3600,
        'cookies'      => ['wordpress_logged_in_', 'wp-postpass_', 'comment_author_', 'woocommerce_items_in_cart'],
        'ignore_query' => ['gclid', 'fbclid'],
        'exclude'      => ['/panier/*', '/mon-compte*'],
        'mobile'       => false,
    ], static function ($value) {
        return $value !== null;
    });
}

/**
 * Fichier de cache retenu pour une visite, relatif au dossier des pages (« exemple.test/page/index.html »),
 * ou '' si la visite n'est pas mise en cache.
 *
 * @param string $uri     Adresse demandée (REQUEST_URI).
 * @param array  $server  Autres valeurs envoyées par le visiteur ou le serveur ($_SERVER).
 * @param array  $cookies Cookies du visiteur.
 * @param array  $config  Changements dans les réglages du cache.
 */
function test_file($uri, array $server = [], array $cookies = [], array $config = [])
{
    $case = [
        'server'  => $server + ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'exemple.test', 'REQUEST_URI' => $uri, 'SERVER_PORT' => '80'],
        'cookies' => $cookies,
        'config'  => test_config($config),
    ];
    $context = stream_context_create(['http' => ['header' => 'X-Test-Case: ' . base64_encode(json_encode($case)), 'timeout' => 5]]);
    $answer = json_decode((string) file_get_contents('http://' . $GLOBALS['test_address'] . '/', false, $context), true);
    if (!is_array($answer) || !array_key_exists('file', $answer)) {
        return 'pas de réponse du serveur de test';
    }

    $pages = WP_CONTENT_DIR . '/cache/optimizr/pages/';
    if ($answer['file'] === '') {
        return '';
    }
    return strpos($answer['file'], $pages) === 0 ? substr($answer['file'], strlen($pages)) : 'HORS DU CACHE : ' . $answer['file'];
}

// En ligne de commande, jamais de cache : une commande WP-CLI ou une tâche planifiée n'est pas une visite
$_SERVER = ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'exemple.test', 'REQUEST_URI' => '/page/'] + $_SERVER;
test_same('', haptic_cache_request_file(test_config()), 'ligne de commande : rien n\'est mis en cache');

list($process, $GLOBALS['test_address']) = test_start_server();

/* ---------- Une page, un fichier ---------- */

test_same('exemple.test/index.html', test_file('/'), 'accueil');
test_same('exemple.test/page/index.html', test_file('/page/'), 'page');
test_same('exemple.test/a/b/c/index.html', test_file('/a/b/c/'), 'page dans des sous-dossiers');
test_same('exemple.test/page/index-noslash.html', test_file('/page'), '« /page » et « /page/ » : deux fichiers');
test_same('exemple.test/page/index.html', test_file('/page/', ['REQUEST_METHOD' => 'HEAD']), 'requête HEAD : même fichier');
test_same('exemple.test/caf%C3%A9/index.html', test_file('/caf%C3%A9/'), 'adresse avec un accent encodé : gardée telle quelle');
test_same('exemple.test/Page/index.html', test_file('/Page/'), 'majuscules gardées');

// http et https, ordinateur et mobile
test_same('exemple.test/page/index-https.html', test_file('/page/', ['HTTPS' => 'on']), 'https');
test_same('exemple.test/page/index-https.html', test_file('/page/', ['SERVER_PORT' => '443']), 'https reconnu par le port 443');
// En-tête X-Forwarded-Proto (proxy qui termine le HTTPS) : cru seulement si l'adresse du site est en https,
// car sans proxy c'est le visiteur qui l'envoie
$proxy = ['HTTP_X_FORWARDED_PROTO' => 'https'];
test_same('exemple.test/page/index-https.html', test_file('/page/', $proxy, [], ['https' => true]), 'https derrière un proxy, site en https');
test_same('exemple.test/page/index-https.html', test_file('/page/', ['HTTP_X_FORWARDED_PROTO' => 'HTTPS'], [], ['https' => true]), 'en-tête du proxy en majuscules');
test_same('exemple.test/page/index.html', test_file('/page/', $proxy), 'site en http : l\'en-tête X-Forwarded-Proto du visiteur est ignoré');
test_same('exemple.test/page/index.html', test_file('/page/', ['HTTP_X_FORWARDED_PROTO' => 'http'], [], ['https' => true]), 'proxy qui annonce http : http');
test_same('exemple.test/page/index-https.html', test_file('/page/', ['HTTPS' => 'on'], [], ['https' => false]), 'HTTPS=on reste reconnu sur un site déclaré en http');
test_same('exemple.test/page/index-https.html', test_file('/page/', $proxy, [], ['https' => null]), 'réglages d\'une version plus ancienne (sans « https ») : en-tête cru comme avant');
test_same('exemple.test/page/index.html', test_file('/page/', ['HTTPS' => 'off']), 'HTTPS=off : http');
$iphone = ['HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1'];
test_same('exemple.test/page/index.html', test_file('/page/', $iphone), 'mobile : même fichier si le réglage « mobile » est coupé');
test_same('exemple.test/page/index-mobile.html', test_file('/page/', $iphone, [], ['mobile' => true]), 'mobile : fichier à part si le réglage est actif');
test_same('exemple.test/page/index.html', test_file('/page/', ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh)'], [], ['mobile' => true]), 'ordinateur avec le réglage « mobile »');
test_same('exemple.test/page/index-https-mobile-noslash.html', test_file('/page', $iphone + ['HTTPS' => 'on'], [], ['mobile' => true]), 'https, mobile et sans barre finale');

/* ---------- Paramètres de l'adresse ---------- */

test_same('exemple.test/page/index.html', test_file('/page/?utm_source=lettre&utm_medium=email'), 'paramètres utm_* : même page');
test_same('exemple.test/page/index.html', test_file('/page/?gclid=abc&FBCLID=def&UTM_Campaign=x'), 'paramètres de suivi des réglages, sans tenir compte de la casse');
test_same('exemple.test/page/index.html', test_file('/page/?'), 'point d\'interrogation seul');
test_same('', test_file('/page/?p=12'), 'autre paramètre : pas de cache');
test_same('', test_file('/page/?utm_source=x&s=recherche'), 'paramètre de suivi et autre paramètre : pas de cache');
test_same('', test_file('/?s=recherche'), 'recherche : pas de cache');

/* ---------- Visites jamais mises en cache ---------- */

test_same('', test_file('/page/', ['REQUEST_METHOD' => 'POST']), 'requête POST');
test_same('', test_file('/page/', ['REQUEST_METHOD' => 'PURGE']), 'autre méthode');
test_same('', test_file('/page/', ['REQUEST_METHOD' => 'GET /']), 'méthode mal formée');
test_same('', test_file('/page/', [], ['wordpress_logged_in_abc123' => 'x']), 'visiteur connecté');
test_same('', test_file('/page/', [], ['wp-postpass_abc123' => 'x']), 'page protégée par mot de passe déverrouillée');
test_same('', test_file('/page/', [], ['comment_author_abc123' => 'x']), 'visiteur qui a commenté');
test_same('', test_file('/page/', [], ['woocommerce_items_in_cart' => '1']), 'panier rempli');
test_same('exemple.test/page/index.html', test_file('/page/', [], ['tarteaucitron' => 'x', '_ga' => 'y']), 'cookies sans rapport : cache');

/* ---------- Nom de domaine ---------- */

test_same('exemple.test/page/index.html', test_file('/page/', ['HTTP_HOST' => 'EXEMPLE.TEST']), 'nom de domaine en majuscules');
foreach ([
    'autre domaine'              => 'autre.test',
    'sous-domaine'               => 'www.exemple.test',
    'domaine suivi d\'un port'   => 'exemple.test:8080',
    'domaine suivi d\'un chemin' => 'exemple.test/../../autre',
    'remontée de dossiers'       => '../../../etc',
    'caractère nul'              => "exemple.test\0.autre.test",
    'espace'                     => 'exemple.test autre.test',
    'vide'                       => '',
] as $label => $host) {
    test_same('', test_file('/page/', ['HTTP_HOST' => $host]), 'nom de domaine refusé : ' . $label);
}
test_same('exemple.test_8080/page/index.html', test_file('/page/', ['HTTP_HOST' => 'exemple.test:8080'], [], ['host' => 'exemple.test:8080']), 'site sur un port : dossier « exemple.test_8080 »');

/* ---------- Adresses inhabituelles : jamais en cache, jamais hors du dossier ---------- */

foreach ([
    'remontée de dossiers'          => '/a/../../../wp-config',
    'remontée en fin d\'adresse'    => '/a/..',
    'deux points dans un nom'       => '/a..b/',
    'double barre'                  => '/a//b/',
    'double barre au début'         => '//autre.test/page/',
    'barre inversée'                => '/a\\..\\b/',
    'espace'                        => '/a b/',
    'balise'                        => '/<script>/',
    'guillemet'                     => '/a"b/',
    'caractère nul'                 => "/a\0b/",
    'retour à la ligne'             => "/a\nb/",
    'accent non encodé'             => '/café/',
    'fichier PHP'                   => '/index.php',
    'fichier PHP en majuscules'     => '/dossier/fichier.PHP',
    'administration'                => '/wp-admin/',
    'administration, sans barre'    => '/wp-admin',
    'fichiers de WordPress'         => '/wp-includes/js/jquery.js',
    'API REST'                      => '/wp-json/wp/v2/posts',
    'API REST en majuscules'        => '/WP-JSON/wp/v2/posts',
    'adresse complète'              => 'https://exemple.test/page/',
    'sans barre au début'           => 'page/',
    'vide'                          => '',
] as $label => $uri) {
    test_same('', test_file($uri), 'adresse refusée : ' . $label);
}
// Une remontée encodée n'est pas décodée : c'est un nom de dossier comme un autre, sous le dossier du site
test_same('exemple.test/%2e%2e/%2e%2e/x/index.html', test_file('/%2e%2e/%2e%2e/x/'), '« %2e%2e » reste un nom de dossier, sans remonter');
test_same('exemple.test/a%2Fb/index.html', test_file('/a%2Fb/'), '« %2F » reste dans le nom, sans créer de sous-dossier');
test_same('exemple.test/wp-administration/index.html', test_file('/wp-administration/'), 'une page dont le nom commence par « wp-admin » est mise en cache');

/* ---------- Adresses exclues dans les réglages ---------- */

test_same('', test_file('/panier/'), 'adresse exclue');
test_same('', test_file('/panier'), 'adresse exclue, sans barre finale');
test_same('', test_file('/panier/etape-2/'), 'sous-page d\'une adresse exclue');
test_same('', test_file('/Mon-Compte/commandes/'), 'exclusion sans tenir compte de la casse');
test_same('exemple.test/paniers-garnis/index.html', test_file('/paniers-garnis/'), 'une adresse qui commence pareil n\'est pas exclue');
test_same('exemple.test/boutique/panier/index.html', test_file('/boutique/panier/'), 'l\'exclusion vaut pour le début de l\'adresse');
test_same('', test_file('/a.b/', [], [], ['exclude' => ['/a.b/']]), 'exclusion avec un point');
test_same('exemple.test/aXb/index.html', test_file('/aXb/', [], [], ['exclude' => ['/a.b/']]), 'le point d\'une exclusion n\'est pas un joker');

/* ---------- Multisite ---------- */

$site2 = ['path' => '/site2/', 'dir' => 'exemple.test-2'];
test_same('exemple.test-2/site2/page/index.html', test_file('/site2/page/', [], [], $site2), 'multisite en sous-dossiers : dossier du site');
test_same('exemple.test-2/site2/index-noslash.html', test_file('/site2', [], [], $site2), 'multisite : accueil du site sans barre finale');
test_same('', test_file('/page/', [], [], $site2), 'multisite : adresse d\'un autre site');
test_same('', test_file('/site22/page/', [], [], $site2), 'multisite : « /site22 » n\'est pas « /site2 »');
test_same('exemple.test/page/index.html', test_file('/page/', [], [], ['dir' => '../../autre']), 'réglage « dir » mal formé : dossier du nom de domaine');

proc_terminate($process);

/* ---------- Fonctions qui ne dépendent pas de la visite ---------- */

test_same(['exemple.test', 'exemple.test_8080', '', '', ''], [
    haptic_cache_host_dir('exemple.test'),
    haptic_cache_host_dir('exemple.test:8080'),
    haptic_cache_host_dir('../autre'),
    haptic_cache_host_dir('exemple.test/x'),
    haptic_cache_host_dir('EXEMPLE.test'),
], 'dossier d\'un nom de domaine');
test_same('', haptic_cache_site_config_file('../autre', '/'), 'multisite : pas de fichier de réglages pour un nom de domaine mal formé');
test_same(WP_CONTENT_DIR . '/cache/optimizr/sites/exemple.test/' . md5('/site2/') . '.php', haptic_cache_site_config_file('exemple.test', '/site2/'), 'multisite : fichier de réglages d\'un site');

$_SERVER['HTTP_HOST'] = 'Exemple.TEST:8080';
test_same('exemple.test:8080', haptic_cache_server_var('HTTP_HOST', 'host'), 'nom de domaine lu en minuscules');
$_SERVER['SERVER_PORT'] = '443; rm';
test_same('', haptic_cache_server_var('SERVER_PORT', 'int'), 'valeur qui n\'est pas un nombre : écartée, pas réécrite');
$_SERVER['HTTP_USER_AGENT'] = "Navigateur <script>alert(1)</script>\r\nX-Injecte: oui";
test_same('Navigateur alert(1) X-Injecte: oui', haptic_cache_server_var('HTTP_USER_AGENT'), 'texte : balises et retours à la ligne retirés');
$_SERVER['HTTP_HOST'] = ['tableau'];
test_same('', haptic_cache_server_var('HTTP_HOST', 'host'), 'valeur qui n\'est pas un texte');
$_COOKIE = ['wordpress_logged_in_abc' => 'x', "nom\nbizarre<>" => 'y'];
test_same(['wordpress_logged_in_abc', 'nombizarre'], haptic_cache_cookie_names(), 'noms de cookies nettoyés');

if ($GLOBALS['test_failed'] > 0) {
    echo $GLOBALS['test_failed'] . ' vérification(s) en échec sur ' . $GLOBALS['test_count'] . ".\n";
    exit(1);
}
echo 'cache-paths : ' . $GLOBALS['test_count'] . " vérifications réussies.\n";
