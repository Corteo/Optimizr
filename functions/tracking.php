<?php

if (!defined('ABSPATH')) {
    exit;
}

/*
 * Tableau de bord des suivis (onglet « Suivi », module Cookies & RGPD).
 *
 * Chaque conversion repérée par js/optimizr-conversions.js envoie un signal anonyme (functions/conversions.php,
 * haptic_conversion_seen()). Optimizr en garde le compte par jour, action, page (chemin sans paramètres) et accord du
 * visiteur pour la mesure d'audience, dans la table {prefix}optimizr_conversions : ni cookie, ni adresse IP, ni
 * donnée du visiteur. Le montant des commandes WooCommerce y est additionné. Les lignes de plus de 400 jours sont
 * effacées chaque jour (WP-Cron).
 *
 * Depuis la 7.29.0 (table en version 2), chaque compte porte aussi le type d'appareil (mobile, tablette,
 * ordinateur), l'heure de la journée et l'élément du site qui a servi (numéro appelé, fichier téléchargé, formulaire
 * envoyé, texte du bouton) : trois informations sur le site et le moment, aucune sur le visiteur, et rien n'est écrit
 * dans son navigateur. Elles n'existent que pour les conversions comptées depuis la mise à jour de la table
 * (option haptic_tracking_detail_since).
 *
 * L'onglet affiche la synthèse de la période (7, 30 ou 90 jours), la part des conversions que Google Analytics ne
 * voit pas (visiteurs qui ont refusé les cookies), les conversions par action, les points à vérifier (formulaire
 * qui ne reçoit plus rien, action jamais vue, paniers abandonnés), les pages qui convertissent et la boutique.
 * Optimizr Pro y ajoute les sources de visiteurs (action haptic_tracking_main).
 *
 * Le graphique sert de point d'entrée au détail (7.29.0) : une infobulle au survol d'une barre, un clic sur une
 * barre pour ouvrir le détail du jour (de la semaine sur 90 jours), un clic sur une famille, une action ou une page
 * pour filtrer l'onglet. La vue tient dans l'adresse (paramètres day, family, act et path, voir
 * haptic_tracking_current_view()) : elle marche sans JavaScript, se partage et suit le bouton « Précédent ».
 * js/optimizr-tracking.js affiche l'infobulle et remplace le contenu de l'onglet sans recharger la page.
 * Le filtre « device » (appareil) s'y ajoute, avec les cartes « Appareils », « Heures » et « Ce qui est utilisé ».
 */

const HAPTIC_TRACKING_DB_VERSION = '2';
const HAPTIC_TRACKING_RETENTION_DAYS = 400;
// Lignes créées par jour dans la table (filtre haptic_tracking_daily_rows). Au-delà, les conversions restent
// comptées sans appareil, heure ni élément ; au double, seules les lignes déjà créées ce jour-là sont incrémentées.
const HAPTIC_TRACKING_DAILY_ROWS = 2000;

function haptic_tracking_table()
{
    global $wpdb;
    return $wpdb->prefix . 'optimizr_conversions';
}

/** La table existe-t-elle, dans sa version courante ou dans la précédente (comptes sans appareil ni heure) ? */
function haptic_tracking_ready()
{
    return in_array(get_option('haptic_tracking_db'), ['1', HAPTIC_TRACKING_DB_VERSION], true);
}

/** La table porte-t-elle l'appareil, l'heure et l'élément (version 2) ? */
function haptic_tracking_has_detail()
{
    return get_option('haptic_tracking_db') === HAPTIC_TRACKING_DB_VERSION;
}

/* ---------- Table ---------- */

add_action('admin_init', 'haptic_tracking_install');

/**
 * Crée la table, ou la passe de la version 1 à la version 2 : colonnes device (0 inconnu, 1 mobile, 2 tablette,
 * 3 ordinateur), hour (heure du site, -1 inconnue), element (libellé de l'élément utilisé) et element_key (crc32 de
 * ce libellé, pour la clé primaire). Les comptes déjà enregistrés sont gardés, avec ces valeurs « inconnu ».
 *
 * La version n'est notée qu'une fois la nouvelle clé primaire en place. Si la mise à jour échoue, la table reste en
 * version 1, les conversions continuent d'être comptées sans ce détail (haptic_tracking_record()) et un nouvel essai
 * a lieu une heure plus tard.
 */
function haptic_tracking_install()
{
    if (haptic_tracking_has_detail() || get_transient('haptic_tracking_upgrade_wait')) {
        return;
    }
    global $wpdb;
    $table = haptic_tracking_table();
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- création et mise à jour de la table propre au plugin
    $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    if (!$exists) {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            day date NOT NULL,
            action varchar(32) NOT NULL,
            page varchar(190) NOT NULL DEFAULT '',
            consent tinyint(1) NOT NULL DEFAULT 2,
            device tinyint(1) NOT NULL DEFAULT 0,
            hour tinyint(2) NOT NULL DEFAULT -1,
            element varchar(100) NOT NULL DEFAULT '',
            element_key int(10) unsigned NOT NULL DEFAULT 0,
            hits int(10) unsigned NOT NULL DEFAULT 0,
            value decimal(14,2) NOT NULL DEFAULT 0,
            PRIMARY KEY  (day,action,page,consent,device,hour,element_key),
            KEY day_action (day,action)
        ) {$charset};");
    } elseif (!in_array('element_key', (array) $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $table)), true)) {
        // Version 1 : les colonnes et la clé primaire changent en une seule opération, que dbDelta() ne sait pas faire
        $wpdb->query($wpdb->prepare(
            "ALTER TABLE %i
             ADD COLUMN device tinyint(1) NOT NULL DEFAULT 0 AFTER consent,
             ADD COLUMN hour tinyint(2) NOT NULL DEFAULT -1 AFTER device,
             ADD COLUMN element varchar(100) NOT NULL DEFAULT '' AFTER hour,
             ADD COLUMN element_key int(10) unsigned NOT NULL DEFAULT 0 AFTER element,
             DROP PRIMARY KEY,
             ADD PRIMARY KEY (day,action,page,consent,device,hour,element_key)",
            $table
        ));
    }
    // 5e colonne de SHOW INDEX : Column_name
    $key = (array) $wpdb->get_col($wpdb->prepare('SHOW INDEX FROM %i WHERE Key_name = %s', $table, 'PRIMARY'), 4);
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
    if (!in_array('element_key', $key, true)) {
        set_transient('haptic_tracking_upgrade_wait', 1, HOUR_IN_SECONDS);
        return;
    }
    update_option('haptic_tracking_db', HAPTIC_TRACKING_DB_VERSION);
    if (!get_option('haptic_tracking_since')) {
        update_option('haptic_tracking_since', current_time('Y-m-d'), false);
    }
    if (!get_option('haptic_tracking_detail_since')) {
        update_option('haptic_tracking_detail_since', current_time('Y-m-d'), false);
    }
}

add_filter('haptic_settings_internal_options', function ($options) {
    return array_merge($options, ['haptic_tracking_db', 'haptic_tracking_since', 'haptic_tracking_detail_since', 'haptic_tracking_secret', 'haptic_tracking_capped']);
});

/* ---------- Enregistrement ---------- */

/** Types d'appareil : clé (filtre de l'onglet) => [code enregistré, libellé]. */
function haptic_tracking_devices()
{
    return [
        'mobile'  => [1, __('Mobile', 'optimizr')],
        'tablet'  => [2, __('Tablet', 'optimizr')],
        'desktop' => [3, __('Computer', 'optimizr')],
    ];
}

/** Libellé d'élément reçu du navigateur : texte simple, 100 caractères au plus. */
function haptic_tracking_clean_element($raw)
{
    $element = trim(sanitize_text_field((string) $raw));
    return function_exists('mb_substr') ? mb_substr($element, 0, 100) : substr($element, 0, 100);
}

/**
 * Compte une conversion.
 *
 * @param string     $action  clé de haptic_conversion_events()
 * @param string     $page    chemin de la page (sans domaine ni paramètres)
 * @param int        $consent 1 : mesure d'audience acceptée ; 0 : refusée (ou, avant la 7.36.0, pas encore choisie) ;
 *                            3 : pas encore répondu au bandeau (7.36.0) ; 2 : aucun outil de mesure
 * @param float      $value   montant (commande WooCommerce)
 * @param array      $detail  'device' (0 à 3, voir haptic_tracking_devices()) et 'element' (libellé de l'élément utilisé)
 */
function haptic_tracking_record($action, $page, $consent, $value = 0.0, array $detail = [])
{
    global $wpdb;
    if (!haptic_tracking_has_detail()) {
        haptic_tracking_install();
    }
    if (!haptic_tracking_ready()) {
        return;
    }

    // Plafond du jour : un robot ne peut pas faire grossir la table sans fin en variant page, heure et élément
    $limit = max(1, (int) apply_filters('haptic_tracking_daily_rows', HAPTIC_TRACKING_DAILY_ROWS));
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- nombre de lignes du jour, lu à chaque conversion (clé primaire)
    $rows = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE day = %s', haptic_tracking_table(), current_time('Y-m-d')));
    $has_detail = haptic_tracking_has_detail();
    if ($rows >= $limit && get_option('haptic_tracking_capped') !== current_time('Y-m-d')) {
        // Noté une fois par jour, pour le point à vérifier de l'onglet Suivi (haptic_tracking_alerts())
        update_option('haptic_tracking_capped', current_time('Y-m-d'), false);
    }
    if ($rows >= 2 * $limit) {
        // Plus aucune ligne créée aujourd'hui : seule une ligne déjà là (sans détail) est incrémentée
        if ($has_detail) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- compteur propre au plugin
            $wpdb->query($wpdb->prepare(
                'UPDATE %i SET hits = hits + 1, value = value + %f
                 WHERE day = %s AND action = %s AND page = %s AND consent = %d AND device = 0 AND hour = -1 AND element_key = 0',
                haptic_tracking_table(),
                $value,
                current_time('Y-m-d'),
                $action,
                $page,
                $consent
            ));
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- compteur propre au plugin
            $wpdb->query($wpdb->prepare(
                'UPDATE %i SET hits = hits + 1, value = value + %f WHERE day = %s AND action = %s AND page = %s AND consent = %d',
                haptic_tracking_table(),
                $value,
                current_time('Y-m-d'),
                $action,
                $page,
                $consent
            ));
        }
        return;
    }
    if (!$has_detail) {
        // Table restée en version 1 (mise à jour impossible pour l'instant) : le compte, sans le détail
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- compteur propre au plugin, incrémenté en une requête
        $wpdb->query($wpdb->prepare(
            'INSERT INTO %i (day, action, page, consent, hits, value) VALUES (%s, %s, %s, %d, 1, %f)
             ON DUPLICATE KEY UPDATE hits = hits + 1, value = value + VALUES(value)',
            haptic_tracking_table(),
            current_time('Y-m-d'),
            $action,
            $page,
            $consent,
            $value
        ));
        return;
    }
    $device = (int) ($detail['device'] ?? 0);
    $device = $device >= 1 && $device <= 3 ? $device : 0;
    $hour = (int) current_time('G');
    $element = haptic_tracking_clean_element($detail['element'] ?? '');
    if ($rows >= $limit) {
        // Plafond atteint : la conversion reste comptée, sans appareil, heure ni élément (moins de lignes possibles)
        $device = 0;
        $hour = -1;
        $element = '';
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- compteur propre au plugin, incrémenté en une requête
    $wpdb->query($wpdb->prepare(
        'INSERT INTO %i (day, action, page, consent, device, hour, element, element_key, hits, value) VALUES (%s, %s, %s, %d, %d, %d, %s, %d, 1, %f)
         ON DUPLICATE KEY UPDATE hits = hits + 1, value = value + VALUES(value)',
        haptic_tracking_table(),
        current_time('Y-m-d'),
        $action,
        $page,
        $consent,
        $device,
        $hour,
        $element,
        $element === '' ? 0 : crc32($element),
        $value
    ));
}

/** Chemin de page reçu du navigateur : sans domaine, paramètres ni ancre, 190 caractères au plus. */
function haptic_tracking_clean_page($raw)
{
    $path = (string) wp_parse_url((string) $raw, PHP_URL_PATH);
    $path = '/' . ltrim(sanitize_text_field(rawurldecode($path)), '/');
    // Page de confirmation de commande : le numéro de commande n'a pas d'intérêt ici
    $path = preg_replace('#/(order-received|commande-recue)/\d+/?$#', '/$1/', $path);
    return function_exists('mb_substr') ? mb_substr($path, 0, 190) : substr($path, 0, 190);
}

/** Secret propre au site, qui sert à signer le chemin des pages. Créé à la première utilisation, jamais exporté. */
function haptic_tracking_secret()
{
    $secret = get_option('haptic_tracking_secret');
    if (!is_string($secret) || strlen($secret) < 32) {
        // add_option() n'écrit rien si un autre visiteur vient de créer le secret : il est relu ensuite
        add_option('haptic_tracking_secret', wp_generate_password(64, false));
        $secret = (string) get_option('haptic_tracking_secret');
    }
    return $secret;
}

/**
 * Signature du chemin d'une page, écrite dans la page par le site (functions/conversions.php) et renvoyée avec chaque
 * signal. Elle prouve que le chemin vient d'une page servie par ce site, sans rien dire du visiteur. Elle ne dépend
 * ni du jour ni du visiteur : une page gardée en cache garde une signature valable.
 */
function haptic_tracking_page_signature($page)
{
    return substr(hash_hmac('sha256', (string) $page, haptic_tracking_secret()), 0, 20);
}

/** Le chemin mène-t-il à l'accueil ou à un contenu publié du site ? */
function haptic_tracking_known_page($page)
{
    $home = (string) wp_parse_url(home_url('/'), PHP_URL_PATH);
    if (rtrim($page, '/') === rtrim($home, '/')) {
        return true;
    }
    $parts = wp_parse_url(home_url('/'));
    if (empty($parts['host'])) {
        return false;
    }
    $origin = ($parts['scheme'] ?? 'https') . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    $post_id = url_to_postid($origin . $page);
    return $post_id > 0 && get_post_status($post_id) === 'publish';
}

/**
 * Chemin de page à compter pour un signal, ou null si le signal est à refuser.
 *
 * - Chemin signé par le site (cas normal) : gardé tel quel, c'est le site qui l'a écrit.
 * - Sans signature valable (page gardée en cache par un autre outil depuis une version antérieure à la 7.30.1) :
 *   accepté seulement s'il mène à l'accueil ou à un contenu publié.
 * - Sinon refusé : un robot ne peut plus créer de lignes avec des adresses inventées.
 *
 * @param mixed  $raw       valeur reçue du navigateur
 * @param string $signature signature reçue (20 caractères hexadécimaux)
 */
function haptic_tracking_page_allowed($raw, $signature)
{
    if (!is_string($raw) || $raw === '' || strlen($raw) > 1000) {
        return null;
    }
    if (is_string($signature) && $signature !== '' && hash_equals(haptic_tracking_page_signature($raw), $signature)) {
        return $raw;
    }
    $page = haptic_tracking_clean_page($raw);
    return haptic_tracking_known_page($page) ? $page : null;
}

/**
 * Limite les signaux d'une même adresse IP : 30 par minute. L'adresse n'est gardée que hachée, le temps de la
 * minute (transient), jamais avec les comptes. Avec le module Sécurité, l'adresse est celle du visiteur même
 * derrière Cloudflare ou un proxy déclaré dans l'onglet Sécurité (haptic_sec_client_ip()) : sans cela, tous les
 * visiteurs partageraient l'adresse du proxy, et sa limite.
 */
function haptic_tracking_throttled()
{
    if (function_exists('haptic_sec_client_ip')) {
        $ip = haptic_sec_client_ip();
    } else {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    }
    $key = 'haptic_conv_rate_' . substr(hash_hmac('sha256', $ip . gmdate('YmdHi'), wp_salt('nonce')), 0, 20);
    $count = (int) get_transient($key);
    if ($count >= 30) {
        return true;
    }
    set_transient($key, $count + 1, MINUTE_IN_SECONDS);
    return false;
}

/* ---------- Ménage ---------- */

add_action('init', function () {
    if (!wp_next_scheduled('haptic_tracking_cleanup')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'haptic_tracking_cleanup');
    }
});

