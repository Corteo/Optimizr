<?php

/**
 * Plugin Name: Optimizr
 * Plugin URI: https://optimizr.fr/
 * Update URI: https://github.com/Corteo/Optimizr
 * Description: Cookie consent (Tarteaucitron), SEO meta tags, login protection, page cache and maintenance tools in a single settings page, enabled module by module.
 * Version: 7.35.1
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Haptic
 * Author URI: https://alexandrevergnaud.fr/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: optimizr
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

// Doit rester synchronisé avec l'en-tête "Version" ci-dessus (SemVer, cf. README.md)
define('HAPTIC_OPTIMIZR_VERSION', '7.35.1');
define('HAPTIC_OPTIMIZR_FILE', __FILE__);
define('HAPTIC_OPTIMIZR_PATH', plugin_dir_path(__FILE__));
define('HAPTIC_OPTIMIZR_URL', plugin_dir_url(__FILE__));
// Page de présentation d'Optimizr Pro (lien du tableau de bord)
define('HAPTIC_OPTIMIZR_PRO_INFO_URL', 'https://optimizr.hapticstudio.fr/tarifs/');
// Hook de la page d'options (menu de premier niveau, cf. functions/admin-ui.php)
define('HAPTIC_OPTIMIZR_ADMIN_HOOK', 'toplevel_page_haptic-options');

// Traductions fournies avec le plugin (languages/) : français pour les sites installés depuis GitHub.
// La version WordPress.org n'en contient pas et ne charge rien elle-même (lignes retirées par bin/build-wporg.sh) :
// WordPress y charge les traductions de translate.wordpress.org.
add_action('init', function () { // build:github-only
    load_plugin_textdomain('optimizr', false, dirname(plugin_basename(HAPTIC_OPTIMIZR_FILE)) . '/languages'); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- version GitHub seulement (build:github-only)
}, 0); // build:github-only

// Plugin core includes (activation, admin UI, assets)
require_once(__DIR__ . '/functions/activation.php');
require_once(__DIR__ . '/functions/admin-ui.php');
require_once(__DIR__ . '/functions/dashboard.php');
// Widget « Optimizr » du tableau de bord de WordPress (option de l'onglet Outils)
require_once(__DIR__ . '/functions/dashboard-widget.php');
// Menu « Optimizr » de la barre d'administration (front et administration)
require_once(__DIR__ . '/functions/admin-bar.php');
// Barre flottante qui remplace la barre d'administration sur le site (option de l'onglet Outils)
require_once(__DIR__ . '/functions/toolbar.php');
require_once(__DIR__ . '/functions/assets.php');
// Fichiers du cache (advanced-cache.php, .htaccess) : retirés à la désactivation du module comme du plugin
require_once(__DIR__ . '/functions/cache-files.php');

require_once(__DIR__ . '/functions/tabs.php');
require_once(__DIR__ . '/functions/tools.php');
require_once(__DIR__ . '/functions/secrets.php');
require_once(__DIR__ . '/functions/migration.php');
// Multisite : écran Optimizr de l'administration du réseau (vue des sites, copie des réglages)
if (is_multisite()) {
    require_once(__DIR__ . '/functions/network.php');
}
// Mises à jour depuis les releases GitHub : version GitHub seulement, retiré par bin/build-wporg.sh (.distignore et ligne ci-dessous)
require_once(__DIR__ . '/functions/github-updates.php'); // build:github-only
require_once(__DIR__ . '/functions/audit.php');
require_once(__DIR__ . '/functions/uninstall.php');
require_once(__DIR__ . '/functions/uninstall-admin.php');
require_once(__DIR__ . '/functions/onboarding.php');
require_once(__DIR__ . '/functions/media-panel.php');
// Assistant campagnes (suivi Google et Meta) : toujours disponible, il active le module Cookies & RGPD
require_once(__DIR__ . '/functions/campaigns.php');
// Mise en page des e-mails envoyés par Optimizr (code de connexion, alertes de sécurité)
require_once(__DIR__ . '/functions/mail-template.php');
// Bouton « Donner mon avis » de la page d'options : retour envoyé par email à l'auteur
require_once(__DIR__ . '/functions/feedback.php');

// Modules activables depuis le tableau de bord (cf. haptic_modules())
if (haptic_is_module_active('emails')) {
    require_once(__DIR__ . '/functions/mails.php');
}
if (haptic_is_module_active('thumbnails')) {
    require_once(__DIR__ . '/functions/thumbnails.php');
    require_once(__DIR__ . '/functions/images.php');
}
if (haptic_is_module_active('cookies')) {
    require_once(__DIR__ . '/functions/cookies.php');
    require_once(__DIR__ . '/functions/conversions.php');
    require_once(__DIR__ . '/functions/conversions-optin.php');
    require_once(__DIR__ . '/functions/tracking.php');
}
if (haptic_is_module_active('security')) {
    require_once(__DIR__ . '/functions/security.php');
    require_once(__DIR__ . '/functions/security-2fa.php');
    require_once(__DIR__ . '/functions/security-2fa-profile.php');
    require_once(__DIR__ . '/functions/security-welcome.php');
    require_once(__DIR__ . '/functions/security-admin.php');
    // Désactivation des commentaires (carte « Commentaires » de l'onglet Sécurité)
    require_once(__DIR__ . '/functions/security-comments.php');
}
if (haptic_is_module_active('seo')) {
    require_once(__DIR__ . '/functions/seo/seo.php');
}
if (haptic_is_module_active('cache')) {
    require_once(__DIR__ . '/functions/cache.php');
}

/*
 * Extensions d'Optimizr (Optimizr Pro) : chargées ici, une fois le cœur et ses modules en place.
 * Une extension chargée avant Optimizr (ordre alphabétique des dossiers) s'y accroche avec add_action().
 */
do_action('haptic_loaded');
