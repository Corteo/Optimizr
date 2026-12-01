<?php

if (!defined('ABSPATH')) {
    exit;
}

/*
 * Mises à jour de la version GitHub d'Optimizr, depuis les releases publiques du dépôt.
 *
 * WordPress interroge la dernière release (tag vX.Y.Z, archive optimizr-X.Y.Z.zip dont le dossier racine est
 * « optimizr ») et la propose dans Tableau de bord › Mises à jour et Extensions, comme une mise à jour classique
 * (mises à jour automatiques comprises). Aucune licence, aucun compte, aucune donnée du site envoyée : une seule
 * requête anonyme à l'API GitHub, mise en cache 12 heures (relue plus tôt sur les écrans Mises à jour et Extensions).
 *
 * L'en-tête « Update URI » d'optimizr.php (WordPress 5.8) dit à WordPress que cette extension se met à jour depuis
 * GitHub, et non depuis WordPress.org. Sans lui, WordPress.org répond pour toute extension dont le dossier s'appelle
 * « optimizr » : si une autre extension y était publiée sous ce nom, ses mises à jour seraient proposées, puis
 * installées, à la place d'Optimizr. Avec lui, WordPress.org ne répond plus pour cette extension, et WordPress
 * demande la mise à jour au filtre update_plugins_github.com, déclaré ici. Par précaution, une réponse de
 * WordPress.org qui arriverait malgré tout est retirée (haptic_github_apply_release()).
 *
 * Ce fichier et l'en-tête n'existent que dans la version GitHub : bin/build-wporg.sh retire le fichier (.distignore),
 * la ligne qui le charge (marquée build:github-only) et l'en-tête, car WordPress.org interdit les mises à jour
 * venant d'ailleurs. Le jour où Optimizr est publié sur WordPress.org, les sites installés depuis GitHub y passent
 * par une dernière release GitHub faite de la version WordPress.org (sans l'en-tête ni ce fichier).
 *
 * Filtre haptic_github_updates_enabled (booléen) pour le couper.
 */

define('HAPTIC_OPTIMIZR_GITHUB_REPO', 'Corteo/Optimizr');

/** Valeur de l'en-tête « Update URI » d'optimizr.php : l'identifiant de l'extension pour les mises à jour. */
define('HAPTIC_OPTIMIZR_UPDATE_URI', 'https://github.com/' . HAPTIC_OPTIMIZR_GITHUB_REPO);

/** Clé du cache de la dernière release (option de site, partagée en multisite). */
define('HAPTIC_OPTIMIZR_GITHUB_CACHE', 'haptic_github_release');

/** Mises à jour depuis GitHub actives ? */
function haptic_github_updates_enabled()
{
    return (bool) apply_filters('haptic_github_updates_enabled', true);
}

/**
 * Délai accordé à GitHub pour répondre, en secondes. Dans une tâche planifiée, personne n'attend : 10 secondes.
 * Sur un écran de l'administration, la lecture retarde l'affichage : 5 secondes, pour qu'un GitHub lent ne bloque
 * pas l'écran Extensions.
 */
function haptic_github_timeout()
{
    return wp_doing_cron() ? 10 : 5;
}

/**
 * Dernière release publiée sur GitHub (ni brouillon ni pré-version), avec son archive.
 *
 * @param bool|int $force true : ignorer le cache ; nombre : âge maximal du cache accepté, en secondes.
 * @return array|null version, package, url, notes, published ; null si aucune release exploitable.
 */
