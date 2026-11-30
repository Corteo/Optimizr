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
 */

const HAPTIC_TRACKING_DB_VERSION = '1';
const HAPTIC_TRACKING_RETENTION_DAYS = 400;

function haptic_tracking_table()
{
    global $wpdb;
    return $wpdb->prefix . 'optimizr_conversions';
}

/* ---------- Table ---------- */

add_action('admin_init', 'haptic_tracking_install');

function haptic_tracking_install()
{
    if (get_option('haptic_tracking_db') === HAPTIC_TRACKING_DB_VERSION) {
        return;
    }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = haptic_tracking_table();
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
        day date NOT NULL,
        action varchar(32) NOT NULL,
        page varchar(190) NOT NULL DEFAULT '',
        consent tinyint(1) NOT NULL DEFAULT 2,
        hits int(10) unsigned NOT NULL DEFAULT 0,
        value decimal(14,2) NOT NULL DEFAULT 0,
        PRIMARY KEY  (day,action,page,consent),
        KEY day_action (day,action)
    ) {$charset};");
    update_option('haptic_tracking_db', HAPTIC_TRACKING_DB_VERSION);
    if (!get_option('haptic_tracking_since')) {
        update_option('haptic_tracking_since', current_time('Y-m-d'), false);
    }
}

add_filter('haptic_settings_internal_options', function ($options) {
    return array_merge($options, ['haptic_tracking_db', 'haptic_tracking_since']);
});

/* ---------- Enregistrement ---------- */

/**
 * Compte une conversion.
 *
 * @param string     $action  clé de haptic_conversion_events()
 * @param string     $page    chemin de la page (sans domaine ni paramètres)
 * @param int        $consent 1 : mesure d'audience acceptée ; 0 : refusée ou pas encore choisie ; 2 : aucun outil de mesure
 * @param float      $value   montant (commande WooCommerce)
 */
function haptic_tracking_record($action, $page, $consent, $value = 0.0)
{
    global $wpdb;
    if (get_option('haptic_tracking_db') !== HAPTIC_TRACKING_DB_VERSION) {
        haptic_tracking_install();
    }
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

/**
 * Limite les signaux d'une même adresse IP : 30 par minute. L'adresse n'est gardée que hachée, le temps de la
 * minute (transient), jamais avec les comptes.
 */
function haptic_tracking_throttled()
{
    $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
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
    if (get_option('haptic_tracking_db') !== HAPTIC_TRACKING_DB_VERSION) {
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

/**
 * Comptes par jour et par action entre deux dates (incluses), sur tout le site ou sur une seule page.
 *
 * @param string $page chemin d'une page (filtre de l'onglet), ou chaîne vide pour toutes les pages
 * @return array<string, array<string, array{hits:int, seen:int, hidden:int, value:float}>> [action][jour]
 */
function haptic_tracking_daily($start, $end, $page = '')
{
    global $wpdb;
    if (get_option('haptic_tracking_db') !== HAPTIC_TRACKING_DB_VERSION) {
        return [];
    }
    if ($page !== '') {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lecture de la table propre au plugin, à l'affichage de l'onglet
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT day, action, consent, SUM(hits) AS hits, SUM(value) AS value FROM %i WHERE day BETWEEN %s AND %s AND page = %s GROUP BY day, action, consent',
            haptic_tracking_table(),
            $start,
            $end,
            $page
        ), ARRAY_A);
    } else {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lecture de la table propre au plugin, à l'affichage de l'onglet
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT day, action, consent, SUM(hits) AS hits, SUM(value) AS value FROM %i WHERE day BETWEEN %s AND %s GROUP BY day, action, consent',
            haptic_tracking_table(),
            $start,
            $end
        ), ARRAY_A);
    }
    $data = [];
    foreach ((array) $rows as $row) {
        $cell = &$data[$row['action']][$row['day']];
        $cell = $cell ?? ['hits' => 0, 'seen' => 0, 'hidden' => 0, 'value' => 0.0];
        $cell['hits'] += (int) $row['hits'];
        $cell['value'] += (float) $row['value'];
        if ((int) $row['consent'] === 1) {
            $cell['seen'] += (int) $row['hits'];
        } elseif ((int) $row['consent'] === 0) {
            $cell['hidden'] += (int) $row['hits'];
        }
        unset($cell);
    }
    return $data;
}