add_action('haptic_tracking_cleanup', function () {
    global $wpdb;
    if (!haptic_tracking_ready()) {
        return;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- effacement des comptes trop anciens, table propre au plugin
    $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE day < %s', haptic_tracking_table(), wp_date('Y-m-d', strtotime('-' . HAPTIC_TRACKING_RETENTION_DAYS . ' days'))));
});

add_action('haptic_deactivate', function () {
    wp_clear_scheduled_hook('haptic_tracking_cleanup');
});

/* ---------- Lecture ---------- */

/** Familles d'actions : clé => [libellé, couleur]. Ajout au panier et commande commencée sont des étapes. */
function haptic_tracking_groups()
{
    return [
        'contact' => [__('Contacts', 'optimizr'), '#3858e9'],
        'visit'   => [__('Appointments and visits', 'optimizr'), '#0f9d8a'],
        'engage'  => [__('Engagement', 'optimizr'), '#b88a00'],
        'shop'    => [__('Shop', 'optimizr'), '#8a3ffc'],
    ];
}

function haptic_tracking_action_group($action)
{
    $map = apply_filters('haptic_tracking_action_groups', [
        'form' => 'contact', 'thankyou' => 'contact', 'phone' => 'contact', 'email' => 'contact', 'whatsapp' => 'contact',
        'booking' => 'visit', 'directions' => 'visit',
        'newsletter' => 'engage', 'cta' => 'engage', 'download' => 'engage', 'review' => 'engage', 'social' => 'engage',
        'add_to_cart' => 'shop', 'begin_checkout' => 'shop', 'purchase' => 'shop',
    ]);
    return $map[$action] ?? 'engage';
}

/** Étapes d'achat : affichées, mais pas comptées dans le total des conversions. */
function haptic_tracking_is_step($action)
{
    return in_array($action, ['add_to_cart', 'begin_checkout'], true);
}

/** Code d'appareil du filtre de la vue (0 : tous les appareils). */
function haptic_tracking_device_code(array $view)
{
    return haptic_tracking_devices()[$view['device'] ?? ''][0] ?? 0;
}

/**
 * Comptes par jour et par action entre deux dates (incluses), sur tout le site, sur une seule page ou pour un seul
 * type d'appareil.
 *
 * @param string $page   chemin d'une page (filtre de l'onglet), ou chaîne vide pour toutes les pages
 * @param int    $device code d'appareil (filtre de l'onglet), ou 0 pour tous
 * @return array<string, array<string, array{hits:int, seen:int, hidden:int, value:float}>> [action][jour]
 */
function haptic_tracking_daily($start, $end, $page = '', $device = 0)
{
    global $wpdb;
    if (!haptic_tracking_has_detail()) {
        return [];
    }
    // Un filtre vide (%s = '', %d = 0) laisse passer toutes les lignes : une seule requête pour toutes les vues
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lecture de la table propre au plugin, à l'affichage de l'onglet
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT day, action, consent, SUM(hits) AS hits, SUM(value) AS value FROM %i
         WHERE day BETWEEN %s AND %s AND (%s = '' OR page = %s) AND (%d = 0 OR device = %d)
         GROUP BY day, action, consent",
        haptic_tracking_table(),
        $start,
        $end,
        $page,
        $page,
        $device,
        $device
    ), ARRAY_A);
    $data = [];
    foreach ((array) $rows as $row) {
        $cell = &$data[$row['action']][$row['day']];
        $cell = $cell ?? ['hits' => 0, 'seen' => 0, 'hidden' => 0, 'pending' => 0, 'value' => 0.0];
        $cell['hits'] += (int) $row['hits'];
        $cell['value'] += (float) $row['value'];
        if ((int) $row['consent'] === 1) {
            $cell['seen'] += (int) $row['hits'];
        } elseif (in_array((int) $row['consent'], [0, 3], true)) {
            // Refusé (0) ou pas encore répondu au bandeau (3, noté depuis la 7.36.0) : Google ne les voit pas
            $cell['hidden'] += (int) $row['hits'];
            if ((int) $row['consent'] === 3) {
                $cell['pending'] += (int) $row['hits'];
            }
        }
        unset($cell);
    }
    return $data;
}

/**
 * Comptes de chaque page entre deux dates, pour les actions de la vue, de la page qui convertit le plus à celle qui
 * convertit le moins : [page => ['groups' => [famille => nombre], 'total' => int, 'seen' => int, 'hidden' => int]].
 * Sans filtre, les étapes d'achat ne comptent pas. Les filtres de famille, d'action et d'appareil de $view
 * s'appliquent ; celui de page non (la liste sert à le choisir).
 */
function haptic_tracking_page_rows($start, $end, array $view = [])
{
    global $wpdb;
    if (!haptic_tracking_has_detail()) {
        return [];
    }
    $device = haptic_tracking_device_code($view);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lecture de la table propre au plugin, à l'affichage de l'onglet
    $rows = $wpdb->get_results($wpdb->prepare(
        'SELECT page, action, consent, SUM(hits) AS hits FROM %i WHERE day BETWEEN %s AND %s AND (%d = 0 OR device = %d) GROUP BY page, action, consent',
        haptic_tracking_table(),
        $start,
        $end,
        $device,
        $device
    ), ARRAY_A);
    $pages = [];
    foreach ((array) $rows as $row) {
        if (!haptic_tracking_matches($row['action'], $view)) {
            continue;
        }
        $hits = (int) $row['hits'];
        $group = haptic_tracking_action_group($row['action']);
        $page = &$pages[$row['page']];
        $page = $page ?? ['groups' => [], 'total' => 0, 'seen' => 0, 'hidden' => 0];
        $page['groups'][$group] = ($page['groups'][$group] ?? 0) + $hits;
        $page['total'] += $hits;
        if ((int) $row['consent'] === 1) {
            $page['seen'] += $hits;
        } elseif (in_array((int) $row['consent'], [0, 3], true)) {
            $page['hidden'] += $hits;
        }
        unset($page);
    }
    uasort($pages, function ($a, $b) {
        return $b['total'] <=> $a['total'];
    });
    return $pages;
}

/** Les $limit premières pages de $rows (haptic_tracking_page_rows()), plus la page filtrée si elle n'en est pas. */
function haptic_tracking_top_pages(array $rows, $limit, array $view = [])
{
    $top = array_slice($rows, 0, $limit, true);
    $selected = (string) ($view['path'] ?? '');
    if ($selected !== '' && !isset($top[$selected]) && isset($rows[$selected])) {
        $top[$selected] = $rows[$selected];
    }
    return array_map(function ($row) {
        return $row['groups'];
    }, $top);
}

/** Pages qui convertissent le plus sur la période : [page => [famille => nombre]]. */
function haptic_tracking_pages($start, $end, $limit = 6, array $view = [])
{
    return haptic_tracking_top_pages(haptic_tracking_page_rows($start, $end, $view), $limit, $view);
}

/** Périodes proposées (jours). */
function haptic_tracking_periods()
{
    return [7, 30, 90];
}

function haptic_tracking_current_days()
{
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- période affichée, lecture seule
    $days = isset($_GET['days']) ? absint($_GET['days']) : 30;
    return in_array($days, haptic_tracking_periods(), true) ? $days : 30;
}

/* ---------- Vue de l'onglet : filtres et barre ouverte ---------- */

/**
 * Vue demandée dans l'adresse de l'onglet, vérifiée : 'family' (famille d'actions), 'act' (une action, qui prend le
 * pas sur la famille), 'path' (page), 'device' (type d'appareil, clé de haptic_tracking_devices()) et 'day' (premier
 * jour de la barre ouverte ; l'affichage vérifie qu'il correspond à une barre de la période).
 */
function haptic_tracking_current_view()
{
    $view = ['family' => '', 'act' => '', 'path' => '', 'device' => '', 'day' => ''];
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- vue affichée, lecture seule
    $act = isset($_GET['act']) ? sanitize_key(wp_unslash($_GET['act'])) : '';
    $family = isset($_GET['family']) ? sanitize_key(wp_unslash($_GET['family'])) : '';
    $path = isset($_GET['path']) ? sanitize_text_field(wp_unslash($_GET['path'])) : '';
    $day = isset($_GET['day']) ? sanitize_text_field(wp_unslash($_GET['day'])) : '';
    $device = isset($_GET['device']) ? sanitize_key(wp_unslash($_GET['device'])) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    if ($act !== '' && isset(haptic_conversion_actions()[$act])) {
        $view['act'] = $act;
    } elseif ($family !== '' && isset(haptic_tracking_groups()[$family])) {
        $view['family'] = $family;
    }
    if ($path !== '' && $path[0] === '/') {
        $view['path'] = function_exists('mb_substr') ? mb_substr($path, 0, 190) : substr($path, 0, 190);
    }
    if (isset(haptic_tracking_devices()[$device])) {
        $view['device'] = $device;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
        $view['day'] = $day;
    }
    return $view;
}

/**
 * Adresse de l'onglet pour une vue. $change remplace des éléments de $view (chaîne vide : élément retiré) ; sa clé
 * 'days' change la période. Choisir une action retire le filtre de famille, et inversement.
 */
function haptic_tracking_url($days, array $view, array $change = [])
{
    if (!empty($change['act'])) {
        $change['family'] = '';
    } elseif (!empty($change['family'])) {
        $change['act'] = '';
    }
    $args = [];
    foreach (array_merge(['days' => $days], $view, $change) as $key => $value) {
        if ((string) $value !== '') {
            $args[$key] = rawurlencode((string) $value);
        }
    }
    return add_query_arg($args, haptic_admin_tab_url('tracking'));
}

/** Changement de vue qui pose un filtre, ou le retire s'il est déjà posé (deuxième clic sur la même valeur). */
function haptic_tracking_toggle(array $view, $key, $value)
{
    return [$key => ($view[$key] ?? '') === $value ? '' : $value];
}

/**
 * L'action entre-t-elle dans le total de la vue ? Sans filtre : toutes, sauf les étapes d'achat. Avec une famille :
 * les siennes, sauf les étapes. Avec une action : elle seule, étape comprise.
 */
function haptic_tracking_matches($action, array $view)
{
    if (!empty($view['act'])) {
        return $action === $view['act'];
    }
    if (haptic_tracking_is_step($action)) {
        return false;
    }
    return empty($view['family']) || haptic_tracking_action_group($action) === $view['family'];
}

/**
 * Barres du graphique : une par jour, une par semaine au-delà de 30 jours. Chaque barre porte ses jours, son total
 * et son détail (par famille, par action, accord des visiteurs, ventes), filtres de la vue appliqués. Avec des
 * visites ($report['visits']) : 'visits', 'rate' (taux de conversion, null sans visite) et 'partial' (la barre
 * contient un jour dont les visites ne sont pas toutes comptées).
 */
function haptic_tracking_bars(array $report)
{
    $bars = [];
    foreach (array_chunk($report['current'], $report['days'] > 30 ? 7 : 1) as $bucket) {
        $bar = ['day' => $bucket[0], 'days' => $bucket, 'total' => 0, 'groups' => [], 'actions' => [], 'seen' => 0, 'hidden' => 0, 'revenue' => 0.0, 'visits' => null, 'partial' => false, 'rate' => null];
        foreach ($report['rows'] as $action => $row) {
            $by_day = $report['data'][$action] ?? [];
            $hits = $row['match'] ? haptic_tracking_sum($by_day, $bucket) : 0;
            if (!$hits) {
                continue;
            }
            $bar['total'] += $hits;
            $bar['groups'][$row['group']] = ($bar['groups'][$row['group']] ?? 0) + $hits;
            $bar['actions'][$action] = $hits;
            $bar['seen'] += haptic_tracking_sum($by_day, $bucket, 'seen');
            $bar['hidden'] += haptic_tracking_sum($by_day, $bucket, 'hidden');
            if ($action === 'purchase') {
                $bar['revenue'] += (float) haptic_tracking_sum($by_day, $bucket, 'value');
            }
        }
        arsort($bar['actions']);
        if (!empty($report['visits'])) {
            $bar['visits'] = haptic_tracking_sum_visits($report['visits'], $bucket);
            $bar['partial'] = end($bucket) > $report['visits']['until'];
            $bar['rate'] = haptic_tracking_rate($report, $bucket);
        }
        $bars[] = $bar;
    }
    return $bars;
}

/* ---------- Visites (fournies par une autre extension) ---------- */

/**
 * Visites de la période, pour les rapprocher des conversions : courbe sous le graphique, taux de conversion, colonnes
 * de « Pages qui convertissent », sources du jour. Optimizr ne compte pas les visites : une autre extension les
 * fournit avec le filtre « haptic_tracking_visits » (Optimizr Pro les lit dans Google Analytics 4). null sans elle.
 *
 * Le filtre reçoit null et les données de l'onglet (haptic_tracking_report()) et renvoie :
 * - 'source'  : nom de l'outil qui compte les visites (« Google Analytics ») ;
 * - 'days'    : [jour (Y-m-d) => visites], filtres de page et d'appareil de la vue appliqués ;
 * - 'until'   : dernier jour dont le compte est complet ; les jours suivants (le jour en cours) sortent des taux ;
 * - 'pages'   : [chemin de page => visites] jusqu'à 'until', depuis le début de la période ou, s'il est plus récent,
 *               depuis le premier jour compté ($report['since']), filtre d'appareil appliqué ;
 * - 'sources' : [jour => [nom de la source => visites]], facultatif.
 *
 * La valeur rendue ajoute 'page_base' : les conversions de chaque page sur les mêmes jours que 'pages'.
 *
 * @return array|null
 */
function haptic_tracking_visits(array $report)
{
    $raw = apply_filters('haptic_tracking_visits', null, $report);
    if (!is_array($raw) || empty($raw['days']) || !is_array($raw['days'])) {
        return null;
    }
    $current = $report['current'];
    $until = isset($raw['until']) && is_string($raw['until']) ? $raw['until'] : end($current);
    $visits = ['source' => sanitize_text_field((string) ($raw['source'] ?? '')), 'days' => [], 'until' => $until, 'pages' => [], 'sources' => [], 'page_base' => []];
    foreach ($current as $day) {
        $visits['days'][$day] = max(0, (int) ($raw['days'][$day] ?? 0));
        foreach ((array) ($raw['sources'][$day] ?? []) as $name => $count) {
            $visits['sources'][$day][sanitize_text_field((string) $name)] = max(0, (int) $count);
        }
    }
    foreach ((array) ($raw['pages'] ?? []) as $page => $count) {
        $key = haptic_tracking_page_key($page);
        $visits['pages'][$key] = ($visits['pages'][$key] ?? 0) + max(0, (int) $count);
    }
    $from = max($current[0], (string) ($report['since'] ?? ''));
    if ($visits['pages'] && $until >= $from) {
        $visits['page_base'] = haptic_tracking_page_rows($from, min($until, end($current)), $report['view']);
    }
    return $visits;
}

/** Chemin de page ramené à une seule écriture, avec ou sans barre finale, pour rapprocher deux sources. */
function haptic_tracking_page_key($page)
{
    $key = rtrim(haptic_tracking_clean_page($page), '/');
    return $key === '' ? '/' : $key;
}

/** Visites d'une liste de jours. */
function haptic_tracking_sum_visits(array $visits, array $days)
{
    $total = 0;
    foreach ($days as $day) {
        $total += $visits['days'][$day] ?? 0;
    }
    return $total;
}

/**
 * Taux de conversion d'une liste de jours, en pourcentage, ou null sans visite.
 *
 * L'outil de mesure ne voit que les visiteurs qui ont accepté les cookies : le taux rapporte donc à ses visites les
 * conversions de ces mêmes visiteurs (celles sans consentement sont retirées), filtres de la vue appliqués. Les jours
 * dont le compte des visites n'est pas terminé sont laissés de côté, comme ceux d'avant le début du comptage des
 * conversions ($report['since']).
 */
function haptic_tracking_rate(array $report, array $days)
{
    $visits = $report['visits'] ?? null;
    if (!$visits) {
        return null;
    }
    $since = (string) ($report['since'] ?? '');
    $days = array_values(array_filter($days, function ($day) use ($visits, $since) {
        return $day <= $visits['until'] && $day >= $since;
    }));
    $count = haptic_tracking_sum_visits($visits, $days);
    if ($count <= 0) {
        return null;
    }
    $conversions = 0;
    foreach ($report['rows'] as $action => $row) {
        if ($row['match']) {
            $by_day = $report['data'][$action] ?? [];
            $conversions += haptic_tracking_sum($by_day, $days) - haptic_tracking_sum($by_day, $days, 'hidden');
        }
    }
    return $conversions / $count * 100;
}