function haptic_github_latest_release($force = false)
{
    $cached = get_site_transient(HAPTIC_OPTIMIZR_GITHUB_CACHE);
    if (is_array($cached) && $force !== true) {
        // Cache écrit avant la 7.29.1 : pas d'heure de lecture, il est tenu pour ancien
        $age = time() - (int) ($cached['time'] ?? 0);
        if ($force === false || $age < (int) $force) {
            return $cached['release'] ?? null;
        }
    }

    $response = wp_remote_get('https://api.github.com/repos/' . HAPTIC_OPTIMIZR_GITHUB_REPO . '/releases/latest', [
        'timeout'    => haptic_github_timeout(),
        'headers'    => ['Accept' => 'application/vnd.github+json'],
        // Sans l'adresse du site que WordPress ajoute par défaut
        'user-agent' => 'Optimizr/' . HAPTIC_OPTIMIZR_VERSION,
    ]);

    $release = null;
    $code = wp_remote_retrieve_response_code($response);
    if (!is_wp_error($response) && $code === 200) {
        $release = haptic_github_parse_release(json_decode(wp_remote_retrieve_body($response), true));
    } elseif ($code !== 404 && (!is_wp_error($response) || wp_doing_cron())) {
        // API limitée (60 requêtes par heure et par adresse IP, vite atteintes sur un hébergement mutualisé où des
        // milliers de sites partagent la même adresse) : lecture de la page publique des releases.
        // API injoignable (délai dépassé, pas de réseau) : le secours a toutes les chances d'attendre lui aussi,
        // deux fois. Sur un écran de l'administration, on s'arrête là (5 secondes au pire au lieu de 15) ; la
        // tâche planifiée, que personne n'attend, essaie quand même.
        $release = haptic_github_latest_release_fallback();
    }

    // Rien d'exploitable (échec réseau, limite de l'API, release publiée dont l'archive n'est pas encore envoyée) :
    // nouvel essai dans une heure. Une release connue reste 12 heures.
    set_site_transient(
        HAPTIC_OPTIMIZR_GITHUB_CACHE,
        ['release' => $release, 'time' => time()],
        $release ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS
    );

    return $release;
}

/** Release gardée en cache, sans jamais interroger GitHub (null si le cache est vide ou expiré). */
function haptic_github_cached_release()
{
    $cached = get_site_transient(HAPTIC_OPTIMIZR_GITHUB_CACHE);
    return is_array($cached) && is_array($cached['release'] ?? null) ? $cached['release'] : null;
}

/**
 * Secours quand l'API GitHub ne répond pas : github.com/…/releases/latest redirige vers la page de la dernière
 * release (…/releases/tag/vX.Y.Z), sans la limite horaire de l'API. Le numéro vient de cette adresse, l'archive
 * optimizr-X.Y.Z.zip est vérifiée par une requête HEAD. Les notes de la release ne sont pas lues.
 *
 * @return array|null
 */
function haptic_github_latest_release_fallback()
{
    $base = 'https://github.com/' . HAPTIC_OPTIMIZR_GITHUB_REPO . '/releases/';
    $args = ['timeout' => haptic_github_timeout(), 'redirection' => 0, 'user-agent' => 'Optimizr/' . HAPTIC_OPTIMIZR_VERSION];

    $location = (string) wp_remote_retrieve_header(wp_remote_head($base . 'latest', $args), 'location');
    if (!preg_match('#/releases/tag/(v?(\d+\.\d+\.\d+))$#', $location, $m)) {
        return null;
    }

    $package = $base . 'download/' . $m[1] . '/optimizr-' . $m[2] . '.zip';
    $code = (int) wp_remote_retrieve_response_code(wp_remote_head($package, $args));
    if ($code < 200 || $code >= 400) {
        return null;
    }

    return [
        'version'   => $m[2],
        'package'   => $package,
        'url'       => $base . 'tag/' . $m[1],
        'notes'     => '',
        'published' => '',
    ];
}

/**
 * Release de l'API GitHub ramenée à l'essentiel. Le numéro vient du tag (vX.Y.Z) ou du titre (X.Y.Z), l'archive
 * doit s'appeler optimizr-X.Y.Z.zip (workflow Release) : sinon la release est ignorée.
 *
 * @param mixed $data Réponse décodée de /releases/latest.
 * @return array|null
 */
function haptic_github_parse_release($data)
{
    if (!is_array($data) || !empty($data['draft']) || !empty($data['prerelease'])) {
        return null;
    }

    $version = '';
    foreach ([$data['tag_name'] ?? '', $data['name'] ?? ''] as $candidate) {
        if (preg_match('/^v?(\d+\.\d+\.\d+)$/', trim((string) $candidate), $m)) {
            $version = $m[1];
            break;
        }
    }
    if ($version === '') {
        return null;
    }

    $package = '';
    foreach ((array) ($data['assets'] ?? []) as $asset) {
        if (is_array($asset) && ($asset['name'] ?? '') === 'optimizr-' . $version . '.zip') {
            $package = (string) ($asset['browser_download_url'] ?? '');
            break;
        }
    }
    if (strpos($package, 'https://github.com/') !== 0) {
        return null;
    }

    return [
        'version'   => $version,
        'package'   => $package,
        'url'       => (string) ($data['html_url'] ?? 'https://github.com/' . HAPTIC_OPTIMIZR_GITHUB_REPO . '/releases'),
        'notes'     => (string) ($data['body'] ?? ''),
        'published' => (string) ($data['published_at'] ?? ''),
    ];
}

