<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Accès direct aux fichiers par l'API Filesystem de WordPress (sitemap, robots.txt, clé IndexNow, journal).
 * Défini ici car ce fichier est chargé partout, uninstall.php compris.
 */
function haptic_filesystem()
{
    static $fs = null;
    if ($fs === null) {
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
        $fs = new WP_Filesystem_Direct(null);
    }
    return $fs;
}

/**
 * Passage du préfixe « hpt_ » (versions 2.x) à « haptic_ » (3.0) : réglages, métadonnées et tâches planifiées
 * sont renommés sur place, une seule fois. Appelé au chargement du plugin, avant tout module (qui lirait
 * sinon des réglages vides), et par la suppression du plugin pour un site resté en 2.x.
 */
function haptic_migrate_legacy_prefix()
{
    global $wpdb;

    if (get_option('haptic_optimizr_version') !== false || get_option('hpt_optimizr_version') === false) {
        return;
    }

    // Options : renommées sans être réécrites (valeur et chargement automatique conservés).
    // Outils développeur retirés en 3.0 : leurs réglages disparaissent.
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name IN ('hpt_debug_mode', 'hpt_dev_mode')"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- migration ponctuelle, sans cache à utiliser
    $legacy = $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'hpt\\_%'");
    foreach ($legacy as $name) {
        $new = 'haptic_' . substr($name, 4);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        if ($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", $new))) {
            $wpdb->delete($wpdb->options, ['option_name' => $name]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        } else {
            $wpdb->update($wpdb->options, ['option_name' => $new], ['option_name' => $name]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }
    // Caches temporaires (verrous de connexion, jeton…) : recréés au besoin sous le nouveau nom
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_hpt\\_%' OR option_name LIKE '\\_transient\\_timeout\\_hpt\\_%'");

    // Métadonnées des contenus (SEO) et des comptes (adresses IP connues)
    foreach (['noindex', 'og_title', 'og_desc', 'og_image'] as $key) {
        $wpdb->update($wpdb->postmeta, ['meta_key' => '_haptic_' . $key], ['meta_key' => '_hpt_' . $key]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
    }
    if (!is_multisite() || is_main_site()) {
        $wpdb->update($wpdb->usermeta, ['meta_key' => 'haptic_sec_known_ips'], ['meta_key' => 'hpt_sec_known_ips']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
    }

    // Tâches planifiées : même date, mêmes arguments, nouveau nom de hook
    $crons = _get_cron_array();
    if (is_array($crons)) {
        foreach ($crons as $timestamp => $hooks) {
            foreach ((array) $hooks as $hook => $events) {
                if (strpos($hook, 'hpt_') === 0) {
                    $new = 'haptic_' . substr($hook, 4);
                } elseif (strpos($hook, 'haptic_GPT_') === 0) {
                    $new = 'haptic_' . substr($hook, 11);
                } else {
                    continue;
                }
                foreach ($events as $key => $event) {
                    $crons[$timestamp][$new][$key] = $event;
                }
                unset($crons[$timestamp][$hook]);
            }
        }
        _set_cron_array($crons);
    }

    wp_cache_flush();
}
haptic_migrate_legacy_prefix();

/**
 * Activation. Sur un multisite, une activation « pour le réseau » ne prépare que le site d'où elle est lancée :
 * tout le reste (tables, tâches planifiées, sitemap) se met en place à la première visite de chaque site.
 *
 * @param bool $network_wide Activation pour tout le réseau (multisite).
 */
function haptic_options_activate($network_wide = false)
{
    // Extensions (Optimizr Pro) : fichiers à republier (sitemap, clé IndexNow)
    do_action('haptic_activate');
    // Première activation : l'assistant de configuration s'ouvre (WordPress confirme déjà l'activation).
    // Pas depuis l'administration du réseau : l'assistant règle un site, pas le réseau.
    if (!$network_wide) {
        haptic_onboarding_schedule_redirect();
    }
}

/**
 * Le site courant gère-t-il les fichiers communs à toute l'installation (.htaccess à la racine, wp-config.php,
 * wp-content/advanced-cache.php, wp-content/cache/optimizr) ? Toujours sur un site simple ; sur un multisite,
 * seulement le site principal du réseau : un autre site ne doit ni les écrire ni les retirer pour ses voisins.
 */
function haptic_owns_shared_files()
{
    return !is_multisite() || is_main_site();
}

/**
 * Désactivation. Sur un multisite, une désactivation « pour le réseau » nettoie chaque site ;
 * WordPress n'appelle cette fonction qu'une fois, sur le site d'où elle est lancée.
 *
 * @param bool $network_wide Désactivation pour tout le réseau (multisite).
 */
function haptic_options_deactivate($network_wide = false)
{
    if ($network_wide && is_multisite()) {
        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site_id) {
            switch_to_blog($site_id);
            haptic_options_deactivate_site();
            restore_current_blog();
        }
        return;
    }

    haptic_options_deactivate_site();
}

/**
 * Fichiers générés par Optimizr ou Optimizr Pro pour le site courant (sitemap, robots.txt, clé IndexNow,
 * règle .htaccess) et tâches planifiées : supprimés à la désactivation, même si Optimizr Pro a été retiré avant.
 */
function haptic_options_deactivate_site()
{
    do_action('haptic_deactivate');

    haptic_sitemap_delete_files();
    haptic_robots_txt_delete_file();

    // Tâche du suivi des conversions : retirée ici aussi, le module Cookies & RGPD (qui la retire sur
    // haptic_deactivate) pouvant ne pas être chargé pour le site d'où la désactivation est lancée
    wp_clear_scheduled_hook('haptic_tracking_cleanup');

    // Fichier de clé IndexNow à la racine du site
    $key = get_option('haptic_indexnow_key');
    if ($key && is_file(ABSPATH . $key . '.txt')) {
        wp_delete_file(ABSPATH . $key . '.txt');
    }

    // Règle « pas de PHP dans les médias » du module Sécurité
    $htaccess = trailingslashit(wp_upload_dir()['basedir']) . '.htaccess';
    if (wp_is_writable($htaccess)) {
        require_once ABSPATH . 'wp-admin/includes/misc.php';
        insert_with_markers($htaccess, 'Optimizr', []);
    }
}

/*
 * Multisite : WordPress envoie « mot de passe perdu » et les liens de réinitialisation vers la page de connexion du
 * site principal (network_site_url()). Quand celui-ci la masque (adresse de connexion personnalisée du module
 * Sécurité), ces liens tomberaient sur une page introuvable depuis les autres sites : ils restent sur le site
 * courant, dont la page de connexion (la sienne, masquée ou non) sait faire la même chose.
 * Toujours chargé : vaut aussi pour un site du réseau dont le module Sécurité est désactivé.
 */
add_filter('network_site_url', function ($url, $path, $scheme) {
    if (!is_multisite() || is_main_site() || strpos($url, 'wp-login.php') === false
        || (string) get_blog_option(get_main_site_id(), 'haptic_sec_login_slug', '') === '') {
        return $url;
    }
    $parts = explode('?', $url, 2);
    return site_url('wp-login.php', $scheme) . (isset($parts[1]) ? '?' . $parts[1] : '');
}, 5, 3);

/*
 * Multisite, suppression d'un site du réseau : WordPress ne supprime que ses propres tables.
 * Celles d'Optimizr et d'Optimizr Pro pour ce site (redirections, pages introuvables, conversions) le sont aussi.
 */
add_filter('wpmu_drop_tables', function ($tables, $site_id) {
    global $wpdb;
    $prefix = $wpdb->get_blog_prefix($site_id);
    foreach (['optimizr_redirects', 'optimizr_404', 'optimizr_conversions'] as $name) {
        $tables[] = $prefix . $name;
    }
    return $tables;
}, 10, 2);

/** Marqueur présent dans chaque fichier de sitemap généré par Optimizr. */
define('HAPTIC_SITEMAP_MARKER', '<!-- Généré par Optimizr -->');

/**
 * Le fichier a-t-il été généré par Optimizr ? (évite de supprimer un sitemap d'une autre origine)
 */
function haptic_sitemap_is_ours($path)
{
    if (!is_file($path)) {
        return false;
    }
    $head = (string) file_get_contents($path, false, null, 0, 300);
    return strpos($head, HAPTIC_SITEMAP_MARKER) !== false;
}

/** Supprime les fichiers de sitemap générés par Optimizr à la racine du site. */
function haptic_sitemap_delete_physical_files()
{
    // Multisite : la racine est commune au réseau, seul le site principal y retire un ancien sitemap d'Optimizr
    if (!haptic_owns_shared_files()) {
        return;
    }
    $paths = array_merge([ABSPATH . 'sitemap.xml'], (array) glob(ABSPATH . 'sitemap-*.xml'));
    foreach ($paths as $path) {
        if (haptic_sitemap_is_ours($path)) {
            wp_delete_file($path);
        }
    }
}

/**
 * Supprime les fichiers de sitemap générés, leur copie en cache et les tâches planifiées.
 * Appelé à la désactivation du plugin ou du module SEO : aucun sitemap périmé ne reste en ligne.
 */
function haptic_sitemap_delete_files()
{
    haptic_sitemap_delete_physical_files();
    delete_transient('haptic_sitemap_cache');

    wp_clear_scheduled_hook('haptic_daily_sitemap_cron');
    wp_clear_scheduled_hook('haptic_sitemap_regenerate');
}

// Désactivation du module SEO depuis le tableau de bord
add_action('update_option_haptic_modules', function ($old, $new) {
    if (is_array($new) && empty($new['seo'])) {
        haptic_sitemap_delete_files();
    }
}, 10, 2);
add_action('add_option_haptic_modules', function ($option, $value) {
    if (is_array($value) && empty($value['seo'])) {
        haptic_sitemap_delete_files();
    }
}, 10, 2);

/* ---------- robots.txt écrit par le bouton de l'onglet SEO ---------- */

/**
 * Le robots.txt à la racine est-il celui qu'Optimizr a écrit, sans modification depuis ?
 * (empreinte du contenu enregistrée à l'écriture)
 */
function haptic_robots_txt_is_ours()
{
    $hash = (string) get_option('haptic_robots_txt_hash', '');
    $path = ABSPATH . 'robots.txt';

    return $hash !== '' && is_file($path) && hash_equals($hash, md5((string) file_get_contents($path)));
}

/**
 * Supprime le robots.txt écrit par Optimizr, s'il n'a pas été modifié depuis.
 * Appelé à la désactivation et à la suppression du plugin : un fichier d'une autre origine est conservé.
 */
function haptic_robots_txt_delete_file()
{
    // Multisite : le robots.txt de la racine est commun au réseau, un autre site que le principal n'y touche pas
    if (!haptic_owns_shared_files()) {
        delete_option('haptic_robots_txt_hash');
        return;
    }
    // Suppression impossible : l'empreinte est gardée pour un nouvel essai à la suppression du plugin
    if (haptic_robots_txt_is_ours()) {
        wp_delete_file(ABSPATH . 'robots.txt');
        if (file_exists(ABSPATH . 'robots.txt')) {
            return;
        }
    }

    delete_option('haptic_robots_txt_hash');
}

/**
 * Migrations exécutées une seule fois après une mise à jour du plugin.
 */
function haptic_options_maybe_upgrade()
{
    $installed = get_option('haptic_optimizr_version', '0');

    if (version_compare($installed, HAPTIC_OPTIMIZR_VERSION, '>=')) {
        return;
    }

    if (version_compare($installed, '2.0', '<')) {
        // Avant la 2.0, ces cases n'avaient aucun effet : les balises étaient toujours affichées
        update_option('haptic_enable_seo', 1);
        update_option('haptic_enable_opengraph', 1);
    }

    if (version_compare($installed, '2.0.0-beta.3', '<') && function_exists('haptic_seo_cleanup_saved_meta')) {
        haptic_seo_cleanup_saved_meta();
    }

    if (version_compare($installed, '2.0.0-beta.4', '<')) {
        // Ancien journal public du sitemap, remplacé par un historique en base
        if (is_file(HAPTIC_OPTIMIZR_PATH . 'functions/seo/sitemap.log')) {
            wp_delete_file(HAPTIC_OPTIMIZR_PATH . 'functions/seo/sitemap.log');
        }

        // Ancien plan du site HTML statique, remplacé par le shortcode [optimizr_plan_du_site]
        $html = ABSPATH . 'sitemap.html';
        if (is_file($html)) {
            $content = (string) file_get_contents($html, false, null, 0, 2000);
            if (strpos($content, '<title>Plan du site</title>') !== false && strpos($content, 'bootstrap.min.css') !== false) {
                wp_delete_file($html);
            }
        }

        // Sitemap régénéré avec les nouvelles règles (exclusions, page d'accueil)
        if (function_exists('haptic_write_sitemap_to_file')) {
            haptic_write_sitemap_to_file(_x('plugin update', 'sitemap generation trigger', 'optimizr'));
        }
    }

    if (version_compare($installed, '2.4.1', '<')) {
        // Journal des 404 : adresses enregistrées avec leur requête (« ?… »), qui pouvaient contenir des données personnelles
        global $wpdb;
        // Table du module Redirections, propre à Optimizr Pro depuis 5.0 : nom écrit en entier.
        // Seulement si la table existe : un site neuf (nouveau site d'un réseau multisite, par exemple) n'en a pas encore
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lecture unique, pendant une migration
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'optimizr_404'))) === $wpdb->prefix . 'optimizr_404') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- migration unique sur une table propre au plugin
            $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE path LIKE %s', $wpdb->prefix . 'optimizr_404', '%?%'));
        }

        // Ancien journal de debug public (logs/ du plugin), supprimé depuis :
        // une mise à jour manuelle (FTP, git) le laisse en place
        if (is_file(HAPTIC_OPTIMIZR_PATH . 'logs/debug.log')) {
            wp_delete_file(HAPTIC_OPTIMIZR_PATH . 'logs/debug.log');
        }
        if (is_dir(HAPTIC_OPTIMIZR_PATH . 'logs')) {
            haptic_filesystem()->rmdir(HAPTIC_OPTIMIZR_PATH . 'logs');
        }
    }

    if (version_compare($installed, '2.4.1', '<') && is_multisite()) {
        // Ancien sitemap commun à tout le réseau : il masquerait celui de chaque site, désormais servi par WordPress
        haptic_sitemap_delete_physical_files();
    }

    if (version_compare($installed, '2.4.1', '<') && !is_multisite() && get_option('haptic_robots_txt_hash') === false) {
        // robots.txt écrit par le bouton d'une version précédente, sans empreinte : reconnu comme celui d'Optimizr
        // s'il est identique au réglage (inchangé depuis), comme ceux écrits désormais (cf. haptic_robots_txt_is_ours())
        $robots = (string) get_option('haptic_custom_robots_txt', '');
        if (trim($robots) !== '' && is_file(ABSPATH . 'robots.txt') && hash_equals(md5($robots), md5((string) file_get_contents(ABSPATH . 'robots.txt')))) {
            update_option('haptic_robots_txt_hash', md5($robots), false);
        }
    }

    if (version_compare($installed, '3.0.0', '<')) {
        // Journal de debug des outils développeur, retirés en 3.0
        $log_dir = trailingslashit(wp_upload_dir(null, false)['basedir']) . 'optimizr-logs';
        if (is_dir($log_dir)) {
            haptic_filesystem()->rmdir($log_dir, true);
        }
    }

    if (version_compare($installed, '4.0.0', '<') && !haptic_is_pro()) {
        // Sitemap, IndexNow, SEO local, pages spéciales et Assistant IA passent dans Optimizr Pro (4.0) :
        // sans lui, le sitemap ne serait plus régénéré, il est retiré plutôt que laissé périmé.
        // Optimizr Pro le republie à son activation ; les réglages restent en base.
        haptic_sitemap_delete_files();
    }

    if (version_compare($installed, '4.0.4', '<') && get_option('haptic_update_channel') !== false) {
        // Choix du canal de mise à jour retiré : tous les sites suivent la branche « stable »
        delete_option('haptic_update_channel');
        delete_site_option('external_updates-optimizr');
        delete_site_option('external_updates-optimizr-pro');
    }

    if (version_compare($installed, '6.0.0', '<')) {
        // Mises à jour depuis GitHub retirées (Plugin Update Checker) : état mis en cache et jeton d'accès
        delete_site_option('external_updates-optimizr');
        delete_site_option('external_updates-optimizr-pro');
        delete_transient('optimizr_github_token');
    }

    if (version_compare($installed, '7.36.0', '<') && get_option('haptic_option_enable_tarteaucitron') && get_option('haptic_option_google_consent_mode') === false) {
        // Bandeau déjà en service : le site garde le mode de consentement Google qu'il avait (avancé, le seul avant
        // la 7.36.0). Les nouveaux sites partent en mode basique.
        update_option('haptic_option_google_consent_mode', 'advanced');
    }

    update_option('haptic_optimizr_version', HAPTIC_OPTIMIZR_VERSION);
}
// Sur init (tard) : types de contenu et shortcodes chargés, nécessaires pour comparer les extraits
add_action('init', 'haptic_options_maybe_upgrade', 99);

// Chemin sans « .. » : plugin_basename() ne le résout pas, et le hook ne correspondrait à aucune extension.
// dirname() plutôt que HAPTIC_OPTIMIZR_FILE : uninstall.php charge ce fichier sans le fichier principal du plugin.
register_activation_hook(dirname(__DIR__) . '/optimizr.php', 'haptic_options_activate');
register_deactivation_hook(dirname(__DIR__) . '/optimizr.php', 'haptic_options_deactivate');