/** Visites et taux de conversion d'une page sur la période : [visites, taux], ou null si la page n'a pas de visite connue. */
function haptic_tracking_page_visits(array $report, $page)
{
    $visits = $report['visits'] ?? null;
    $count = $visits ? ($visits['pages'][haptic_tracking_page_key($page)] ?? 0) : 0;
    if ($count <= 0) {
        return null;
    }
    $base = $visits['page_base'][$page] ?? ['total' => 0, 'hidden' => 0];
    return [$count, ($base['total'] - $base['hidden']) / $count * 100];
}

/** Taux en clair : « 4,2 % ». */
function haptic_tracking_format_rate($rate)
{
    return number_format_i18n($rate, $rate < 100 ? 1 : 0) . ' %';
}

/**
 * Détail d'une barre du graphique, lu à son ouverture : nombre par action (filtres de page et d'appareil appliqués),
 * et, tous les filtres appliqués, par page, par heure (0 à 23) et par élément utilisé, du plus grand au plus petit.
 *
 * @return array{actions: array<string, int>, pages: array<string, int>, hours: array<int, int>, elements: array<int, array{action:string, element:string, hits:int}>}
 */
function haptic_tracking_bar_detail(array $bar, array $report)
{
    global $wpdb;
    $detail = ['actions' => [], 'pages' => [], 'hours' => [], 'elements' => []];
    if (!haptic_tracking_has_detail()) {
        return $detail;
    }
    $device = haptic_tracking_device_code($report['view']);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lecture de la table propre au plugin, à l'affichage de l'onglet
    $rows = $wpdb->get_results($wpdb->prepare(
        'SELECT action, page, hour, element, SUM(hits) AS hits FROM %i WHERE day BETWEEN %s AND %s AND (%d = 0 OR device = %d) GROUP BY action, page, hour, element',
        haptic_tracking_table(),
        $bar['days'][0],
        end($bar['days']),
        $device,
        $device
    ), ARRAY_A);
    $path = $report['view']['path'];
    $elements = [];
    foreach ((array) $rows as $row) {
        $action = $row['action'];
        if (!isset($report['rows'][$action]) || ($path !== '' && $row['page'] !== $path)) {
            continue;
        }
        $hits = (int) $row['hits'];
        $detail['actions'][$action] = ($detail['actions'][$action] ?? 0) + $hits;
        if (!$report['rows'][$action]['match']) {
            continue;
        }
        $detail['pages'][$row['page']] = ($detail['pages'][$row['page']] ?? 0) + $hits;
        if ((int) $row['hour'] >= 0) {
            $detail['hours'][(int) $row['hour']] = ($detail['hours'][(int) $row['hour']] ?? 0) + $hits;
        }
        if ($row['element'] !== '') {
            $key = $action . "\n" . $row['element'];
            $elements[$key] = ($elements[$key] ?? 0) + $hits;
        }
    }
    // Les actions qui comptent dans le total d'abord, puis les autres (étapes d'achat, hors filtre)
    uksort($detail['actions'], function ($a, $b) use ($detail, $report) {
        return [$report['rows'][$b]['match'], $detail['actions'][$b]] <=> [$report['rows'][$a]['match'], $detail['actions'][$a]];
    });
    arsort($detail['pages']);
    arsort($elements);
    foreach ($elements as $key => $hits) {
        list($action, $element) = explode("\n", $key, 2);
        $detail['elements'][] = ['action' => $action, 'element' => $element, 'hits' => $hits];
    }
    return $detail;
}

/**
 * Croisements de la période qui demandent l'appareil, l'heure ou l'élément (table en version 2), pour les cartes
 * « Appareils », « Heures » et « Ce qui est utilisé ». Les filtres de la vue s'appliquent, sauf celui d'appareil pour
 * la liste des appareils, qui sert à le choisir.
 *
 * - 'devices'  : [clé d'appareil => ['total' => int, 'groups' => [famille => int]]], dans l'ordre de haptic_tracking_devices() ;
 * - 'hours'    : [heure (0 à 23) => ['total' => int, 'groups' => [famille => int]]] ;
 * - 'slots'    : [jour de la semaine (0 : dimanche) => [créneau de 3 heures (0 à 7) => int]] ;
 * - 'timed'    : nombre de conversions dont l'heure est connue ;
 * - 'elements' : [['action' => string, 'element' => string, 'hits' => int]], du plus utilisé au moins utilisé ;
 * - 'since'    : premier jour où ce détail a été noté.
 *
 * @return array
 */
function haptic_tracking_details(array $report)
{
    global $wpdb;
    $view = $report['view'];
    $details = [
        'devices' => [], 'hours' => [], 'slots' => array_fill(0, 7, array_fill(0, 8, 0)), 'timed' => 0, 'elements' => [],
        'since' => (string) get_option('haptic_tracking_detail_since', ''),
    ];
    foreach (haptic_tracking_devices() as $key => $device) {
        $details['devices'][$key] = ['total' => 0, 'groups' => []];
    }
    for ($hour = 0; $hour < 24; $hour++) {
        $details['hours'][$hour] = ['total' => 0, 'groups' => []];
    }
    if (!haptic_tracking_has_detail()) {
        return $details;
    }
    $table = haptic_tracking_table();
    $start = $report['current'][0];
    $end = end($report['current']);
    $path = $view['path'];
    $device = haptic_tracking_device_code($view);
    $codes = array_flip(array_column(haptic_tracking_devices(), 0));
    $keys = array_keys(haptic_tracking_devices());

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lectures de la table propre au plugin, à l'affichage de l'onglet
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT action, device, SUM(hits) AS hits FROM %i
         WHERE day BETWEEN %s AND %s AND device > 0 AND (%s = '' OR page = %s) GROUP BY action, device",
        $table,
        $start,
        $end,
        $path,
        $path
    ), ARRAY_A);
    foreach ((array) $rows as $row) {
        if (!isset($codes[(int) $row['device']]) || !isset($report['rows'][$row['action']]) || !$report['rows'][$row['action']]['match']) {
            continue;
        }
        $group = $report['rows'][$row['action']]['group'];
        $item = &$details['devices'][$keys[$codes[(int) $row['device']]]];
        $item['total'] += (int) $row['hits'];
        $item['groups'][$group] = ($item['groups'][$group] ?? 0) + (int) $row['hits'];
        unset($item);
    }

    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT day, hour, action, SUM(hits) AS hits FROM %i
         WHERE day BETWEEN %s AND %s AND hour >= 0 AND (%s = '' OR page = %s) AND (%d = 0 OR device = %d) GROUP BY day, hour, action",
        $table,
        $start,
        $end,
        $path,
        $path,
        $device,
        $device
    ), ARRAY_A);
    foreach ((array) $rows as $row) {
        $hour = (int) $row['hour'];
        if ($hour > 23 || !isset($report['rows'][$row['action']]) || !$report['rows'][$row['action']]['match']) {
            continue;
        }
        $hits = (int) $row['hits'];
        $group = $report['rows'][$row['action']]['group'];
        $details['hours'][$hour]['total'] += $hits;
        $details['hours'][$hour]['groups'][$group] = ($details['hours'][$hour]['groups'][$group] ?? 0) + $hits;
        $details['slots'][(int) gmdate('w', strtotime($row['day']))][intdiv($hour, 3)] += $hits;
        $details['timed'] += $hits;
    }

    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT action, element, SUM(hits) AS hits FROM %i
         WHERE day BETWEEN %s AND %s AND element <> '' AND (%s = '' OR page = %s) AND (%d = 0 OR device = %d) GROUP BY action, element ORDER BY hits DESC",
        $table,
        $start,
        $end,
        $path,
        $path,
        $device,
        $device
    ), ARRAY_A);
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    foreach ((array) $rows as $row) {
        if (isset($report['rows'][$row['action']]) && $report['rows'][$row['action']]['match']) {
            $details['elements'][] = ['action' => $row['action'], 'element' => $row['element'], 'hits' => (int) $row['hits']];
        }
    }
    return $details;
}

/**
 * Libellé d'un élément pour l'affichage. Un formulaire Contact Form 7 ou WPForms est noté « Extension #identifiant » :
 * son titre le remplace quand il existe encore.
 */
function haptic_tracking_element_label($action, $element)
{
    if (in_array($action, ['form', 'newsletter'], true) && preg_match('/^(Contact Form 7|WPForms) #(\d+)$/', $element, $match)) {
        $post = get_post((int) $match[2]);
        if ($post && in_array($post->post_type, ['wpcf7_contact_form', 'wpforms'], true) && $post->post_title !== '') {
            return $post->post_title;
        }
    }
    return $element;
}

/**
 * Moyenne des conversions de la vue pour chaque jour de la semaine, dans l'ordre de la semaine du site (réglage
 * « La semaine débute le ») : [numéro du jour (0 : dimanche) => ['average' => float, 'total' => int,
 * 'count' => nombre de ces jours dans la période, 'groups' => [famille => total]]].
 */
function haptic_tracking_weekdays(array $report)
{
    $days = [];
    $start = (int) get_option('start_of_week', 1);
    for ($i = 0; $i < 7; $i++) {
        $days[($start + $i) % 7] = ['average' => 0.0, 'total' => 0, 'count' => 0, 'groups' => []];
    }
    // Les jours d'avant le début du comptage ne sont pas des jours à zéro : ils fausseraient la moyenne
    $since = $report['since'];
    foreach ($report['current'] as $day) {
        if ($day < $since) {
            continue;
        }
        $weekday = (int) gmdate('w', strtotime($day));
        $days[$weekday]['count']++;
        foreach ($report['rows'] as $action => $row) {
            $hits = $row['match'] ? (int) ($report['data'][$action][$day]['hits'] ?? 0) : 0;
            if ($hits) {
                $days[$weekday]['total'] += $hits;
                $days[$weekday]['groups'][$row['group']] = ($days[$weekday]['groups'][$row['group']] ?? 0) + $hits;
            }
        }
    }
    foreach ($days as &$day) {
        $day['average'] = $day['count'] ? $day['total'] / $day['count'] : 0.0;
    }
    unset($day);
    return $days;
}

/**
 * Part des conversions que Google ne voit pas (visiteurs qui ont refusé les cookies), par action et par page, de la
 * plus grande à la plus petite. Seules comptent les lignes d'au moins $minimum conversions dont l'accord est connu :
 * en dessous, la part ne veut rien dire.
 *
 * @return array{actions: array<string, array{hidden:int, known:int, share:float}>, pages: array<string, array{hidden:int, known:int, share:float}>}
 */
function haptic_tracking_hidden_shares(array $report, $minimum = 5)
{
    $shares = ['actions' => [], 'pages' => []];
    foreach ($report['rows'] as $action => $row) {
        if (haptic_tracking_is_step($action)) {
            continue;
        }
        $by_day = $report['data'][$action] ?? [];
        $hidden = haptic_tracking_sum($by_day, $report['current'], 'hidden');
        $known = $hidden + haptic_tracking_sum($by_day, $report['current'], 'seen');
        if ($known >= $minimum) {
            $shares['actions'][$action] = ['hidden' => $hidden, 'known' => $known, 'share' => $hidden / $known];
        }
    }
    foreach ($report['page_stats'] as $page => $stat) {
        $known = $stat['seen'] + $stat['hidden'];
        if ($known >= $minimum) {
            $shares['pages'][$page] = ['hidden' => $stat['hidden'], 'known' => $known, 'share' => $stat['hidden'] / $known];
        }
    }
    foreach ($shares as &$list) {
        uasort($list, function ($a, $b) {
            return [$b['share'], $b['known']] <=> [$a['share'], $a['known']];
        });
    }
    unset($list);
    return $shares;
}

/** Nom d'une barre : le jour en toutes lettres, ou la semaine avec son premier et son dernier jour. */
function haptic_tracking_bar_label(array $bar)
{
    if (count($bar['days']) === 1) {
        /* translators: date format of a day in the tracking chart, see https://www.php.net/manual/datetime.format.php */
        return date_i18n(__('l, F j', 'optimizr'), strtotime($bar['day']));
    }
    $format = __('M j', 'optimizr');
    /* translators: 1: first day of the week, 2: last day of the week */
    return sprintf(__('Week of %1$s to %2$s', 'optimizr'), date_i18n($format, strtotime($bar['day'])), date_i18n($format, strtotime(end($bar['days']))));
}

/** Écart d'une barre avec la moyenne des barres de la période, en pourcentage, ou null sans moyenne. */
function haptic_tracking_bar_gap(array $bar, array $bars)
{
    $average = array_sum(array_column($bars, 'total')) / max(1, count($bars));
    return $average > 0 ? (int) round(($bar['total'] - $average) / $average * 100) : null;
}

/** Liste des jours (Y-m-d) de $from jours avant aujourd'hui (exclu) à aujourd'hui moins $to. */
function haptic_tracking_day_list($days, $offset = 0)
{
    $list = [];
    $today = current_time('timestamp'); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- dates locales du site, comme les comptes
    for ($i = $days - 1 + $offset; $i >= $offset; $i--) {
        $list[] = gmdate('Y-m-d', $today - $i * DAY_IN_SECONDS);
    }
    return $list;
}

/** Somme d'un champ sur une liste de jours. */
function haptic_tracking_sum(array $by_day, array $days, $field = 'hits')
{
    $total = 0;
    foreach ($days as $day) {
        $total += $by_day[$day][$field] ?? 0;
    }
    return $total;
}

/**
 * Données de l'onglet pour une période.
 *
 * Avec des filtres ($view, voir haptic_tracking_current_view()) : les filtres de page et d'appareil limitent toutes
 * les lectures à cette page et à cet appareil ; celui de famille ou d'action limite le total, l'évolution et la part sans consentement (lignes dont
 * 'match' est vrai), pas le compte de chaque action ni de chaque famille, qui servent à le choisir. Les points à
 * vérifier ne se calculent que sans filtre : 'alerts' est alors vide.
 *
 * 'page_stats' donne pour chaque page son total, les conversions vues ou non par Google et le total de la période
 * précédente ('previous', null sans point de comparaison). 'since' est le premier jour compté pour la vue : le début
 * du comptage, ou, avec un filtre d'appareil, le jour où l'appareil a commencé à être noté.
 *
 * @return array
 */
function haptic_tracking_report($days, array $view = [])
{
    $view = array_merge(['family' => '', 'act' => '', 'path' => '', 'device' => '', 'day' => ''], $view);
    $filtered = $view['family'] !== '' || $view['act'] !== '' || $view['path'] !== '' || $view['device'] !== '';
    $current = haptic_tracking_day_list($days);
    $previous = haptic_tracking_day_list($days, $days);
    // Assez d'historique pour repérer une action qui s'est arrêtée (28 jours avant son dernier compte)
    $history = haptic_tracking_day_list(max($days * 2, 60));
    $data = haptic_tracking_daily($history[0], end($current), $view['path'], haptic_tracking_device_code($view));

    // Pas de comparaison avec une période où Optimizr ne comptait pas encore (évolution trompeuse)
    $since = (string) get_option($view['device'] !== '' ? 'haptic_tracking_detail_since' : 'haptic_tracking_since', '');
    $comparable = $since !== '' && $since <= $previous[0];

    $settings = haptic_conversions_settings();
    $actions = haptic_conversion_actions();
    $report = [
        'days' => $days, 'current' => $current, 'data' => $data, 'view' => $view, 'filtered' => $filtered, 'since' => $since,
        'total' => 0, 'previous' => 0, 'groups' => array_fill_keys(array_keys(haptic_tracking_groups()), 0),
        'seen' => 0, 'hidden' => 0, 'pending' => 0, 'revenue' => 0.0, 'orders' => 0, 'rows' => [],
    ];
    foreach ($actions as $key => $action) {
        $by_day = $data[$key] ?? [];
        $tracked = !empty($settings['actions'][$key]);
        $count = haptic_tracking_sum($by_day, $current);
        $before = $comparable ? haptic_tracking_sum($by_day, $previous) : 0;
        $last = '';
        foreach (array_reverse($history) as $day) {
            if (!empty($by_day[$day]['hits'])) {
                $last = $day;
                break;
            }
        }
        $report['rows'][$key] = [
            'title' => $action[0], 'group' => haptic_tracking_action_group($key), 'tracked' => $tracked,
            'match' => haptic_tracking_matches($key, $view),
            'count' => $count, 'previous' => $before, 'last' => $last,
            'series' => array_map(function ($day) use ($by_day) {
                return (int) ($by_day[$day]['hits'] ?? 0);
            }, $current),
        ];
        if (!haptic_tracking_is_step($key)) {
            $report['groups'][$report['rows'][$key]['group']] += $count;
            if ($key === 'purchase') {
                $report['revenue'] = (float) haptic_tracking_sum($by_day, $current, 'value');
                $report['orders'] = $count;
            }
        }
        if (!$report['rows'][$key]['match']) {
            continue;
        }
        $report['total'] += $count;
        $report['previous'] += $before;
        $report['seen'] += haptic_tracking_sum($by_day, $current, 'seen');
        $report['hidden'] += haptic_tracking_sum($by_day, $current, 'hidden');
        $report['pending'] += haptic_tracking_sum($by_day, $current, 'pending');
    }
    // Pages : les premières pour la liste, et pour chacune son total, l'accord des visiteurs et la période précédente
    $page_rows = haptic_tracking_page_rows($current[0], end($current), $view);
    $page_before = $comparable ? haptic_tracking_page_rows($previous[0], end($previous), $view) : null;
    $report['pages'] = haptic_tracking_top_pages($page_rows, 6, $view);
    $report['page_stats'] = [];
    foreach ($page_rows as $page => $row) {
        $report['page_stats'][$page] = [
            'total' => $row['total'], 'seen' => $row['seen'], 'hidden' => $row['hidden'],
            'previous' => $page_before === null ? null : (int) ($page_before[$page]['total'] ?? 0),
        ];
    }
    $report['alerts'] = $filtered ? [] : haptic_tracking_alerts($report, $history);
    return $report;
}

