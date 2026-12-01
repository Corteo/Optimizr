<?php

if (!defined('ABSPATH')) {
    exit;
}

/*
 * Clés d'API et jetons chiffrés en base.
 *
 * Une clé d'API (PageSpeed ici ; fournisseurs d'IA, Google Places et Cloudflare dans Optimizr Pro) est un réglage
 * comme un autre, enregistré dans la table des options. En clair, elle se lit dans une sauvegarde de la base, un
 * export SQL ou par une faille d'un autre plugin. Elle est donc chiffrée avant d'être enregistrée, avec une clé
 * tirée des clés de sécurité de wp-config.php, qui ne sont pas dans la base.
 *
 * Le reste du code n'a rien à savoir : get_option() rend la clé en clair, update_option() la chiffre.
 * - lecture : filtre option_{nom} ;
 * - écriture : filtre sanitize_option_{nom}, après la fonction de nettoyage du réglage ;
 * - clés déjà enregistrées en clair : chiffrées à la première page d'administration (haptic_secret_migrate()).
 *
 * Limites, à connaître :
 * - si les clés de sécurité de wp-config.php changent, les clés d'API ne sont plus lisibles : il faut les ressaisir ;
 * - l'export des réglages contient la clé en clair quand on le demande, pour pouvoir l'importer sur un autre site ;
 * - sans OpenSSL sur le serveur, les clés restent en clair, comme avant.
 */

/** Début d'une valeur chiffrée. Une clé d'API ne commence jamais ainsi. */
const HAPTIC_SECRET_PREFIX = 'optimizr-enc-v1:';

/**
 * Réglages chiffrés en base : des textes d'une ligne (clé d'API, jeton). Une extension ajoute les siens par le
 * filtre haptic_secret_options, avant l'action plugins_loaded.
 *
 * @return string[]
 */
function haptic_secret_options()
{
    $options = (array) apply_filters('haptic_secret_options', ['haptic_audit_api_key']);
    return array_values(array_unique(array_filter($options, function ($name) {
        return is_string($name) && $name !== '';
    })));
}

/** Le serveur sait-il chiffrer (OpenSSL avec AES-256-GCM) ? */
function haptic_secret_available()
{
    return function_exists('openssl_encrypt') && function_exists('openssl_get_cipher_methods')
        && in_array('aes-256-gcm', openssl_get_cipher_methods(), true);
}

function haptic_secret_cipher_key()
{
    return hash('sha256', wp_salt('auth') . '|haptic_secret', true);
}

function haptic_secret_is_encrypted($value)
{
    return is_string($value) && strpos($value, HAPTIC_SECRET_PREFIX) === 0;
}

/** Texte chiffré, précédé de HAPTIC_SECRET_PREFIX ; '' si le serveur ne sait pas chiffrer. */
function haptic_secret_encrypt($plain)
{
    if (!haptic_secret_available()) {
        return '';
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt((string) $plain, 'aes-256-gcm', haptic_secret_cipher_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        return '';
    }
    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- stockage binaire du texte chiffré
    return HAPTIC_SECRET_PREFIX . base64_encode($iv . $tag . $cipher);
}

/** Texte déchiffré, ou null (valeur abîmée, ou clés de sécurité de wp-config.php changées depuis l'enregistrement). */
function haptic_secret_decrypt($stored)
{
    if (!haptic_secret_is_encrypted($stored) || !haptic_secret_available()) {
        return null;
    }
    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- lecture du texte chiffré
    $raw = base64_decode(substr($stored, strlen(HAPTIC_SECRET_PREFIX)), true);
    if ($raw === false || strlen($raw) < 29) {
        return null;
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', haptic_secret_cipher_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? null : $plain;
}

/**
 * État en base du réglage lu en dernier : 'encrypted', 'plain' (enregistré avant le chiffrement) ou 'unreadable'
 * (chiffré, mais plus lisible). Noté par haptic_secret_read().
 */
function haptic_secret_state($option, $state = null)
{
    static $states = [];
    if ($state !== null) {
        $states[$option] = $state;
    }
    return $states[$option] ?? '';
}

/** Lecture (filtre option_{nom}) : la valeur en clair, '' si elle n'est plus lisible. */
function haptic_secret_read($value, $option)
{
    if (!is_string($value) || $value === '') {
        return $value;
    }
    if (!haptic_secret_is_encrypted($value)) {
        haptic_secret_state($option, 'plain');
        return $value;
    }
    $plain = haptic_secret_decrypt($value);
    haptic_secret_state($option, $plain === null ? 'unreadable' : 'encrypted');
    return $plain === null ? '' : $plain;
}

/**
 * Écriture, avant la fonction de nettoyage du réglage (filtre sanitize_option_{nom}, priorité 0) : une valeur déjà
 * chiffrée est remise en clair, pour que la fonction de nettoyage voie la vraie clé. WordPress nettoie en effet deux
 * fois un réglage enregistré pour la première fois (update_option() puis add_option()).
 */
function haptic_secret_incoming($value)
{
    if (!is_string($value)) {
        return $value;
    }
    if (haptic_secret_is_encrypted($value)) {
        $value = (string) haptic_secret_decrypt($value);
    }
    return sanitize_text_field($value);
}

/**
 * Écriture, après la fonction de nettoyage du réglage (priorité 999) : la valeur est chiffrée. Une valeur inchangée
 * et déjà chiffrée en base est rendue telle quelle : update_option() voit qu'elle n'a pas changé et n'écrit rien.
 */
function haptic_secret_store($value, $option)
{
    if (!is_string($value) || $value === '' || haptic_secret_is_encrypted($value)) {
        return $value;
    }
    if ($value === get_option($option, '') && haptic_secret_state($option) === 'encrypted') {
        return $value;
    }
    $encrypted = haptic_secret_encrypt($value);
    return $encrypted !== '' ? $encrypted : $value;
}

// Après le chargement de toutes les extensions (Optimizr Pro déclare ses clés par le filtre) et de wp_salt()
add_action('plugins_loaded', function () {
    foreach (haptic_secret_options() as $option) {
        add_filter('option_' . $option, 'haptic_secret_read', 10, 2);
        add_filter('sanitize_option_' . $option, 'haptic_secret_incoming', 0);
        add_filter('sanitize_option_' . $option, 'haptic_secret_store', 999, 2);
    }
}, 20);

/**
 * Clés enregistrées en clair par une version précédente : chiffrées à la première page d'administration.
 * Fait une fois par liste de réglages (option haptic_secrets_done), puis à chaque fois que la liste change
 * (Optimizr Pro installé ou mis à jour).
 */
function haptic_secret_migrate()
{
    if (!haptic_secret_available()) {
        return;
    }
    $options = haptic_secret_options();
    $done = md5(implode(',', $options));
    if (get_option('haptic_secrets_done') === $done) {
        return;
    }
    foreach ($options as $option) {
        $value = get_option($option, '');
        if (is_string($value) && $value !== '' && haptic_secret_state($option) === 'plain') {
            // Repasse par le nettoyage du réglage, qui laisse une clé déjà nettoyée telle quelle, puis par le chiffrement
            update_option($option, $value);
        }
    }
    update_option('haptic_secrets_done', $done);
}
// Après les register_setting des modules (admin_init, priorité 10)
add_action('admin_init', 'haptic_secret_migrate', 1000);

// État interne : ni exporté ni importé
add_filter('haptic_settings_internal_options', function ($options) {
    $options[] = 'haptic_secrets_done';
    return $options;
});