/** Cette entrée des données de mise à jour vient-elle de WordPress.org ? (identifiant « w.org/plugins/… ») */
function haptic_github_is_wporg_item($item)
{
    $id = is_object($item) ? (string) ($item->id ?? '') : (is_array($item) ? (string) ($item['id'] ?? '') : '');
    return strpos($id, 'w.org/plugins/') === 0;
}

/** Cette entrée des données de mise à jour est-elle celle de la release GitHub d'Optimizr ? */
function haptic_github_is_our_item($item)
{
    return is_object($item) && strpos((string) ($item->id ?? ''), 'github.com/' . HAPTIC_OPTIMIZR_GITHUB_REPO) !== false;
}

/**
 * Logo affiché par WordPress à côté d'une mise à jour proposée (Tableau de bord › Mises à jour). Pour une extension
 * de WordPress.org, il vient de WordPress.org ; ici, c'est le logo livré avec le plugin (images/optimizr-icon.svg),
 * servi par le site lui-même. WordPress prend dans l'ordre « svg », « 2x », « 1x », « default ».
 *
 * @return array
 */
function haptic_github_icons()
{
    $icon = plugins_url('images/optimizr-icon.svg', HAPTIC_OPTIMIZR_FILE);
    return ['svg' => $icon, 'default' => $icon];
}

/** Données de mise à jour au format attendu par WordPress (transient update_plugins). */
function haptic_github_update_item(array $release)
{
    $basename = plugin_basename(HAPTIC_OPTIMIZR_FILE);
    return (object) [
        'id'            => HAPTIC_OPTIMIZR_UPDATE_URI,
        'slug'          => dirname($basename),
        'plugin'        => $basename,
        'new_version'   => $release['version'],
        'url'           => 'https://github.com/' . HAPTIC_OPTIMIZR_GITHUB_REPO,
        'package'       => $release['package'],
        'requires'      => '6.2',
        'requires_php'  => '7.4',
        'icons'         => haptic_github_icons(),
        'banners'       => [],
        'compatibility' => new stdClass(),
    ];
}

/**
 * Inscrit la release dans les données de mise à jour de WordPress (transient update_plugins) : dans « response »
 * si elle est plus récente que la version installée, dans « no_update » sinon.
 *
 * @param object     $transient Données de mise à jour des extensions.
 * @param array|null $release   Release GitHub.
 * @return object
 */
function haptic_github_apply_release($transient, $release)
{
    $basename = plugin_basename(HAPTIC_OPTIMIZR_FILE);

    // Précaution : la version GitHub ne prend jamais une mise à jour de WordPress.org, où une autre extension
    // pourrait porter le même nom de dossier. L'en-tête « Update URI » l'empêche déjà ; ceci le garantit.
    foreach (['response', 'no_update'] as $list) {
        if (isset($transient->{$list}[$basename]) && haptic_github_is_wporg_item($transient->{$list}[$basename])) {
            unset($transient->{$list}[$basename]);
        }
    }
    if (!$release) {
        return $transient;
    }

    // Version installée : la plus haute entre celle du code chargé et celle que WordPress vient de lire sur le
    // disque. Juste après une mise à jour, le code en mémoire est encore l'ancien : sans cela, la version tout
    // juste installée resterait proposée.
    $installed = HAPTIC_OPTIMIZR_VERSION;
    $checked = is_array($transient->checked ?? null) ? (string) ($transient->checked[$basename] ?? '') : '';
    if ($checked !== '' && version_compare($checked, $installed, '>')) {
        $installed = $checked;
    }

    $item = haptic_github_update_item($release);
    if (version_compare($release['version'], $installed, '>')) {
        $transient->response[$basename] = $item;
        unset($transient->no_update[$basename]);
    } else {
        // Dans no_update, l'extension affiche le lien « Activer les mises à jour automatiques »
        $item->new_version = $installed;
        $item->package = '';
        $transient->no_update[$basename] = $item;
        unset($transient->response[$basename]);
    }

    return $transient;
}