/**
 * Points à vérifier : [gravité (bad|warn), titre, explication, lien].
 */
function haptic_tracking_alerts(array $report, array $history)
{
    $alerts = [];
    $today = end($history);
    $since = (string) get_option('haptic_tracking_since', $today);

    if (get_option('haptic_tracking_db') === '1') {
        // Rien n'est lu tant que la table n'est pas à jour : les autres points seraient de fausses alertes
        return [['bad', __('The counting table could not be updated', 'optimizr'), __('Conversions are still counted, but this tab cannot display them yet. Optimizr tries again every hour. If this message stays, ask your host to check that the database user may alter tables.', 'optimizr'), '']];
    }

    if (!get_option('haptic_option_enable_tarteaucitron')) {
        $alerts[] = ['bad', __('The consent banner is off', 'optimizr'), __('No conversion is detected or counted while it is off.', 'optimizr'), haptic_admin_tab_url('cookies')];
    }

    // Plafond de lignes atteint ces 7 derniers jours (haptic_tracking_record()) : robot, ou site très actif
    $capped = (string) get_option('haptic_tracking_capped');
    if ($capped !== '' && strtotime($capped) && (strtotime($today) - strtotime($capped)) / DAY_IN_SECONDS < 7) {
        $alerts[] = ['warn', __('Unusually many conversion signals', 'optimizr'), sprintf(
            /* translators: %s: date */
            __('On %s, the daily limit of the counting table was reached: conversions were still counted, but without device, time or element, and the last ones may have been ignored. A robot is probably calling the counter. If your site really is that busy, a developer can raise the limit (haptic_tracking_daily_rows filter).', 'optimizr'),
            date_i18n(get_option('date_format'), strtotime($capped))
        ), ''];
    }

    foreach ($report['rows'] as $key => $row) {
        if (!$row['tracked']) {
            continue;
        }
        $by_day = $report['data'][$key] ?? [];
        if ($row['last'] === '') {
            // Jamais vue alors que le compte tourne depuis plus de 14 jours
            if ((strtotime($today) - strtotime($since)) / DAY_IN_SECONDS >= 14 && !haptic_tracking_is_step($key)) {
                $alerts[] = ['warn', sprintf(
                    /* translators: %s: tracked action, e.g. "Contact form sent" */
                    __('%s: never seen', 'optimizr'),
                    $row['title']
                ), __('Tracked for more than two weeks without a single one. Check that it can still happen on the site, or stop tracking it.', 'optimizr'), haptic_campaigns_url()];
            }
            continue;
        }
        // Arrêt anormal : aucune depuis N jours alors qu'il en venait au moins 4 sur une durée équivalente avant
        $gap = (int) round((strtotime($today) - strtotime($row['last'])) / DAY_IN_SECONDS);
        if ($gap < 3) {
            continue;
        }
        $window = [];
        $last_index = array_search($row['last'], $history, true);
        for ($i = max(0, $last_index - 27); $i <= $last_index; $i++) {
            $window[] = $history[$i];
        }
        $average = haptic_tracking_sum($by_day, $window) / max(1, count($window));
        if ($average * $gap >= 4) {
            $alerts[] = ['bad', sprintf(
                /* translators: 1: tracked action, 2: number of days */
                _n('%1$s: none for %2$d day', '%1$s: none for %2$d days', $gap, 'optimizr'),
                $row['title'],
                $gap
            ), sprintf(
                /* translators: %s: usual number per day, e.g. "1.5" */
                __('Usually about %s a day. Try it yourself, in a private window, to check that it still works.', 'optimizr'),
                number_format_i18n($average, $average < 1 ? 1 : 0)
            ), ''];
        }
    }

    $carts = $report['rows']['add_to_cart']['count'] ?? 0;
    $checkouts = $report['rows']['begin_checkout']['count'] ?? 0;
    if ($carts >= 10 && $checkouts / $carts < 0.3) {
        $alerts[] = ['warn', __('Many abandoned carts', 'optimizr'), sprintf(
            /* translators: %s: percentage */
            __('%s of the products added to the cart do not reach the checkout.', 'optimizr'),
            number_format_i18n(100 - $checkouts / $carts * 100) . ' %'
        ), ''];
    }

    return apply_filters('haptic_tracking_alerts', $alerts, $report);
}

/* ---------- Affichage ---------- */

add_filter('haptic_admin_tabs', function ($tabs) {
    return haptic_array_insert_after($tabs, 'dashboard', [
        'tracking' => ['label' => _x('Tracking', 'admin tab', 'optimizr'), 'modules' => ['cookies'], 'group' => '', 'render' => 'haptic_render_tracking_tab'],
    ]);
}, 5);

// Infobulle du graphique et changement de vue sans recharger la page
add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== HAPTIC_OPTIMIZR_ADMIN_HOOK || haptic_current_tab() !== 'tracking') {
        return;
    }
    $js = HAPTIC_OPTIMIZR_PATH . 'js/optimizr-tracking.js';
    wp_enqueue_script('optimizr-tracking', HAPTIC_OPTIMIZR_URL . 'js/optimizr-tracking.js', [], filemtime($js), true);
});

/** Évolution en pourcentage, ou null sans point de comparaison. */
function haptic_tracking_delta($now, $before)
{
    return $before > 0 ? (int) round(($now - $before) / $before * 100) : null;
}

function haptic_tracking_format_delta($delta)
{
    if ($delta === null) {
        return '—';
    }
    return ($delta > 0 ? '+' : ($delta < 0 ? '−' : '')) . number_format_i18n(abs($delta)) . ' %';
}

function haptic_tracking_ago($day)
{
    $gap = (int) round((strtotime(current_time('Y-m-d')) - strtotime($day)) / DAY_IN_SECONDS);
    if ($gap <= 0) {
        return __('Today', 'optimizr');
    }
    if ($gap === 1) {
        return __('Yesterday', 'optimizr');
    }
    /* translators: %d: number of days */
    return sprintf(_n('%d day ago', '%d days ago', $gap, 'optimizr'), $gap);
}

function haptic_tracking_money($amount)
{
    $currency = function_exists('get_woocommerce_currency_symbol') ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8') : '€';
    return number_format_i18n($amount, 0) . "\u{00a0}" . $currency;
}

/** Courbe d'une action (SVG), regroupée par semaine au-delà de 14 jours. */
function haptic_tracking_sparkline(array $values, $color)
{
    if (count($values) > 14) {
        $values = array_map('array_sum', array_chunk($values, 7));
    }
    if (count($values) < 2) {
        return '';
    }
    $w = 96;
    $h = 26;
    $max = max(1, max($values));
    $points = [];
    foreach ($values as $i => $v) {
        $points[] = [round($i / (count($values) - 1) * ($w - 4) + 2, 1), round($h - 3 - $v / $max * ($h - 6), 1)];
    }
    $line = '';
    foreach ($points as $i => $p) {
        $line .= ($i ? 'L' : 'M') . $p[0] . ' ' . $p[1];
    }
    $last = end($points);
    $area = $line . 'L' . $last[0] . ' ' . ($h - 1) . 'L' . $points[0][0] . ' ' . ($h - 1) . 'Z';
    return sprintf(
        '<svg class="optimizr-track__spark" viewBox="0 0 %1$d %2$d" aria-hidden="true"><path d="%3$s" fill="%5$s" fill-opacity=".12"/><path d="%4$s" fill="none" stroke="%5$s" stroke-width="1.6" stroke-linejoin="round"/><circle cx="%6$s" cy="%7$s" r="2.4" fill="%5$s"/></svg>',
        $w, $h, esc_attr($area), esc_attr($line), esc_attr($color), esc_attr($last[0]), esc_attr($last[1])
    );
}

function haptic_render_tracking_tab()
{
    $days = haptic_tracking_current_days();
    $view = haptic_tracking_current_view();
    // Points à vérifier, boutique et cartes d'Optimizr Pro : toujours sur tout le site, sans filtre
    $base = haptic_tracking_report($days);
    $report = haptic_tracking_report($days, $view);
    if ($report['filtered']) {
        $report['alerts'] = $base['alerts'];
    }
    // Visites de la période (Optimizr Pro : Google Analytics), pour la courbe et les taux de conversion
    $report['visits'] = haptic_tracking_visits($report);
    $bars = haptic_tracking_bars($report);
    // Barre ouverte : son premier jour doit être celui d'une barre de la période affichée
    $open = array_search($view['day'], array_column($bars, 'day'), true);
    if ($open === false) {
        $open = null;
        $view['day'] = '';
        $report['view'] = $view;
    }
    $groups = haptic_tracking_groups();
    $woo = class_exists('WooCommerce');
    $measured = haptic_cookie_service_id('google_analytics') !== '' || haptic_cookie_service_id('google_tags') !== '';
    // Appareils, heures et éléments utilisés sur la période
    $details = haptic_tracking_details($report);
    ?>
    <div class="optimizr-track">
        <div class="optimizr-track__head">
            <div class="optimizr-page-head">
                <h2 class="optimizr-page-head__title"><?php esc_html_e('Campaign tracking', 'optimizr'); ?></h2>
                <p class="optimizr-page-head__intro"><?php esc_html_e('What your visitors do: contacts, appointments, sales. Counted on the site, without a cookie.', 'optimizr'); ?></p>
            </div>
            <div class="optimizr-track__actions">
                <nav class="optimizr-track__periods" aria-label="<?php esc_attr_e('Period', 'optimizr'); ?>">
                    <?php foreach (haptic_tracking_periods() as $period) : ?>
                        <a href="<?php echo esc_url(haptic_tracking_url($period, $view, ['day' => ''])); ?>" data-track-nav="days:<?php echo esc_attr($period); ?>"<?php echo $period === $days ? ' aria-current="true"' : ''; ?>><?php
                            /* translators: %d: number of days */
                            echo esc_html(sprintf(__('%d days', 'optimizr'), $period));
                        ?></a>
                    <?php endforeach; ?>
                </nav>
                <a class="optimizr-btn optimizr-btn--secondary" href="<?php echo esc_url(haptic_campaigns_url()); ?>"><?php echo wp_kses(haptic_icon('sparkles', 16), haptic_kses_ui()); ?><?php esc_html_e('Campaign tracking wizard', 'optimizr'); ?></a>
            </div>
        </div>

        <?php haptic_render_tracking_filters($report, $groups); ?>

        <?php haptic_render_tracking_hero($report, $groups, $woo, $measured, $bars, $open); ?>

        <div class="optimizr-track__grid">
            <div class="optimizr-track__col">
                <?php haptic_render_tracking_actions($report, $groups); ?>
                <?php haptic_render_tracking_pages($report, $groups); ?>
                <?php haptic_render_tracking_elements($report, $details, $groups); ?>
                <?php
                // Optimizr Pro : sources de visiteurs (Google Analytics 4)
                do_action('haptic_tracking_main', $days, $base);
                if (!haptic_is_pro()) :
                    ?>
                    <section class="optimizr-card optimizr-track__upsell">
                        <div class="optimizr-card__header">
                            <div>
                                <h3 class="optimizr-card__title"><?php esc_html_e('Where visitors come from', 'optimizr'); ?></h3>
                                <p class="optimizr-card__desc"><?php esc_html_e('With Optimizr Pro, visits and conversions for each source (Google search, Google Ads, social networks…) from Google Analytics, next to these figures.', 'optimizr'); ?></p>
                            </div>
                        </div>
                        <div class="optimizr-card__foot">
                            <a class="optimizr-link" href="<?php echo esc_url(HAPTIC_OPTIMIZR_PRO_INFO_URL); ?>" target="_blank" rel="noopener"><?php esc_html_e('Learn more about Optimizr Pro →', 'optimizr'); ?></a>
                        </div>
                    </section>
                <?php endif; ?>
            </div>
            <div class="optimizr-track__col">
                <?php haptic_render_tracking_alerts($base); ?>
                <?php haptic_render_tracking_weekdays($report, $groups); ?>
                <?php haptic_render_tracking_hours($report, $details, $groups); ?>
                <?php haptic_render_tracking_devices($report, $details, $groups); ?>
                <?php haptic_render_tracking_hidden($report, $groups, $measured); ?>
                <?php if ($woo && !empty($base['rows']['purchase'])) {
                    haptic_render_tracking_shop($base);
                } ?>
                <?php do_action('haptic_tracking_aside', $days, $base); ?>
            </div>
        </div>
    </div>
    <?php
}

/** Filtres posés : une étiquette par filtre, qui le retire d'un clic. */
function haptic_render_tracking_filters(array $report, array $groups)
{
    if (!$report['filtered']) {
        return;
    }
    $view = $report['view'];
    $chips = [];
    if ($view['family'] !== '') {
        $chips['family'] = [$groups[$view['family']][0], $groups[$view['family']][1]];
    }
    if ($view['act'] !== '') {
        $row = $report['rows'][$view['act']];
        $chips['act'] = [$row['title'], $groups[$row['group']][1] ?? ''];
    }
    if ($view['path'] !== '') {
        $chips['path'] = [$view['path'], ''];
    }
    if ($view['device'] !== '') {
        $chips['device'] = [haptic_tracking_devices()[$view['device']][1], ''];
    }
    ?>
    <div class="optimizr-track__filters">
        <span class="optimizr-track__filters-label"><?php esc_html_e('Filtered on', 'optimizr'); ?></span>
        <?php foreach ($chips as $key => list($label, $color)) : ?>
            <a class="optimizr-track__chip<?php echo $key === 'path' ? ' optimizr-track__chip--path' : ''; ?>" href="<?php echo esc_url(haptic_tracking_url($report['days'], $view, [$key => ''])); ?>" data-track-nav="clear:<?php echo esc_attr($key); ?>" aria-label="<?php
                /* translators: %s: value of the filter, e.g. "Contacts" or "/contact" */
                echo esc_attr(sprintf(__('Remove the filter: %s', 'optimizr'), $label));
            ?>">
                <?php if ($color !== '') : ?><i style="background:<?php echo esc_attr($color); ?>"></i><?php endif; ?>
                <span><?php echo esc_html($label); ?></span>
                <?php echo wp_kses(haptic_icon('close', 14), haptic_kses_ui()); ?>
            </a>
        <?php endforeach; ?>
        <?php if (count($chips) > 1) : ?>
            <a class="optimizr-link" href="<?php echo esc_url(haptic_tracking_url($report['days'], $view, ['family' => '', 'act' => '', 'path' => '', 'device' => ''])); ?>" data-track-nav="clear:all"><?php esc_html_e('Show everything', 'optimizr'); ?></a>
        <?php endif; ?>
    </div>
    <?php
}