/**
 * Comptes de chaque page entre deux dates, pour les actions de la vue, de la page qui convertit le plus à celle qui
 * convertit le moins : [page => ['groups' => [famille => nombre], 'total' => int, 'seen' => int, 'hidden' => int]].
 * Sans filtre, les étapes d'achat ne comptent pas. Le filtre de famille ou d'action de $view s'applique ; celui de
 * page non (la liste sert à le choisir).
 */
function haptic_tracking_page_rows($start, $end, array $view = [])
{
    global $wpdb;
    if (get_option('haptic_tracking_db') !== HAPTIC_TRACKING_DB_VERSION) {
        return [];
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lecture de la table propre au plugin, à l'affichage de l'onglet
    $rows = $wpdb->get_results($wpdb->prepare(
        'SELECT page, action, consent, SUM(hits) AS hits FROM %i WHERE day BETWEEN %s AND %s GROUP BY page, action, consent',
        haptic_tracking_table(),
        $start,
        $end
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
        } elseif ((int) $row['consent'] === 0) {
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
 * pas sur la famille), 'path' (page) et 'day' (premier jour de la barre ouverte ; l'affichage vérifie qu'il
 * correspond à une barre de la période).
 */
function haptic_tracking_current_view()
{
    $view = ['family' => '', 'act' => '', 'path' => '', 'day' => ''];
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- vue affichée, lecture seule
    $act = isset($_GET['act']) ? sanitize_key(wp_unslash($_GET['act'])) : '';
    $family = isset($_GET['family']) ? sanitize_key(wp_unslash($_GET['family'])) : '';
    $path = isset($_GET['path']) ? sanitize_text_field(wp_unslash($_GET['path'])) : '';
    $day = isset($_GET['day']) ? sanitize_text_field(wp_unslash($_GET['day'])) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    if ($act !== '' && isset(haptic_conversion_actions()[$act])) {
        $view['act'] = $act;
    } elseif ($family !== '' && isset(haptic_tracking_groups()[$family])) {
        $view['family'] = $family;
    }
    if ($path !== '' && $path[0] === '/') {
        $view['path'] = function_exists('mb_substr') ? mb_substr($path, 0, 190) : substr($path, 0, 190);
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
 * et son détail (par famille, par action, accord des visiteurs, ventes), filtres de la vue appliqués.
 */
function haptic_tracking_bars(array $report)
{
    $bars = [];
    foreach (array_chunk($report['current'], $report['days'] > 30 ? 7 : 1) as $bucket) {
        $bar = ['day' => $bucket[0], 'days' => $bucket, 'total' => 0, 'groups' => [], 'actions' => [], 'seen' => 0, 'hidden' => 0, 'revenue' => 0.0];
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
        $bars[] = $bar;
    }
    return $bars;
}

/**
 * Détail d'une barre du graphique, lu à son ouverture : nombre par action (filtre de page appliqué) et par page
 * (tous les filtres appliqués), du plus grand au plus petit.
 *
 * @return array{actions: array<string, int>, pages: array<string, int>}
 */
function haptic_tracking_bar_detail(array $bar, array $report)
{
    global $wpdb;
    $detail = ['actions' => [], 'pages' => []];
    if (get_option('haptic_tracking_db') !== HAPTIC_TRACKING_DB_VERSION) {
        return $detail;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lecture de la table propre au plugin, à l'affichage de l'onglet
    $rows = $wpdb->get_results($wpdb->prepare(
        'SELECT action, page, SUM(hits) AS hits FROM %i WHERE day BETWEEN %s AND %s GROUP BY action, page',
        haptic_tracking_table(),
        $bar['days'][0],
        end($bar['days'])
    ), ARRAY_A);
    $path = $report['view']['path'];
    foreach ((array) $rows as $row) {
        $action = $row['action'];
        if (!isset($report['rows'][$action]) || ($path !== '' && $row['page'] !== $path)) {
            continue;
        }
        $detail['actions'][$action] = ($detail['actions'][$action] ?? 0) + (int) $row['hits'];
        if ($report['rows'][$action]['match']) {
            $detail['pages'][$row['page']] = ($detail['pages'][$row['page']] ?? 0) + (int) $row['hits'];
        }
    }
    // Les actions qui comptent dans le total d'abord, puis les autres (étapes d'achat, hors filtre)
    uksort($detail['actions'], function ($a, $b) use ($detail, $report) {
        return [$report['rows'][$b]['match'], $detail['actions'][$b]] <=> [$report['rows'][$a]['match'], $detail['actions'][$a]];
    });
    arsort($detail['pages']);
    return $detail;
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
    $since = (string) get_option('haptic_tracking_since', '');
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
 * Avec des filtres ($view, voir haptic_tracking_current_view()) : le filtre de page limite toutes les lectures à
 * cette page ; celui de famille ou d'action limite le total, l'évolution et la part sans consentement (lignes dont
 * 'match' est vrai), pas le compte de chaque action ni de chaque famille, qui servent à le choisir. Les points à
 * vérifier ne se calculent que sans filtre : 'alerts' est alors vide.
 *
 * 'page_stats' donne pour chaque page son total, les conversions vues ou non par Google et le total de la période
 * précédente ('previous', null sans point de comparaison).
 *
 * @return array
 */
function haptic_tracking_report($days, array $view = [])
{
    $view = array_merge(['family' => '', 'act' => '', 'path' => '', 'day' => ''], $view);
    $filtered = $view['family'] !== '' || $view['act'] !== '' || $view['path'] !== '';
    $current = haptic_tracking_day_list($days);
    $previous = haptic_tracking_day_list($days, $days);
    // Assez d'historique pour repérer une action qui s'est arrêtée (28 jours avant son dernier compte)
    $history = haptic_tracking_day_list(max($days * 2, 60));
    $data = haptic_tracking_daily($history[0], end($current), $view['path']);

    // Pas de comparaison avec une période où Optimizr ne comptait pas encore (évolution trompeuse)
    $comparable = (string) get_option('haptic_tracking_since', '') !== '' && get_option('haptic_tracking_since') <= $previous[0];

    $settings = haptic_conversions_settings();
    $actions = haptic_conversion_actions();
    $report = [
        'days' => $days, 'current' => $current, 'data' => $data, 'view' => $view, 'filtered' => $filtered,
        'total' => 0, 'previous' => 0, 'groups' => array_fill_keys(array_keys(haptic_tracking_groups()), 0),
        'seen' => 0, 'hidden' => 0, 'revenue' => 0.0, 'orders' => 0, 'rows' => [],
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

    if (!get_option('haptic_option_enable_tarteaucitron')) {
        $alerts[] = ['bad', __('The consent banner is off', 'optimizr'), __('No conversion is detected or counted while it is off.', 'optimizr'), haptic_admin_tab_url('cookies')];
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
                __('Usually about %s a day. Try it yourself to check that it still works.', 'optimizr'),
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
            <a class="optimizr-link" href="<?php echo esc_url(haptic_tracking_url($report['days'], $view, ['family' => '', 'act' => '', 'path' => ''])); ?>" data-track-nav="clear:all"><?php esc_html_e('Show everything', 'optimizr'); ?></a>
        <?php endif; ?>
    </div>
    <?php
}

function haptic_render_tracking_hero(array $report, array $groups, $woo, $measured, array $bars, $open)
{
    $days = $report['days'];
    $view = $report['view'];
    $delta = haptic_tracking_delta($report['total'], $report['previous']);
    $since = (string) get_option('haptic_tracking_since', '');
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
                        echo esc_html(sprintf(__('· %s a day', 'optimizr'), number_format_i18n($report['total'] / $days, 1)));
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
    <div class="optimizr-track__chart">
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
        <div class="optimizr-track__dates" aria-hidden="true">
            <span><?php echo esc_html(date_i18n($format, strtotime($days[0]))); ?></span>
            <span><?php echo esc_html(date_i18n($format, strtotime(end($days)))); ?></span>
        </div>
        <p class="optimizr-track__hint"><?php esc_html_e('Click a bar to see its details. Click a family, an action or a page to filter.', 'optimizr'); ?></p>
    </div>
    <?php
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
        <?php endif; ?>
        <span class="optimizr-track__tip-hint"><?php esc_html_e('Click to see the details', 'optimizr'); ?></span>
    </span>
    <?php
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
    $since = (string) get_option('haptic_tracking_since', '');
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
    </div>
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
                <ul class="optimizr-track__pages">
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
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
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
            <span><?php esc_html_e('Share of conversions from visitors who refused cookies: Google Analytics and Google Ads count the rest only.', 'optimizr'); ?></span>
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