/*
 * Vérification des mises à jour par WordPress, pour une extension dont l'en-tête « Update URI » désigne github.com
 * (filtre de WordPress 5.8, appelé pour chaque extension de ce cas : seule Optimizr est servie ici). GitHub est
 * interrogé si le cache a expiré. WordPress compare lui-même le numéro à la version installée.
 */
add_filter('update_plugins_github.com', function ($update, $plugin_data = [], $plugin_file = '') {
    if ($plugin_file !== plugin_basename(HAPTIC_OPTIMIZR_FILE) || !haptic_github_updates_enabled()) {
        return $update;
    }
    $release = haptic_github_latest_release();
    if (!$release) {
        return $update;
    }
    $item = (array) haptic_github_update_item($release);
    $item['version'] = $release['version'];
    return $item;
}, 10, 3);

// Juste avant l'enregistrement de cette vérification : même release (déjà en cache), et retrait d'une éventuelle
// réponse de WordPress.org. Sert aussi de secours si le filtre ci-dessus n'a pas été appelé.
add_filter('pre_set_site_transient_update_plugins', function ($transient) {
    if (!is_object($transient) || empty($transient->checked) || !haptic_github_updates_enabled()) {
        return $transient;
    }
    return haptic_github_apply_release($transient, haptic_github_latest_release());
});

// Lecture des mises à jour par WordPress : la release en cache y est inscrite à chaque fois, sans interroger
// GitHub. Une release lue après la dernière vérification de WordPress (écrans ci-dessous, console Optimizr)
// apparaît ainsi tout de suite, sans attendre la vérification suivante.
add_filter('site_transient_update_plugins', function ($transient) {
    if (!is_object($transient) || !haptic_github_updates_enabled()) {
        return $transient;
    }
    return haptic_github_apply_release($transient, haptic_github_cached_release());
});

/*
 * Écrans Tableau de bord › Mises à jour et Extensions : GitHub est relu sans attendre les 12 heures du cache.
 * « Vérifier à nouveau » relit toujours ; sinon la lecture date d'au plus 5 minutes sur Mises à jour et d'une heure
 * sur Extensions. WordPress, lui, ne refait pas sa propre vérification dans la minute qui suit la précédente :
 * « Vérifier à nouveau », cliqué juste après l'ouverture de l'écran, ne relisait donc rien.
 */