function haptic_render_tracking_hero(array $report, array $groups, $woo, $measured, array $bars, $open)
{
    $days = $report['days'];
    $view = $report['view'];
    $delta = haptic_tracking_delta($report['total'], $report['previous']);
    $since = $report['since'];
    // Moyenne par jour : sur les jours réellement comptés (début du comptage, ou de la note de l'appareil, en cours de période)
    $counted = max(1, count(array_filter($report['current'], function ($day) use ($since) {
        return $day >= $since;
    })));
    // Famille mise en avant : celle du filtre, ou celle de l'action filtrée
    $family = $view['act'] !== '' ? $report['rows'][$view['act']]['group'] : $view['family'];
    ?>
    <section class="optimizr-track__hero" aria-label="<?php esc_attr_e('Summary', 'optimizr'); ?>">
        <div class="optimizr-track__hero-grid">
            <div class="optimizr-track__summary">
                <span class="optimizr-track__eyebrow"><?php
                    /* translators: %d: number of days */
                    echo esc_html(sprintf(__('Last %d days', 'optimizr'), $days));
                ?></span>
                <p class="optimizr-track__total"><strong><?php echo esc_html(number_format_i18n($report['total'])); ?></strong> <?php echo esc_html(_n('conversion', 'conversions', $report['total'], 'optimizr')); ?>
                    <small><?php
                        /* translators: %s: average number of conversions per day */
                        echo esc_html(sprintf(__('· %s a day', 'optimizr'), number_format_i18n($report['total'] / $counted, 1)));
                    ?></small></p>
                <p class="optimizr-track__compare">
                    <?php if ($delta !== null) : ?>
                        <span class="optimizr-track__delta optimizr-track__delta--<?php echo $delta >= 0 ? 'up' : 'down'; ?>"><?php echo esc_html(haptic_tracking_format_delta($delta)); ?></span>
                        <?php
                        /* translators: %d: number of days */
                        echo esc_html(sprintf(__('compared with the previous %d days', 'optimizr'), $days));
                        ?>
                    <?php elseif ($since !== '') : ?>
                        <?php
                        /* translators: %s: date */
                        echo esc_html(sprintf(__('Counted since %s.', 'optimizr'), date_i18n(get_option('date_format'), strtotime($since))));
                        ?>
                    <?php endif; ?>
                </p>
                <div class="optimizr-track__kpis optimizr-track__kpis--<?php echo $woo ? 4 : 3; ?>">
                    <?php foreach ($woo ? ['contact', 'visit', 'engage', 'shop'] : ['contact', 'visit', 'engage'] as $group) :
                        $state = $family === '' ? '' : ($family === $group ? ' is-on' : ' is-dim');
                        ?>
                        <a class="optimizr-track__kpi<?php echo esc_attr($state); ?>" href="<?php echo esc_url(haptic_tracking_url($days, $view, haptic_tracking_toggle($view, 'family', $group))); ?>" data-track-nav="family:<?php echo esc_attr($group); ?>:kpi"<?php echo $view['family'] === $group ? ' aria-current="true"' : ''; ?>>
                            <?php if ($group === 'shop') : ?>
                                <span><i style="background:<?php echo esc_attr($groups[$group][1]); ?>"></i><?php esc_html_e('Sales', 'optimizr'); ?></span><b><?php echo esc_html(haptic_tracking_money($report['revenue'])); ?></b>
                                <small><?php
                                    /* translators: %s: number of orders */
                                    echo esc_html(sprintf(_n('%s order', '%s orders', $report['orders'], 'optimizr'), number_format_i18n($report['orders'])));
                                ?></small>
                            <?php else : ?>
                                <span><i style="background:<?php echo esc_attr($groups[$group][1]); ?>"></i><?php echo esc_html($groups[$group][0]); ?></span><b><?php echo esc_html(number_format_i18n($report['groups'][$group])); ?></b>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php haptic_render_tracking_chart($report, $groups, $woo, $measured, $bars, $open); ?>
        </div>
        <?php
        if ($open !== null) {
            haptic_render_tracking_day($report, $groups, $woo, $measured, $bars, $open);
        }
        $known = $report['seen'] + $report['hidden'];
        if ($measured && $known > 0) :
            $hidden = (int) round($report['hidden'] / $known * 100);
            ?>
            <div class="optimizr-track__consent">
                <p><?php echo wp_kses(sprintf(
                    /* translators: %s: percentage */
                    __('<strong>%s of conversions</strong> come from visitors who refused cookies. Optimizr counts them; Google Analytics and Google Ads do not see them.', 'optimizr'),
                    esc_html(number_format_i18n($hidden) . ' %')
                ), ['strong' => []]); ?></p>
                <div>
                    <div class="optimizr-track__consent-bar"><span style="width:<?php echo esc_attr(100 - $hidden); ?>%"></span><span style="width:<?php echo esc_attr($hidden); ?>%"></span></div>
                    <div class="optimizr-track__consent-keys"><span><?php
                        /* translators: %s: number of conversions */
                        echo esc_html(sprintf(__('%s seen by Google', 'optimizr'), number_format_i18n($report['seen'])));
                    ?></span><span><?php
                        /* translators: %s: number of conversions */
                        echo esc_html(sprintf(__('%s without consent', 'optimizr'), number_format_i18n($report['hidden'])));
                    ?></span></div>
                </div>
            </div>
        <?php endif; ?>
    </section>
    <?php
}

/**
 * Barres empilées par jour (par semaine sur 90 jours), en HTML pour suivre la largeur de la carte. Chaque barre est
 * un lien qui ouvre son détail ; son infobulle est préparée ici et affichée par js/optimizr-tracking.js.
 */
function haptic_render_tracking_chart(array $report, array $groups, $woo, $measured, array $bars, $open)
{
    $keys = $woo ? ['contact', 'visit', 'engage', 'shop'] : ['contact', 'visit', 'engage'];
    $days = $report['current'];
    $view = $report['view'];
    $family = $view['act'] !== '' ? $report['rows'][$view['act']]['group'] : $view['family'];
    $top = (int) (ceil(max(1, max(array_column($bars, 'total'))) / 4) * 4);
    $format = __('M j', 'optimizr');
    ?>
    <div class="optimizr-track__chart<?php echo !empty($report['visits']) ? ' has-visits' : ''; ?>">
        <div class="optimizr-track__legend">
            <?php foreach ($keys as $key) :
                $state = $family === '' ? '' : ($family === $key ? ' is-on' : ' is-dim');
                ?>
                <a class="optimizr-track__pick<?php echo esc_attr($state); ?>" href="<?php echo esc_url(haptic_tracking_url($report['days'], $view, haptic_tracking_toggle($view, 'family', $key))); ?>" data-track-nav="family:<?php echo esc_attr($key); ?>:legend"<?php echo $view['family'] === $key ? ' aria-current="true"' : ''; ?>><i style="background:<?php echo esc_attr($groups[$key][1]); ?>"></i><?php echo esc_html($groups[$key][0]); ?></a>
            <?php endforeach; ?>
        </div>
        <div class="optimizr-track__plot">
            <div class="optimizr-track__axis" aria-hidden="true"><span><?php echo esc_html(number_format_i18n($top)); ?></span><span><?php echo esc_html(number_format_i18n($top / 2)); ?></span><span>0</span></div>
            <div class="optimizr-track__bars<?php echo $open !== null ? ' has-open' : ''; ?>" role="group" aria-label="<?php esc_attr_e('Conversions per day', 'optimizr'); ?>">
                <?php foreach ($bars as $i => $bar) :
                    $label = haptic_tracking_bar_label($bar);
                    /* translators: %s: number of conversions */
                    $count = sprintf(_n('%s conversion', '%s conversions', $bar['total'], 'optimizr'), number_format_i18n($bar['total']));
                    if ($bar['visits'] !== null) {
                        /* translators: %s: number of visits */
                        $count .= ', ' . sprintf(_n('%s visit', '%s visits', $bar['visits'], 'optimizr'), number_format_i18n($bar['visits']));
                    }
                    ?>
                    <a class="optimizr-track__bar<?php echo $i === $open ? ' is-open' : ''; ?>" href="<?php echo esc_url(haptic_tracking_url($report['days'], $view, ['day' => $i === $open ? '' : $bar['day']])); ?>" data-track-nav="day:<?php echo esc_attr($bar['day']); ?>" aria-label="<?php echo esc_attr($label . ' : ' . $count); ?>"<?php echo $i === $open ? ' aria-current="true"' : ''; ?>>
                        <?php if ($bar['total']) : ?>
                            <span class="optimizr-track__fill" style="height:<?php echo esc_attr(round($bar['total'] / $top * 100, 2)); ?>%">
                                <?php foreach ($groups as $key => list(, $color)) :
                                    if (empty($bar['groups'][$key])) {
                                        continue;
                                    }
                                    ?>
                                    <span style="flex-grow:<?php echo esc_attr($bar['groups'][$key]); ?>;background:<?php echo esc_attr($color); ?>"></span>
                                <?php endforeach; ?>
                            </span>
                        <?php endif; ?>
                        <?php haptic_render_tracking_tip($bar, $bars, $report, $groups, $measured); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php haptic_render_tracking_visits($report, $bars, $open); ?>
        <div class="optimizr-track__dates" aria-hidden="true">
            <span><?php echo esc_html(date_i18n($format, strtotime($days[0]))); ?></span>
            <span><?php echo esc_html(date_i18n($format, strtotime(end($days)))); ?></span>
        </div>
        <p class="optimizr-track__hint"><?php esc_html_e('Click a bar to see its details. Click a family, an action or a page to filter.', 'optimizr'); ?></p>
        <?php if (!empty($report['visits'])) : ?>
            <p class="optimizr-track__hint"><?php echo esc_html(haptic_tracking_visits_note($report)); ?></p>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Courbe des visites, sous les barres et sur les mêmes colonnes, avec sa propre échelle : conversions et visites ne
 * se lisent pas sur le même axe. Les jours dont le compte n'est pas terminé ne sont pas tracés. Chaque colonne répond
 * comme sa barre (survol, clic), grâce à js/optimizr-tracking.js ; les chiffres sont aussi dans l'infobulle et dans le
 * libellé de chaque barre.
 */
function haptic_render_tracking_visits(array $report, array $bars, $open)
{
    $visits = $report['visits'] ?? null;
    if (!$visits) {
        return;
    }
    $drawn = array_filter($bars, function ($bar) use ($visits) {
        return $bar['day'] <= $visits['until'];
    });
    $peak = $drawn ? max(array_column($drawn, 'visits')) : 0;
    // Échelle arrondie : 240 → 250, 1 830 → 2 000
    $step = pow(10, max(0, strlen((string) $peak) - 1)) / 2;
    $top = (int) max(4, ceil($peak / $step) * $step);
    $points = [];
    foreach ($drawn as $i => $bar) {
        $points[] = ($i + .5) . ',' . round(100 - $bar['visits'] / $top * 100, 2);
    }
    $total = haptic_tracking_sum_visits($visits, $report['current']);
    $rate = haptic_tracking_rate($report, $report['current']);
    ?>
    <div class="optimizr-track__visits">
        <p class="optimizr-track__visits-head">
            <span><?php
                /* translators: %s: name of the audience tool, e.g. "Google Analytics" */
                echo esc_html($visits['source'] !== '' ? sprintf(__('Visits · %s', 'optimizr'), $visits['source']) : __('Visits', 'optimizr'));
            ?></span>
            <span><?php
                echo wp_kses(sprintf(
                    /* translators: %s: number of visits */
                    _n('<b>%s</b> visit', '<b>%s</b> visits', $total, 'optimizr'),
                    esc_html(number_format_i18n($total))
                ), ['b' => []]);
                if ($rate !== null) {
                    echo ' · ';
                    echo wp_kses(sprintf(
                        /* translators: %s: conversion rate, e.g. "4.2 %" */
                        __('conversion rate <b>%s</b>', 'optimizr'),
                        esc_html(haptic_tracking_format_rate($rate))
                    ), ['b' => []]);
                }
            ?></span>
        </p>
        <div class="optimizr-track__plot optimizr-track__plot--visits">
            <div class="optimizr-track__axis" aria-hidden="true"><span><?php
                /* translators: %s: number of thousands, on a chart axis (12 k = 12,000) */
                echo esc_html($top >= 10000 ? sprintf(_x('%s k', 'thousands, on a chart axis', 'optimizr'), number_format_i18n($top / 1000)) : number_format_i18n($top));
            ?></span><span>0</span></div>
            <div class="optimizr-track__line" aria-hidden="true">
                <svg viewBox="0 0 <?php echo esc_attr(count($bars)); ?> 100" preserveAspectRatio="none" focusable="false">
                    <?php if (count($points) > 1) : ?>
                        <polygon points="<?php echo esc_attr('0.5,100 ' . implode(' ', $points) . ' ' . (count($points) - .5) . ',100'); ?>"/>
                        <polyline points="<?php echo esc_attr(implode(' ', $points)); ?>"/>
                    <?php endif; ?>
                </svg>
                <div class="optimizr-track__line-cols">
                    <?php foreach ($bars as $i => $bar) : ?>
                        <span data-track-col="<?php echo esc_attr($i); ?>"<?php echo $i === $open ? ' class="is-open"' : ''; ?>><?php if (isset($drawn[$i])) : ?><i style="bottom:<?php echo esc_attr(round($bar['visits'] / $top * 100, 2)); ?>%"></i><?php endif; ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <?php
}

/** Explication des visites et du taux de conversion, sous une liste qui les affiche. */
function haptic_tracking_visits_note(array $report)
{
    $source = $report['visits']['source'] !== '' ? $report['visits']['source'] : __('the audience tool', 'optimizr');
    /* translators: %s: name of the audience tool, e.g. "Google Analytics" */
    return sprintf(__('Visits: counted by %s, for visitors who accepted cookies only. Conversion rate: conversions of these same visitors per 100 visits, current day left out.', 'optimizr'), $source);
}

/** Écart avec la moyenne, en toutes lettres : « +40 % par rapport à la moyenne ». */
function haptic_tracking_gap_text($gap)
{
    /* translators: %s: signed percentage, e.g. "+40 %" */
    return sprintf(__('%s compared with the average', 'optimizr'), haptic_tracking_format_delta($gap));
}

/**
 * Contenu de l'infobulle d'une barre, caché dans la barre : date, total et écart avec la moyenne de la période, cinq
 * premières actions, ventes, conversions sans consentement.
 */
function haptic_render_tracking_tip(array $bar, array $bars, array $report, array $groups, $measured)
{
    $gap = haptic_tracking_bar_gap($bar, $bars);
    $actions = array_slice($bar['actions'], 0, 5, true);
    $others = $bar['total'] - array_sum($actions);
    ?>
    <span class="optimizr-track__tipdata" hidden>
        <span class="optimizr-track__tip-title"><?php echo esc_html(haptic_tracking_bar_label($bar)); ?></span>
        <?php if (!$bar['total']) : ?>
            <span class="optimizr-track__tip-total"><?php esc_html_e('No conversion', 'optimizr'); ?></span>
            <?php haptic_render_tracking_tip_visits($bar); ?>
        <?php else : ?>
            <span class="optimizr-track__tip-total"><b><?php echo esc_html(number_format_i18n($bar['total'])); ?></b> <?php echo esc_html(_n('conversion', 'conversions', $bar['total'], 'optimizr')); ?></span>
            <?php if ($gap !== null && abs($gap) > 3) : ?>
                <span class="optimizr-track__tip-gap optimizr-track__trend--<?php echo $gap > 0 ? 'up' : 'down'; ?>"><?php echo esc_html(haptic_tracking_gap_text($gap)); ?></span>
            <?php endif; ?>
            <span class="optimizr-track__tip-rows">
                <?php foreach ($actions as $action => $hits) : ?>
                    <span class="optimizr-track__tip-row"><i style="background:<?php echo esc_attr($groups[$report['rows'][$action]['group']][1] ?? ''); ?>"></i><span><?php echo esc_html($report['rows'][$action]['title']); ?></span><b><?php echo esc_html(number_format_i18n($hits)); ?></b></span>
                <?php endforeach; ?>
                <?php if ($others > 0) : ?>
                    <span class="optimizr-track__tip-row"><i></i><span><?php esc_html_e('Other actions', 'optimizr'); ?></span><b><?php echo esc_html(number_format_i18n($others)); ?></b></span>
                <?php endif; ?>
            </span>
            <?php if ($bar['revenue'] > 0 || ($measured && $bar['hidden'] > 0)) : ?>
                <span class="optimizr-track__tip-rows">
                    <?php if ($bar['revenue'] > 0) : ?>
                        <span class="optimizr-track__tip-row"><span><?php esc_html_e('Sales', 'optimizr'); ?></span><b><?php echo esc_html(haptic_tracking_money($bar['revenue'])); ?></b></span>
                    <?php endif; ?>
                    <?php if ($measured && $bar['hidden'] > 0) : ?>
                        <span class="optimizr-track__tip-row"><span><?php esc_html_e('Not seen by Google', 'optimizr'); ?></span><b><?php echo esc_html(number_format_i18n($bar['hidden'])); ?></b></span>
                    <?php endif; ?>
                </span>
            <?php endif; ?>
            <?php haptic_render_tracking_tip_visits($bar); ?>
        <?php endif; ?>
        <span class="optimizr-track__tip-hint"><?php esc_html_e('Click to see the details', 'optimizr'); ?></span>
    </span>
    <?php
}

/** Lignes « Visites » et « Taux de conversion » de l'infobulle d'une barre. */
function haptic_render_tracking_tip_visits(array $bar)
{
    if ($bar['visits'] === null) {
        return;
    }
    ?>
    <span class="optimizr-track__tip-rows">
        <span class="optimizr-track__tip-row"><span><?php echo esc_html(haptic_tracking_visits_label($bar)); ?></span><b><?php echo esc_html(number_format_i18n($bar['visits'])); ?></b></span>
        <?php if ($bar['rate'] !== null) : ?>
            <span class="optimizr-track__tip-row"><span><?php esc_html_e('Conversion rate', 'optimizr'); ?></span><b><?php echo esc_html(haptic_tracking_format_rate($bar['rate'])); ?></b></span>
        <?php endif; ?>
    </span>
    <?php
}

/** Libellé des visites d'une barre : « Visites », ou « Visites (en cours) » tant que le compte n'est pas terminé. */
function haptic_tracking_visits_label(array $bar)
{
    return $bar['partial'] ? __('Visits (count in progress)', 'optimizr') : __('Visits', 'optimizr');
}

/**
 * Détail de la barre ouverte, sous le graphique : par action, par page, et des repères (moyenne de la période,
 * semaine précédente, accord des visiteurs, ventes). Chaque action et chaque page y est un filtre.
 */
function haptic_render_tracking_day(array $report, array $groups, $woo, $measured, array $bars, $open)
{
    $bar = $bars[$open];
    $view = $report['view'];
    $days = $report['days'];
    $week = count($bar['days']) > 1;
    $detail = haptic_tracking_bar_detail($bar, $report);
    $gap = haptic_tracking_bar_gap($bar, $bars);
    $average = array_sum(array_column($bars, 'total')) / max(1, count($bars));

    // Mêmes jours une semaine plus tôt, si Optimizr comptait déjà
    $shifted = array_map(function ($day) {
        return gmdate('Y-m-d', strtotime($day . ' -7 days'));
    }, $bar['days']);
    $since = $report['since'];
    $before = null;
    if ($since !== '' && $since <= $shifted[0]) {
        $before = 0;
        foreach ($report['rows'] as $action => $row) {
            if ($row['match']) {
                $before += haptic_tracking_sum($report['data'][$action] ?? [], $shifted);
            }
        }
    }
    $max_action = max(1, $detail['actions'] ? max($detail['actions']) : 1);
    $max_page = max(1, $detail['pages'] ? max($detail['pages']) : 1);
    $pages = array_slice($detail['pages'], 0, 8, true);
    ?>
    <div class="optimizr-track__day" id="optimizr-track-day" tabindex="-1" role="region" aria-labelledby="optimizr-track-day-title">
        <div class="optimizr-track__day-head">
            <div>
                <h3 class="optimizr-track__day-title" id="optimizr-track-day-title"><?php echo esc_html(haptic_tracking_bar_label($bar)); ?></h3>
                <p class="optimizr-track__day-sub">
                    <?php if (!$bar['total']) : ?>
                        <?php esc_html_e('No conversion', 'optimizr'); ?>
                    <?php else : ?>
                        <b><?php echo esc_html(number_format_i18n($bar['total'])); ?></b> <?php echo esc_html(_n('conversion', 'conversions', $bar['total'], 'optimizr')); ?>
                        <?php if ($gap !== null && abs($gap) > 3) : ?>
                            <span class="optimizr-track__delta optimizr-track__delta--<?php echo $gap > 0 ? 'up' : 'down'; ?>"><?php echo esc_html(haptic_tracking_gap_text($gap)); ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </p>
            </div>
            <div class="optimizr-track__day-nav">
                <?php foreach ([[$open - 1, 'chevron-left', $week ? __('Previous week', 'optimizr') : __('Previous day', 'optimizr')], [$open + 1, 'chevron-right', $week ? __('Next week', 'optimizr') : __('Next day', 'optimizr')]] as list($index, $icon, $label)) : ?>
                    <?php if (isset($bars[$index])) : ?>
                        <a class="optimizr-track__day-btn" href="<?php echo esc_url(haptic_tracking_url($days, $view, ['day' => $bars[$index]['day']])); ?>" data-track-nav="day:<?php echo esc_attr($icon); ?>" aria-label="<?php echo esc_attr($label); ?>" title="<?php echo esc_attr($label); ?>"><?php echo wp_kses(haptic_icon($icon, 16), haptic_kses_ui()); ?></a>
                    <?php else : ?>
                        <span class="optimizr-track__day-btn is-disabled" aria-hidden="true"><?php echo wp_kses(haptic_icon($icon, 16), haptic_kses_ui()); ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
                <a class="optimizr-track__day-btn" href="<?php echo esc_url(haptic_tracking_url($days, $view, ['day' => ''])); ?>" data-track-nav="day:<?php echo esc_attr($bar['day']); ?>" aria-label="<?php esc_attr_e('Close the details', 'optimizr'); ?>" title="<?php esc_attr_e('Close the details', 'optimizr'); ?>"><?php echo wp_kses(haptic_icon('close', 16), haptic_kses_ui()); ?></a>
            </div>
        </div>
        <div class="optimizr-track__day-grid">
            <div>
                <h4 class="optimizr-track__day-label"><?php esc_html_e('By action', 'optimizr'); ?></h4>
                <?php if (!$detail['actions']) : ?>
                    <p class="optimizr-track__day-empty"><?php echo esc_html($week ? __('Nothing was counted that week.', 'optimizr') : __('Nothing was counted that day.', 'optimizr')); ?></p>
                <?php else : ?>
                    <ul class="optimizr-track__day-list">
                        <?php foreach ($detail['actions'] as $action => $hits) :
                            $row = $report['rows'][$action];
                            $color = $groups[$row['group']][1] ?? '';
                            ?>
                            <li class="<?php echo $row['match'] ? '' : 'is-dim'; ?>">
                                <a href="<?php echo esc_url(haptic_tracking_url($days, $view, haptic_tracking_toggle($view, 'act', $action))); ?>" data-track-nav="act:<?php echo esc_attr($action); ?>:day"<?php echo $view['act'] === $action ? ' aria-current="true"' : ''; ?>><i style="background:<?php echo esc_attr($color); ?>"></i><?php echo esc_html($row['title']); ?></a>
                                <b><?php echo esc_html(number_format_i18n($hits)); ?></b>
                                <span class="optimizr-track__day-bar"><span style="width:<?php echo esc_attr(round($hits / $max_action * 100, 2)); ?>%;background:<?php echo esc_attr($color); ?>"></span></span>
                                <?php if (haptic_tracking_is_step($action)) : ?><span class="optimizr-track__note"><?php esc_html_e('step, not counted in the total', 'optimizr'); ?></span><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
            <div>
                <h4 class="optimizr-track__day-label"><?php esc_html_e('By page', 'optimizr'); ?></h4>
                <?php if (!$pages) : ?>
                    <p class="optimizr-track__day-empty">—</p>
                <?php else : ?>
                    <ul class="optimizr-track__day-list">
                        <?php foreach ($pages as $page => $hits) : ?>
                            <li>
                                <a class="optimizr-track__path" href="<?php echo esc_url(haptic_tracking_url($days, $view, haptic_tracking_toggle($view, 'path', (string) $page))); ?>" data-track-nav="path:<?php echo esc_attr($page); ?>:day"<?php echo $view['path'] === (string) $page ? ' aria-current="true"' : ''; ?>><?php echo esc_html($page); ?></a>
                                <b><?php echo esc_html(number_format_i18n($hits)); ?></b>
                                <span class="optimizr-track__day-bar"><span style="width:<?php echo esc_attr(round($hits / $max_page * 100, 2)); ?>%"></span></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if (count($detail['pages']) > count($pages)) : ?>
                        <p class="optimizr-track__note"><?php
                            $more = count($detail['pages']) - count($pages);
                            /* translators: %s: number of pages */
                            echo esc_html(sprintf(_n('and %s other page', 'and %s other pages', $more, 'optimizr'), number_format_i18n($more)));
                        ?></p>
                    <?php endif; ?>
                <?php endif; ?>
                <?php haptic_render_tracking_day_sources($bar, $report); ?>
            </div>
            <div>
                <h4 class="optimizr-track__day-label"><?php esc_html_e('Benchmarks', 'optimizr'); ?></h4>
                <dl class="optimizr-track__day-facts">
                    <div><dt><?php esc_html_e('Average over the period', 'optimizr'); ?></dt><dd><?php
                        echo esc_html(sprintf(
                            $week
                                /* translators: %s: average number of conversions */
                                ? __('%s a week', 'optimizr')
                                /* translators: %s: average number of conversions */
                                : __('%s a day', 'optimizr'),
                            number_format_i18n($average, 1)
                        ));
                    ?></dd></div>
                    <?php if ($before !== null) : ?>
                        <div><dt><?php echo esc_html($week ? __('Previous week', 'optimizr') : __('Same day, week before', 'optimizr')); ?></dt><dd><?php echo esc_html(number_format_i18n($before)); ?></dd></div>
                    <?php endif; ?>
                    <?php if ($bar['visits'] !== null) : ?>
                        <div><dt><?php echo esc_html(haptic_tracking_visits_label($bar)); ?></dt><dd><?php echo esc_html(number_format_i18n($bar['visits'])); ?></dd></div>
                        <?php if ($bar['rate'] !== null) : ?>
                            <div title="<?php echo esc_attr(haptic_tracking_visits_note($report)); ?>"><dt><?php esc_html_e('Conversion rate', 'optimizr'); ?></dt><dd><?php echo esc_html(haptic_tracking_format_rate($bar['rate'])); ?></dd></div>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($measured && $bar['seen'] + $bar['hidden'] > 0) : ?>
                        <div><dt><?php esc_html_e('Seen by Google', 'optimizr'); ?></dt><dd><?php echo esc_html(number_format_i18n($bar['seen'])); ?></dd></div>
                        <div><dt><?php esc_html_e('Not seen by Google', 'optimizr'); ?></dt><dd><?php echo esc_html(number_format_i18n($bar['hidden'])); ?></dd></div>
                    <?php endif; ?>
                    <?php if ($woo && isset($bar['actions']['purchase'])) : ?>
                        <div><dt><?php esc_html_e('Sales', 'optimizr'); ?></dt><dd><?php echo esc_html(haptic_tracking_money($bar['revenue'])); ?></dd></div>
                    <?php endif; ?>
                </dl>
                <?php
                // Boutique : les étapes d'achat du jour, du panier à la commande
                $shop = array_intersect_key($detail['actions'], ['add_to_cart' => 1, 'begin_checkout' => 1, 'purchase' => 1]);
                if ($woo && $shop) :
                    ?>
                    <h4 class="optimizr-track__day-label"><?php esc_html_e('Shop', 'optimizr'); ?></h4>
                    <dl class="optimizr-track__day-facts">
                        <?php foreach (['add_to_cart', 'begin_checkout', 'purchase'] as $step) : ?>
                            <?php if (isset($report['rows'][$step])) : ?>
                                <div><dt><?php echo esc_html($report['rows'][$step]['title']); ?></dt><dd><?php echo esc_html(number_format_i18n($detail['actions'][$step] ?? 0)); ?></dd></div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </dl>
                <?php endif; ?>
                <?php if ($detail['elements']) :
                    $max_element = max(1, $detail['elements'][0]['hits']);
                    ?>
                    <h4 class="optimizr-track__day-label"><?php esc_html_e('What was used', 'optimizr'); ?></h4>
                    <ul class="optimizr-track__day-list">
                        <?php foreach (array_slice($detail['elements'], 0, 5) as $item) :
                            $row = $report['rows'][$item['action']];
                            $color = $groups[$row['group']][1] ?? '';
                            ?>
                            <li>
                                <span class="optimizr-track__element" title="<?php echo esc_attr($row['title']); ?>"><i style="background:<?php echo esc_attr($color); ?>"></i><?php echo esc_html(haptic_tracking_element_label($item['action'], $item['element'])); ?></span>
                                <b><?php echo esc_html(number_format_i18n($item['hits'])); ?></b>
                                <span class="optimizr-track__day-bar"><span style="width:<?php echo esc_attr(round($item['hits'] / $max_element * 100, 2)); ?>%;background:<?php echo esc_attr($color); ?>"></span></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($week) : ?>
                    <h4 class="optimizr-track__day-label"><?php esc_html_e('By day', 'optimizr'); ?></h4>
                    <dl class="optimizr-track__day-facts">
                        <?php foreach ($bar['days'] as $day) :
                            $hits = 0;
                            foreach ($report['rows'] as $action => $row) {
                                $hits += $row['match'] ? (int) ($report['data'][$action][$day]['hits'] ?? 0) : 0;
                            }
                            ?>
                            <div><dt><?php echo esc_html(date_i18n(__('l, F j', 'optimizr'), strtotime($day))); ?></dt><dd><?php echo esc_html(number_format_i18n($hits)); ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($detail['hours']) :
            $max_hour = max($detail['hours']);
            ?>
            <h4 class="optimizr-track__day-label optimizr-track__day-label--hours"><?php esc_html_e('By hour', 'optimizr'); ?></h4>
            <div class="optimizr-track__hourly">
            <div class="optimizr-track__hours">
                <?php for ($hour = 0; $hour < 24; $hour++) :
                    $hits = $detail['hours'][$hour] ?? 0;
                    ?>
                    <span class="optimizr-track__hour" title="<?php echo esc_attr(haptic_tracking_hour_range($hour, $hour + 1) . ' : ' . number_format_i18n($hits)); ?>">
                        <?php if ($hits) : ?><span class="optimizr-track__fill" style="height:<?php echo esc_attr(round($hits / $max_hour * 100, 2)); ?>%"><span></span></span><?php endif; ?>
                    </span>
                <?php endfor; ?>
            </div>
            <?php haptic_render_tracking_hours_axis(); ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

/** Détail d'une barre : d'où venaient les visites de ces jours, les six premières sources puis le reste. */
function haptic_render_tracking_day_sources(array $bar, array $report)
{
    $sources = [];
    foreach ($bar['days'] as $day) {
        foreach ($report['visits']['sources'][$day] ?? [] as $name => $count) {
            $sources[$name] = ($sources[$name] ?? 0) + $count;
        }
    }
    $sources = array_filter($sources);
    if (!$sources) {
        return;
    }
    arsort($sources);
    $max = max($sources);
    $top = array_slice($sources, 0, 6, true);
    $others = array_sum($sources) - array_sum($top);
    if ($others > 0) {
        $top[__('Other sources', 'optimizr')] = $others;
    }
    ?>
    <h4 class="optimizr-track__day-label"><?php
        /* translators: %s: name of the audience tool, e.g. "Google Analytics" */
        echo esc_html($report['visits']['source'] !== '' ? sprintf(__('Where visits came from · %s', 'optimizr'), $report['visits']['source']) : __('Where visits came from', 'optimizr'));
    ?></h4>
    <ul class="optimizr-track__day-list">
        <?php foreach ($top as $name => $count) : ?>
            <li>
                <span class="optimizr-track__element"><?php echo esc_html($name); ?></span>
                <b><?php echo esc_html(number_format_i18n($count)); ?></b>
                <span class="optimizr-track__day-bar"><span style="width:<?php echo esc_attr(round($count / $max * 100, 2)); ?>%"></span></span>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ($bar['partial']) : ?>
        <p class="optimizr-track__note"><?php esc_html_e('Count in progress for the current day.', 'optimizr'); ?></p>
    <?php endif; ?>
    <?php
}

/** Heure en clair : « 14 h ». */
function haptic_tracking_hour_label($hour)
{
    /* translators: %d: hour of the day, from 0 to 24 */
    return sprintf(__('%d:00', 'optimizr'), $hour);
}

/** Créneau en clair : « de 9 h à 12 h ». */
function haptic_tracking_hour_range($from, $to)
{
    /* translators: 1: hour of the day, e.g. "9:00", 2: hour of the day, e.g. "12:00" */
    return sprintf(__('%1$s to %2$s', 'optimizr'), haptic_tracking_hour_label($from), haptic_tracking_hour_label($to));
}

/** Repères sous les 24 barres d'heures : 0 h, 6 h, 12 h, 18 h. */
function haptic_render_tracking_hours_axis()
{
    ?>
    <div class="optimizr-track__hours-axis" aria-hidden="true">
        <?php foreach ([0, 6, 12, 18] as $hour) : ?>
            <span><?php echo esc_html(haptic_tracking_hour_label($hour)); ?></span>
        <?php endforeach; ?>
    </div>
    <?php
}

/** Pied des cartes qui dépendent de la table en version 2, si ce détail n'est noté que depuis une partie de la période. */
function haptic_render_tracking_detail_since(array $report, array $details)
{
    if ($details['since'] === '' || $details['since'] <= $report['current'][0]) {
        return;
    }
    ?>
    <div class="optimizr-card__foot">
        <span><?php
            /* translators: %s: date */
            echo esc_html(sprintf(__('Recorded since %s.', 'optimizr'), date_i18n(get_option('date_format'), strtotime($details['since']))));
        ?></span>
    </div>
    <?php
}

/**
 * Carte « Appareils » : conversions de la vue par type d'appareil, aux couleurs des familles. Chaque appareil est un
 * filtre. Tant que rien n'a été noté, la carte annonce ce qui va l'être.
 */
function haptic_render_tracking_devices(array $report, array $details, array $groups)
{
    if (!haptic_tracking_has_detail()) {
        return;
    }
    $view = $report['view'];
    $known = array_sum(array_column($details['devices'], 'total'));
    $max = max(1, max(array_column($details['devices'], 'total')));
    ?>
    <section class="optimizr-card">
        <div class="optimizr-card__header">
            <h3 class="optimizr-card__title"><?php esc_html_e('Devices', 'optimizr'); ?></h3>
            <?php if ($known) : ?><span class="optimizr-card__desc"><?php esc_html_e('click to filter', 'optimizr'); ?></span><?php endif; ?>
        </div>
        <?php if (!$known) : ?>
            <p class="optimizr-card__empty"><?php echo esc_html($report['filtered']
                ? __('No conversion matches this filter over the period.', 'optimizr')
                : __('Optimizr now also records the type of device, the time of day and what was used (number, file, form, button). The next conversions will appear here.', 'optimizr')); ?></p>
        <?php else : ?>
            <div class="optimizr-card__body">
                <ul class="optimizr-track__pages">
                    <?php foreach (haptic_tracking_devices() as $key => list(, $label)) :
                        $device = $details['devices'][$key];
                        ?>
                        <li class="<?php echo $view['device'] === $key ? 'is-selected' : ''; ?>">
                            <a class="optimizr-track__name" href="<?php echo esc_url(haptic_tracking_url($report['days'], $view, haptic_tracking_toggle($view, 'device', $key))); ?>" data-track-nav="device:<?php echo esc_attr($key); ?>"<?php echo $view['device'] === $key ? ' aria-current="true"' : ''; ?>><?php echo esc_html($label); ?></a>
                            <span class="optimizr-track__pagecount">
                                <span class="optimizr-track__trend optimizr-track__trend--flat"><?php echo esc_html(number_format_i18n($device['total'] / $known * 100) . ' %'); ?></span>
                                <b><?php echo esc_html(number_format_i18n($device['total'])); ?></b>
                            </span>
                            <span class="optimizr-track__pagebar">
                                <?php foreach ($groups as $group => list($group_label, $color)) :
                                    if (empty($device['groups'][$group])) {
                                        continue;
                                    }
                                    ?>
                                    <span style="width:<?php echo esc_attr(round($device['groups'][$group] / $max * 100, 2)); ?>%;background:<?php echo esc_attr($color); ?>" title="<?php echo esc_attr($group_label . ' · ' . number_format_i18n($device['groups'][$group])); ?>"></span>
                                <?php endforeach; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php haptic_render_tracking_detail_since($report, $details); ?>
        <?php endif; ?>
    </section>
    <?php
}

/**
 * Carte « Heures » : conversions de la vue par heure de la journée (24 barres aux couleurs des familles), puis par
 * jour de la semaine et créneau de trois heures (tableau teinté selon le nombre), et le créneau le plus actif.
 * Heures du site (réglage « Fuseau horaire »).
 */
function haptic_render_tracking_hours(array $report, array $details, array $groups)
{
    global $wp_locale;
    if (!$details['timed']) {
        return;
    }
    $max_hour = max(1, max(array_column($details['hours'], 'total')));
    $max_slot = 1;
    $best = [0, 0];
    foreach ($details['slots'] as $weekday => $slots) {
        foreach ($slots as $slot => $hits) {
            if ($hits > $max_slot) {
                $max_slot = $hits;
                $best = [$weekday, $slot];
            }
        }
    }
    $start = (int) get_option('start_of_week', 1);
    ?>
    <section class="optimizr-card">
        <div class="optimizr-card__header">
            <h3 class="optimizr-card__title"><?php esc_html_e('Hours', 'optimizr'); ?></h3>
            <span class="optimizr-card__desc"><?php esc_html_e('site time', 'optimizr'); ?></span>
        </div>
        <div class="optimizr-card__body">
            <div class="optimizr-track__hourly">
            <div class="optimizr-track__hours">
                <?php foreach ($details['hours'] as $hour => $item) : ?>
                    <span class="optimizr-track__hour" title="<?php echo esc_attr(haptic_tracking_hour_range($hour, $hour + 1) . ' : ' . number_format_i18n($item['total'])); ?>">
                        <?php if ($item['total']) : ?>
                            <span class="optimizr-track__fill" style="height:<?php echo esc_attr(round($item['total'] / $max_hour * 100, 2)); ?>%">
                                <?php foreach ($groups as $key => list(, $color)) :
                                    if (empty($item['groups'][$key])) {
                                        continue;
                                    }
                                    ?>
                                    <span style="flex-grow:<?php echo esc_attr($item['groups'][$key]); ?>;background:<?php echo esc_attr($color); ?>"></span>
                                <?php endforeach; ?>
                            </span>
                        <?php endif; ?>
                    </span>
                <?php endforeach; ?>
            </div>
            <?php haptic_render_tracking_hours_axis(); ?>
            </div>
            <table class="optimizr-track__heat">
                <caption class="screen-reader-text"><?php esc_html_e('Conversions by day of the week and three-hour slot', 'optimizr'); ?></caption>
                <thead><tr>
                    <td></td>
                    <?php for ($slot = 0; $slot < 8; $slot++) : ?>
                        <th scope="col" title="<?php echo esc_attr(haptic_tracking_hour_range($slot * 3, $slot * 3 + 3)); ?>"><?php echo esc_html(haptic_tracking_hour_label($slot * 3)); ?></th>
                    <?php endfor; ?>
                </tr></thead>
                <tbody>
                    <?php for ($i = 0; $i < 7; $i++) :
                        $weekday = ($start + $i) % 7;
                        $name = $wp_locale->get_weekday($weekday);
                        ?>
                        <tr>
                            <th scope="row" title="<?php echo esc_attr($name); ?>"><?php echo esc_html($wp_locale->get_weekday_abbrev($name)); ?></th>
                            <?php foreach ($details['slots'][$weekday] as $slot => $hits) :
                                $heat = $hits / $max_slot;
                                ?>
                                <td class="<?php echo $heat > .55 ? 'is-hot' : ''; ?>"<?php echo $hits ? ' style="background:rgba(56,88,233,' . esc_attr(round(.08 + $heat * .87, 2)) . ')"' : ''; ?> title="<?php echo esc_attr($name . ', ' . haptic_tracking_hour_range($slot * 3, $slot * 3 + 3) . ' : ' . number_format_i18n($hits)); ?>"><?php echo $hits ? esc_html(number_format_i18n($hits)) : ''; ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
            <?php if ($max_slot >= 3) : ?>
                <p class="optimizr-track__weeknote"><?php echo wp_kses(sprintf(
                    /* translators: 1: day of the week, 2: time slot, e.g. "9:00 to 12:00", 3: number of conversions */
                    __('Busiest slot: <strong>%1$s, %2$s</strong>, with %3$s conversions.', 'optimizr'),
                    esc_html($wp_locale->get_weekday($best[0])),
                    esc_html(haptic_tracking_hour_range($best[1] * 3, $best[1] * 3 + 3)),
                    esc_html(number_format_i18n($max_slot))
                ), ['strong' => []]); ?></p>
            <?php endif; ?>
        </div>
        <?php haptic_render_tracking_detail_since($report, $details); ?>
    </section>
    <?php
}

/**
 * Carte « Ce qui est utilisé » : les éléments du site qui servent le plus (numéro appelé, fichier téléchargé,
 * formulaire envoyé, texte du bouton, produit ajouté au panier). Chaque ligne filtre sur son action.
 */
function haptic_render_tracking_elements(array $report, array $details, array $groups)
{
    if (!$details['elements']) {
        return;
    }
    $view = $report['view'];
    $limit = $view['act'] !== '' ? 12 : 8;
    $items = array_slice($details['elements'], 0, $limit);
    $max = max(1, $items[0]['hits']);
    $more = count($details['elements']) - count($items);
    ?>
    <section class="optimizr-card">
        <div class="optimizr-card__header">
            <h3 class="optimizr-card__title"><?php esc_html_e('What is used', 'optimizr'); ?></h3>
            <span class="optimizr-card__desc"><?php esc_html_e('number, file, form, button', 'optimizr'); ?></span>
        </div>
        <div class="optimizr-card__body">
            <ul class="optimizr-track__day-list optimizr-track__elements">
                <?php foreach ($items as $item) :
                    $row = $report['rows'][$item['action']];
                    $color = $groups[$row['group']][1] ?? '';
                    ?>
                    <li>
                        <a href="<?php echo esc_url(haptic_tracking_url($report['days'], $view, haptic_tracking_toggle($view, 'act', $item['action']))); ?>" data-track-nav="<?php echo esc_attr('act:' . $item['action'] . ':element:' . $item['element']); ?>"><i style="background:<?php echo esc_attr($color); ?>"></i><?php echo esc_html(haptic_tracking_element_label($item['action'], $item['element'])); ?><?php if ($view['act'] === '') : ?> <small><?php echo esc_html($row['title']); ?></small><?php endif; ?></a>
                        <b><?php echo esc_html(number_format_i18n($item['hits'])); ?></b>
                        <span class="optimizr-track__day-bar"><span style="width:<?php echo esc_attr(round($item['hits'] / $max * 100, 2)); ?>%;background:<?php echo esc_attr($color); ?>"></span></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($more > 0) : ?>
                <p class="optimizr-track__note"><?php
                    /* translators: %s: number of items */
                    echo esc_html(sprintf(_n('and %s other', 'and %s others', $more, 'optimizr'), number_format_i18n($more)));
                ?></p>
            <?php endif; ?>
        </div>
        <?php haptic_render_tracking_detail_since($report, $details); ?>
    </section>
    <?php
}

function haptic_render_tracking_actions(array $report, array $groups)
{
    $tracked = count(array_filter(array_column($report['rows'], 'tracked')));
    $view = $report['view'];
    $picked = $view['family'] !== '' || $view['act'] !== '';
    $alerting = [];
    foreach ($report['alerts'] as $alert) {
        $alerting[] = $alert[1];
    }
    ?>
    <section class="optimizr-card">
        <div class="optimizr-card__header">
            <h3 class="optimizr-card__title"><?php esc_html_e('Conversions by action', 'optimizr'); ?></h3>
            <span class="optimizr-card__desc"><?php
                /* translators: %s: number of tracked actions */
                echo esc_html(sprintf(_n('%s action tracked', '%s actions tracked', $tracked, 'optimizr'), number_format_i18n($tracked)));
            ?></span>
        </div>
        <div class="optimizr-track__table-wrap">
            <table class="optimizr-track__table">
                <thead><tr>
                    <th scope="col"><?php esc_html_e('Action', 'optimizr'); ?></th>
                    <th scope="col" class="is-num"><?php esc_html_e('Number', 'optimizr'); ?></th>
                    <th scope="col" class="is-num"><?php esc_html_e('Change', 'optimizr'); ?></th>
                    <th scope="col" class="is-num"><?php esc_html_e('Trend', 'optimizr'); ?></th>
                    <th scope="col"><?php esc_html_e('Last', 'optimizr'); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($groups as $group => list($label, $color)) :
                    $rows = array_filter($report['rows'], function ($row) use ($group) {
                        return $row['group'] === $group;
                    });
                    if (!$rows) {
                        continue;
                    }
                    ?>
                    <tr class="optimizr-track__group"><td colspan="5"><a href="<?php echo esc_url(haptic_tracking_url($report['days'], $view, haptic_tracking_toggle($view, 'family', $group))); ?>" data-track-nav="family:<?php echo esc_attr($group); ?>:table"<?php echo $view['family'] === $group ? ' aria-current="true"' : ''; ?>><i style="background:<?php echo esc_attr($color); ?>"></i><?php echo esc_html($label); ?></a></td></tr>
                    <?php foreach ($rows as $key => $row) :
                        $delta = haptic_tracking_delta($row['count'], $row['previous']);
                        $trend = $delta === null || abs($delta) <= 3 ? 'flat' : ($delta > 0 ? 'up' : 'down');
                        if (!$row['tracked']) {
                            $status = ['off', _x('Not tracked', 'conversion', 'optimizr')];
                        } elseif ($row['last'] === '') {
                            $status = ['warn', __('Not seen yet', 'optimizr')];
                        } else {
                            $stalled = false;
                            foreach ($alerting as $title) {
                                $stalled = $stalled || strpos($title, $row['title']) === 0;
                            }
                            $status = [$stalled ? 'bad' : 'ok', haptic_tracking_ago($row['last'])];
                        }
                        $classes = trim(($row['tracked'] ? '' : 'is-off') . ($picked && $row['match'] ? ' is-selected' : ''));
                        ?>
                        <tr class="<?php echo esc_attr($classes); ?>">
                            <th scope="row"><a href="<?php echo esc_url(haptic_tracking_url($report['days'], $view, haptic_tracking_toggle($view, 'act', $key))); ?>" data-track-nav="act:<?php echo esc_attr($key); ?>:table"<?php echo $view['act'] === $key ? ' aria-current="true"' : ''; ?>><?php echo esc_html($row['title']); ?></a><?php if (haptic_tracking_is_step($key)) : ?><span class="optimizr-track__note"><?php esc_html_e('step, not counted in the total', 'optimizr'); ?></span><?php endif; ?></th>
                            <td class="is-num"><b><?php echo $row['tracked'] || $row['count'] ? esc_html(number_format_i18n($row['count'])) : '—'; ?></b></td>
                            <td class="is-num"><span class="optimizr-track__trend optimizr-track__trend--<?php echo esc_attr($trend); ?>"><?php echo esc_html(haptic_tracking_format_delta($delta)); ?></span></td>
                            <td class="is-num"><?php echo $row['tracked'] ? haptic_tracking_sparkline($row['series'], $color) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG construit et échappé par haptic_tracking_sparkline() ?></td>
                            <td><span class="optimizr-status optimizr-status--<?php echo esc_attr($status[0]); ?>"><?php echo esc_html($status[1]); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="optimizr-card__foot">
            <span><?php echo esc_html($view['path'] !== ''
                /* translators: %s: path of a page, e.g. "/contact" */
                ? sprintf(__('Figures for the page %s only.', 'optimizr'), $view['path'])
                : __('A greyed-out action is not tracked.', 'optimizr')); ?></span>
            <a class="optimizr-link" href="<?php echo esc_url(haptic_campaigns_url(['step' => 'conversions'])); ?>"><?php esc_html_e('Choose the tracked actions →', 'optimizr'); ?></a>
        </div>
    </section>
    <?php
}

function haptic_render_tracking_pages(array $report, array $groups)
{
    $view = $report['view'];
    if (!$report['pages'] && !$report['filtered']) {
        return;
    }
    $max = $report['pages'] ? max(1, array_sum(reset($report['pages']))) : 1;
    $visits = !empty($report['visits']['pages']);
    // Recherches qui amènent sur chaque page, fournies par une autre extension (Optimizr Pro : Search Console) :
    // [chemin => [recherche => clics]]
    $queries = $report['pages'] ? (array) apply_filters('haptic_tracking_page_queries', [], array_map('strval', array_keys($report['pages'])), $report) : [];
    ?>
    <section class="optimizr-card">
        <div class="optimizr-card__header">
            <h3 class="optimizr-card__title"><?php esc_html_e('Pages that convert', 'optimizr'); ?></h3>
            <span class="optimizr-card__desc"><?php esc_html_e('page where the action happened', 'optimizr'); ?></span>
        </div>
        <?php if (!$report['pages']) : ?>
            <p class="optimizr-card__empty"><?php esc_html_e('No conversion matches this filter over the period.', 'optimizr'); ?></p>
        <?php else : ?>
            <div class="optimizr-card__body">
                <?php if ($visits) : ?>
                    <p class="optimizr-track__pages-head" aria-hidden="true"><span class="optimizr-track__pagecol--visits"><?php esc_html_e('Visits', 'optimizr'); ?></span><span><?php echo esc_html_x('Rate', 'conversion rate, column heading', 'optimizr'); ?></span><span><?php echo esc_html_x('Conv.', 'conversions, column heading', 'optimizr'); ?></span></p>
                <?php endif; ?>
                <ul class="optimizr-track__pages<?php echo $visits ? ' has-visits' : ''; ?>">
                    <?php foreach ($report['pages'] as $page => $by_group) :
                        $page = (string) $page;
                        $total = array_sum($by_group);
                        $before = $report['page_stats'][$page]['previous'] ?? null;
                        $delta = haptic_tracking_delta($total, (int) $before);
                        $trend = $delta === null || abs($delta) <= 3 ? 'flat' : ($delta > 0 ? 'up' : 'down');
                        ?>
                        <li class="<?php echo $view['path'] === $page ? 'is-selected' : ''; ?>">
                            <span class="optimizr-track__pagename">
                                <a class="optimizr-track__path" href="<?php echo esc_url(haptic_tracking_url($report['days'], $view, haptic_tracking_toggle($view, 'path', $page))); ?>" data-track-nav="path:<?php echo esc_attr($page); ?>:list"<?php echo $view['path'] === $page ? ' aria-current="true"' : ''; ?>><?php echo esc_html($page); ?></a>
                                <a class="optimizr-track__open" href="<?php echo esc_url(home_url($page)); ?>" target="_blank" rel="noopener" aria-label="<?php
                                    /* translators: %s: path of a page, e.g. "/contact" */
                                    echo esc_attr(sprintf(__('Open the page %s in a new tab', 'optimizr'), $page));
                                ?>">↗</a>
                            </span>
                            <span class="optimizr-track__pagecount">
                                <?php if ($before !== null) : ?>
                                    <span class="optimizr-track__trend optimizr-track__trend--<?php echo esc_attr($before ? $trend : 'up'); ?>" title="<?php
                                        /* translators: 1: number of conversions over the previous period, 2: number of days */
                                        echo esc_attr(sprintf(__('%1$s over the previous %2$d days', 'optimizr'), number_format_i18n($before), $report['days']));
                                    ?>"><?php echo esc_html($before ? haptic_tracking_format_delta($delta) : _x('new', 'page with no conversion over the previous period', 'optimizr')); ?></span>
                                <?php endif; ?>
                                <?php if ($visits) :
                                    $seen = haptic_tracking_page_visits($report, $page);
                                    ?>
                                    <span class="optimizr-track__pagecol optimizr-track__pagecol--visits"><?php if ($seen) : ?><span class="screen-reader-text"><?php esc_html_e('Visits', 'optimizr'); ?></span> <?php echo esc_html(number_format_i18n($seen[0])); ?><?php else : ?>—<?php endif; ?></span>
                                    <span class="optimizr-track__pagecol"><?php if ($seen) : ?><span class="screen-reader-text"><?php esc_html_e('Conversion rate', 'optimizr'); ?></span> <?php echo esc_html(haptic_tracking_format_rate($seen[1])); ?><?php else : ?>—<?php endif; ?></span>
                                <?php endif; ?>
                                <b><?php echo esc_html(number_format_i18n($total)); ?></b>
                            </span>
                            <span class="optimizr-track__pagebar">
                                <?php foreach ($groups as $group => list($label, $color)) :
                                    if (empty($by_group[$group])) {
                                        continue;
                                    }
                                    ?>
                                    <span style="width:<?php echo esc_attr(round($by_group[$group] / $max * 100, 2)); ?>%;background:<?php echo esc_attr($color); ?>" title="<?php echo esc_attr($label . ' · ' . number_format_i18n($by_group[$group])); ?>"></span>
                                <?php endforeach; ?>
                            </span>
                            <?php if (!empty($queries[$page]) && is_array($queries[$page])) : ?>
                                <span class="optimizr-track__pagequeries">
                                    <span><?php esc_html_e('Google searches (clicks):', 'optimizr'); ?></span>
                                    <?php foreach (array_slice($queries[$page], 0, 3, true) as $query => $clicks) : ?>
                                        <span title="<?php
                                            /* translators: %s: number of clicks */
                                            echo esc_attr(sprintf(_n('%s click from Google over the period', '%s clicks from Google over the period', (int) $clicks, 'optimizr'), number_format_i18n((int) $clicks)));
                                        ?>"><q><?php echo esc_html($query); ?></q> <b><?php echo esc_html(number_format_i18n((int) $clicks)); ?></b></span>
                                    <?php endforeach; ?>
                                </span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php if ($visits) : ?>
                <div class="optimizr-card__foot"><span class="optimizr-card__hint"><?php echo esc_html(haptic_tracking_visits_note($report)); ?></span></div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php
}

/** Carte « Jours de la semaine » : moyenne des conversions de la vue pour chaque jour, et le meilleur jour. */
function haptic_render_tracking_weekdays(array $report, array $groups)
{
    global $wp_locale;
    if (!$report['total']) {
        return;
    }
    $weekdays = haptic_tracking_weekdays($report);
    // Une moyenne demande que chaque jour de la semaine soit revenu au moins deux fois
    if (array_sum(array_column($weekdays, 'count')) < 14) {
        return;
    }
    $averages = array_column($weekdays, 'average');
    $max = max($averages);
    $decimals = function ($average) {
        return $average > 0 && $average < 10 ? 1 : 0;
    };
    $best = array_search($max, array_map(function ($day) {
        return $day['average'];
    }, $weekdays), true);
    $counted = array_filter($weekdays, function ($day) {
        return $day['count'] > 0;
    });
    $low = $best;
    foreach ($counted as $index => $day) {
        if ($day['average'] < $weekdays[$low]['average']) {
            $low = $index;
        }
    }
    ?>
    <section class="optimizr-card">
        <div class="optimizr-card__header">
            <h3 class="optimizr-card__title"><?php esc_html_e('Days of the week', 'optimizr'); ?></h3>
            <span class="optimizr-card__desc"><?php esc_html_e('average per day', 'optimizr'); ?></span>
        </div>
        <div class="optimizr-card__body">
            <div class="optimizr-track__week">
                <?php foreach ($weekdays as $index => $day) :
                    $name = $wp_locale->get_weekday($index);
                    /* translators: 1: day of the week, 2: average number of conversions, 3: number of conversions, 4: number of such days over the period */
                    $title = sprintf(_n('%1$s: %2$s on average (%3$s over %4$d day)', '%1$s: %2$s on average (%3$s over %4$d days)', $day['count'], 'optimizr'), $name, number_format_i18n($day['average'], 1), number_format_i18n($day['total']), $day['count']);
                    ?>
                    <div class="optimizr-track__weekday<?php echo $index === $best ? ' is-best' : ''; ?>" title="<?php echo esc_attr($title); ?>">
                        <b><?php echo esc_html(number_format_i18n($day['average'], $decimals($day['average']))); ?></b>
                        <span class="optimizr-track__weekbar">
                            <?php if ($day['total']) : ?>
                                <span class="optimizr-track__fill" style="height:<?php echo esc_attr(round($day['average'] / $max * 100, 2)); ?>%">
                                    <?php foreach ($groups as $key => list(, $color)) :
                                        if (empty($day['groups'][$key])) {
                                            continue;
                                        }
                                        ?>
                                        <span style="flex-grow:<?php echo esc_attr($day['groups'][$key]); ?>;background:<?php echo esc_attr($color); ?>"></span>
                                    <?php endforeach; ?>
                                </span>
                            <?php endif; ?>
                        </span>
                        <span class="optimizr-track__weekname"><?php echo esc_html($wp_locale->get_weekday_abbrev($name)); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if ($low !== $best) : ?>
                <p class="optimizr-track__weeknote"><?php echo wp_kses(sprintf(
                    /* translators: 1: best day of the week, 2: its average number of conversions, 3: quietest day of the week, 4: its average number of conversions */
                    __('Best day: <strong>%1$s</strong>, with %2$s conversions on average. Quietest: %3$s (%4$s).', 'optimizr'),
                    esc_html($wp_locale->get_weekday($best)),
                    esc_html(number_format_i18n($weekdays[$best]['average'], $decimals($weekdays[$best]['average']))),
                    esc_html($wp_locale->get_weekday($low)),
                    esc_html(number_format_i18n($weekdays[$low]['average'], $decimals($weekdays[$low]['average'])))
                ), ['strong' => []]); ?></p>
            <?php endif; ?>
        </div>
    </section>
    <?php
}

/**
 * Carte « Ce que Google ne voit pas » : les actions et les pages où la part de conversions sans consentement est la
 * plus forte. Affichée quand un outil de mesure est réglé et qu'au moins une ligne compte assez de conversions.
 */
function haptic_render_tracking_hidden(array $report, array $groups, $measured)
{
    $known = $report['seen'] + $report['hidden'];
    if (!$measured || !$known) {
        return;
    }
    $shares = haptic_tracking_hidden_shares($report);
    $view = $report['view'];
    $lists = [
        'act'  => [__('By action', 'optimizr'), array_slice($shares['actions'], 0, 4, true)],
        'path' => [__('By page', 'optimizr'), array_slice($shares['pages'], 0, 4, true)],
    ];
    if (!$lists['act'][1] && !$lists['path'][1]) {
        return;
    }
    ?>
    <section class="optimizr-card">
        <div class="optimizr-card__header">
            <h3 class="optimizr-card__title"><?php esc_html_e('What Google does not see', 'optimizr'); ?></h3>
            <span class="optimizr-card__desc"><?php
                /* translators: %s: percentage */
                echo esc_html(sprintf(__('%s on average', 'optimizr'), number_format_i18n($report['hidden'] / $known * 100) . ' %'));
            ?></span>
        </div>
        <div class="optimizr-card__body">
            <?php foreach ($lists as $key => list($label, $rows)) :
                if (!$rows) {
                    continue;
                }
                ?>
                <h4 class="optimizr-track__day-label"><?php echo esc_html($label); ?></h4>
                <ul class="optimizr-track__day-list optimizr-track__hidden">
                    <?php foreach ($rows as $value => $row) :
                        $value = (string) $value;
                        $share = number_format_i18n($row['share'] * 100) . ' %';
                        ?>
                        <li>
                            <a class="<?php echo $key === 'path' ? 'optimizr-track__path' : ''; ?>" href="<?php echo esc_url(haptic_tracking_url($report['days'], $view, haptic_tracking_toggle($view, $key, $value))); ?>" data-track-nav="<?php echo esc_attr($key . ':' . $value . ':hidden'); ?>"<?php echo $view[$key] === $value ? ' aria-current="true"' : ''; ?>><?php
                                if ($key === 'act') :
                                    ?><i style="background:<?php echo esc_attr($groups[$report['rows'][$value]['group']][1] ?? ''); ?>"></i><?php
                                endif;
                                echo esc_html($key === 'act' ? $report['rows'][$value]['title'] : $value);
                            ?></a>
                            <b title="<?php
                                /* translators: 1: conversions without consent, 2: conversions whose consent is known */
                                echo esc_attr(sprintf(__('%1$s out of %2$s', 'optimizr'), number_format_i18n($row['hidden']), number_format_i18n($row['known'])));
                            ?>"><?php echo esc_html($share); ?></b>
                            <span class="optimizr-track__consent-bar"><span style="width:<?php echo esc_attr(round(100 - $row['share'] * 100, 2)); ?>%"></span><span style="width:<?php echo esc_attr(round($row['share'] * 100, 2)); ?>%"></span></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
        </div>
        <div class="optimizr-card__foot">
            <span><?php
                esc_html_e('Share of conversions from visitors who refused cookies or had not answered the banner: Google Analytics and Google Ads count the rest only.', 'optimizr');
                if ($report['hidden'] > 0 && $report['pending'] > 0) {
                    echo ' ' . esc_html(sprintf(
                        /* translators: %s: percentage */
                        __('%s of them had not answered the banner yet, the others had refused.', 'optimizr'),
                        number_format_i18n($report['pending'] / $report['hidden'] * 100) . ' %'
                    ));
                }
            ?></span>
        </div>
    </section>
    <?php
}

function haptic_render_tracking_alerts(array $report)
{
    $alerts = $report['alerts'];
    ?>
    <section class="optimizr-card">
        <div class="optimizr-card__header">
            <h3 class="optimizr-card__title"><?php esc_html_e('To check', 'optimizr'); ?></h3>
            <?php if ($alerts) : ?>
                <span class="optimizr-card__desc"><?php
                    /* translators: %s: number of points */
                    echo esc_html(sprintf(_n('%s point', '%s points', count($alerts), 'optimizr'), number_format_i18n(count($alerts))));
                ?></span>
            <?php endif; ?>
        </div>
        <?php if (!$alerts) : ?>
            <div class="optimizr-track__alert optimizr-track__alert--ok">
                <span class="optimizr-track__alert-icon"><?php echo wp_kses(haptic_icon('check', 14), haptic_kses_ui()); ?></span>
                <div><b><?php esc_html_e('Nothing to report', 'optimizr'); ?></b><span><?php esc_html_e('Every tracked action is behaving as usual.', 'optimizr'); ?></span></div>
            </div>
        <?php endif; ?>
        <?php foreach ($alerts as list($level, $title, $text, $link)) : ?>
            <div class="optimizr-track__alert optimizr-track__alert--<?php echo esc_attr($level); ?>">
                <span class="optimizr-track__alert-icon">!</span>
                <div>
                    <b><?php echo esc_html($title); ?></b>
                    <span><?php echo esc_html($text); ?></span>
                    <?php if ($link) : ?><a class="optimizr-link" href="<?php echo esc_url($link); ?>"><?php esc_html_e('Fix →', 'optimizr'); ?></a><?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
    <?php
}

function haptic_render_tracking_shop(array $report)
{
    $rows = $report['rows'];
    $steps = [];
    foreach (['add_to_cart', 'begin_checkout', 'purchase'] as $key) {
        if (isset($rows[$key])) {
            $steps[] = [$rows[$key]['title'], $rows[$key]['count']];
        }
    }
    $first = max(1, $steps ? $steps[0][1] : 1);
    ?>
    <section class="optimizr-card">
        <div class="optimizr-card__header">
            <h3 class="optimizr-card__title"><?php esc_html_e('Shop', 'optimizr'); ?></h3>
            <span class="optimizr-card__desc"><?php esc_html_e('excluding shipping and taxes', 'optimizr'); ?></span>
        </div>
        <div class="optimizr-card__body">
            <div class="optimizr-track__shop">
                <div><span><?php esc_html_e('Sales', 'optimizr'); ?></span><b><?php echo esc_html(haptic_tracking_money($report['revenue'])); ?></b></div>
                <div><span><?php esc_html_e('Orders', 'optimizr'); ?></span><b><?php echo esc_html(number_format_i18n($report['orders'])); ?></b></div>
                <div><span><?php esc_html_e('Average order', 'optimizr'); ?></span><b><?php echo esc_html(haptic_tracking_money($report['orders'] ? $report['revenue'] / $report['orders'] : 0)); ?></b></div>
            </div>
            <div class="optimizr-track__funnel">
                <?php foreach ($steps as $i => list($label, $count)) : ?>
                    <div class="optimizr-track__step">
                        <span><?php echo esc_html($label); ?></span>
                        <span class="optimizr-track__stepbar"><span style="width:<?php echo esc_attr(round($count / $first * 100, 2)); ?>%"></span></span>
                        <b><?php echo esc_html(number_format_i18n($count)); ?></b>
                        <?php if ($i > 0 && $steps[$i - 1][1] > 0) : ?>
                            <small><?php
                                /* translators: %s: percentage */
                                echo esc_html(sprintf(__('%s stop before this step', 'optimizr'), number_format_i18n(max(0, 100 - $count / $steps[$i - 1][1] * 100)) . ' %'));
                            ?></small>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php
}