function haptic_github_refresh_on_screen()
{
    if (!haptic_github_updates_enabled() || !current_user_can('update_plugins')) {
        return;
    }
    if (current_action() === 'load-plugins.php') {
        haptic_github_latest_release(HOUR_IN_SECONDS);
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- simple lecture, comme le fait WordPress sur cet écran
    haptic_github_latest_release(!empty($_GET['force-check']) ? true : 5 * MINUTE_IN_SECONDS);
}
add_action('load-update-core.php', 'haptic_github_refresh_on_screen', 9);
add_action('load-plugins.php', 'haptic_github_refresh_on_screen', 9);

// Fenêtre « Voir les détails » : notes de la release GitHub à la place de la fiche WordPress.org
add_filter('plugins_api', function ($result, $action, $args) {
    $basename = plugin_basename(HAPTIC_OPTIMIZR_FILE);
    if ($action !== 'plugin_information' || !is_object($args) || ($args->slug ?? '') !== dirname($basename) || !haptic_github_updates_enabled()) {
        return $result;
    }

    $updates = get_site_transient('update_plugins');
    $item = is_object($updates) ? ($updates->response[$basename] ?? $updates->no_update[$basename] ?? null) : null;
    if (!haptic_github_is_our_item($item)) {
        return $result;
    }

    $release = haptic_github_latest_release();
    if (!$release) {
        return $result;
    }

    if (!function_exists('get_plugin_data')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $plugin = get_plugin_data(HAPTIC_OPTIMIZR_FILE, false, false);

    return (object) [
        'name'          => 'Optimizr',
        'slug'          => dirname($basename),
        'version'       => $release['version'],
        'author'        => '<a href="https://alexandrevergnaud.fr/">Haptic</a>',
        'homepage'      => 'https://optimizr.hapticstudio.fr/',
        'requires'      => '6.2',
        'requires_php'  => '7.4',
        'last_updated'  => $release['published'],
        'download_link' => $release['package'],
        'sections'      => [
            'description' => wpautop(esc_html($plugin['Description'] ?? '')),
            'changelog'   => haptic_github_markdown_to_html($release['notes']) . '<p><a href="' . esc_url($release['url']) . '" target="_blank" rel="noopener">GitHub</a></p>',
        ],
    ];
}, 10, 3);

/**
 * Notes de release (Markdown de CHANGELOG.md) en HTML simple : titres, listes, gras, code et liens.
 *
 * @param string $markdown
 * @return string HTML échappé.
 */
function haptic_github_markdown_to_html($markdown)
{
    $html = '';
    $in_list = false;
    foreach (preg_split('/\r\n|\r|\n/', (string) $markdown) as $line) {
        $line = rtrim($line);
        $is_item = (bool) preg_match('/^\s*[-*]\s+(.*)$/', $line, $item);
        if ($in_list && !$is_item) {
            $html .= '</ul>';
            $in_list = false;
        }
        if ($line === '') {
            continue;
        }
        if ($is_item) {
            if (!$in_list) {
                $html .= '<ul>';
                $in_list = true;
            }
            $html .= '<li>' . haptic_github_markdown_inline($item[1]) . '</li>';
        } elseif (preg_match('/^#{1,6}\s+(.*)$/', $line, $title)) {
            $html .= '<h4>' . haptic_github_markdown_inline($title[1]) . '</h4>';
        } else {
            $html .= '<p>' . haptic_github_markdown_inline($line) . '</p>';
        }
    }
    if ($in_list) {
        $html .= '</ul>';
    }
    return $html;
}

/** Mise en forme d'une ligne : texte échappé, puis **gras**, `code` et [lien](https://…). */
function haptic_github_markdown_inline($text)
{
    $text = esc_html($text);
    $text = preg_replace('/`([^`]+)`/', '<code>$1</code>', $text);
    $text = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
    return preg_replace_callback('/\[([^\]]+)\]\((https:\/\/[^)\s]+)\)/', function ($m) {
        return '<a href="' . esc_url(html_entity_decode($m[2])) . '" target="_blank" rel="noopener">' . $m[1] . '</a>';
    }, $text);
}

/*
 * Installation : l'archive de la release contient le dossier « optimizr ». Si l'extension est installée sous un autre
 * nom de dossier (zip « Optimizr-main » téléchargé depuis GitHub, par exemple), le dossier extrait reprend ce nom
 * pour que WordPress remplace bien l'extension en place au lieu d'en installer une seconde.
 */
add_filter('upgrader_source_selection', function ($source, $remote_source, $upgrader, $hook_extra = []) {
    global $wp_filesystem;

    $basename = plugin_basename(HAPTIC_OPTIMIZR_FILE);
    if (!is_array($hook_extra) || ($hook_extra['plugin'] ?? '') !== $basename || !is_object($wp_filesystem)) {
        return $source;
    }

    $folder = dirname($basename);
    if ($folder === '.' || basename(untrailingslashit($source)) === $folder) {
        return $source;
    }

    $target = trailingslashit($remote_source) . $folder . '/';
    if (!$wp_filesystem->exists(trailingslashit($source) . 'optimizr.php') || !$wp_filesystem->move($source, $target, true)) {
        return $source;
    }
    return $target;
}, 10, 4);

// Après une mise à jour d'Optimizr, la release en cache est oubliée (le numéro installé a changé). Priorité 9 :
// avant la vérification que WordPress relance lui-même à la fin de la mise à jour (priorité 10).
add_action('upgrader_process_complete', function ($upgrader, $options) {
    $plugins = (array) ($options['plugins'] ?? []);
    if (($options['type'] ?? '') === 'plugin' && in_array(plugin_basename(HAPTIC_OPTIMIZR_FILE), $plugins, true)) {
        delete_site_transient(HAPTIC_OPTIMIZR_GITHUB_CACHE);
    }
}, 9, 2);
