<?php

/**
 * Widget « Optimizr » du tableau de bord de WordPress (Tableau de bord › Accueil, wp-admin/index.php).
 *
 * Résumé de l'onglet Tableau de bord d'Optimizr, pour le voir sans ouvrir Optimizr : points à régler (mêmes
 * vérifications que l'en-tête, haptic_site_health_checks()), indicateurs clés et actions rapides.
 *
 * - Affiché par défaut aux comptes qui peuvent régler Optimizr (manage_options) ; option `haptic_dashboard_widget`,
 *   réglée dans l'onglet Outils. Chaque compte peut aussi le masquer ou le déplacer comme tout widget
 *   (« Options de l'écran » du tableau de bord).
 * - Indicateurs : catalogue du filtre `haptic_dashboard_widget_metrics` (Optimizr : scores de l'audit et cache ;
 *   Optimizr Pro : Google Search, avis Google, redirections, pages introuvables, liens cassés). Chaque compte choisit
 *   les siens et leur ordre avec « Personnaliser » (glisser-déposer, js/optimizr-dashboard-widget.js), enregistrés
 *   dans sa métadonnée `haptic_dashboard_widget_metrics` (AJAX haptic_dashboard_widget_metrics).
 * - Rien n'est calculé à distance à l'ouverture du tableau de bord : le widget lit les données déjà enregistrées.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Le widget est-il activé sur ce site ? (réglage de l'onglet Outils, activé par défaut) */
function haptic_dashboard_widget_enabled()
{
    return (bool) get_option('haptic_dashboard_widget', 1);
}

/** Le widget s'affiche-t-il pour le compte connecté ? Filtre `haptic_dashboard_widget_show` pour le masquer. */
function haptic_dashboard_widget_should_show()
{
    return haptic_dashboard_widget_enabled()
        && current_user_can('manage_options')
        && apply_filters('haptic_dashboard_widget_show', true);
}

add_action('wp_dashboard_setup', function () {
    if (!haptic_dashboard_widget_should_show()) {
        return;
    }
    wp_add_dashboard_widget('optimizr_dashboard_widget', 'Optimizr', 'haptic_render_dashboard_widget', null, null, 'normal', 'high');
});

add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'index.php' || !haptic_dashboard_widget_should_show()) {
        return;
    }
    $css = HAPTIC_OPTIMIZR_PATH . 'css/optimizr-dashboard-widget.css';
    wp_enqueue_style('optimizr-dashboard-widget', HAPTIC_OPTIMIZR_URL . 'css/optimizr-dashboard-widget.css', [haptic_tokens_style()], filemtime($css));
    $js = HAPTIC_OPTIMIZR_PATH . 'js/optimizr-dashboard-widget.js';
    wp_enqueue_script('optimizr-dashboard-widget', HAPTIC_OPTIMIZR_URL . 'js/optimizr-dashboard-widget.js', ['jquery', 'jquery-ui-sortable'], filemtime($js), true);
});

/* ---------- Indicateurs : catalogue et choix de chaque compte ---------- */

/**
 * Indicateurs proposés dans le widget, dans l'ordre du catalogue.
 *
 * Chaque indicateur : 'label' (nom dans la liste des indicateurs disponibles), 'default' (affiché tant que le compte
 * n'a rien choisi), 'tile' (fonction qui renvoie la tuile, ou null quand il n'y a pas encore de donnée), et au choix
 * 'url' (lien de la tuile sans donnée). Filtre `haptic_dashboard_widget_metrics` : Optimizr Pro y ajoute les siens.
 *
 * Une tuile : 'label' (titre), 'value' (chiffre), et au choix 'detail' (ligne grise), 'status' (ok|warn|bad :
 * couleur du chiffre), 'delta' (['text' => '+12 %', 'class' => 'is-up|is-down|is-flat']), 'url' (lien de la tuile).
 */
function haptic_dashboard_widget_metrics()
{
    $labels = haptic_audit_categories();
    $metrics = [
        'perf_mobile'  => [
            /* translators: 1: audit category (Performance…), 2: device (Mobile, Desktop) */
            'label'   => sprintf(__('%1$s · %2$s', 'optimizr'), $labels['performance'], __('Mobile', 'optimizr')),
            'default' => true,
            'tile'    => function () {
                return haptic_dashboard_widget_audit_tile('performance', 'mobile');
            },
        ],
        'perf_desktop' => [
            /* translators: 1: audit category (Performance…), 2: device (Mobile, Desktop) */
            'label'   => sprintf(__('%1$s · %2$s', 'optimizr'), $labels['performance'], __('Desktop', 'optimizr')),
            'default' => false,
            'tile'    => function () {
                return haptic_dashboard_widget_audit_tile('performance', 'desktop');
            },
        ],
    ];
    foreach (['accessibility', 'best-practices', 'seo'] as $category) {
        $metrics['audit_' . str_replace('-', '_', $category)] = [
            'label'   => $labels[$category],
            'default' => false,
            'tile'    => function () use ($category) {
                return haptic_dashboard_widget_audit_tile($category, null);
            },
        ];
    }
    if (haptic_is_module_active('cache')) {
        $metrics['cache'] = [
            'label'   => __('Pages cached', 'optimizr'),
            'default' => true,
            'tile'    => 'haptic_dashboard_widget_cache_tile',
        ];
    }

    // Suivi des conversions (onglet Suivi, module Cookies & RGPD) : 30 derniers jours
    if (function_exists('haptic_tracking_report')) {
        $metrics['track_total'] = [
            /* translators: %s: tracking figure (Conversions, Contacts…) */
            'label'   => sprintf(__('Tracking: %s', 'optimizr'), __('Conversions', 'optimizr')),
            'default' => true,
            'url'     => haptic_dashboard_widget_tracking_url(),
            'tile'    => 'haptic_dashboard_widget_tracking_total_tile',
        ];
        foreach (['contact', 'visit', 'engage'] as $group) {
            $metrics['track_' . $group] = [
                /* translators: %s: tracking figure (Conversions, Contacts…) */
                'label'   => sprintf(__('Tracking: %s', 'optimizr'), haptic_tracking_groups()[$group][0]),
                'default' => false,
                'url'     => haptic_dashboard_widget_tracking_url(),
                'tile'    => function () use ($group) {
                    return haptic_dashboard_widget_tracking_group_tile($group);
                },
            ];
        }
        $metrics['track_hidden'] = [
            'label'   => __('Unseen by Google Analytics', 'optimizr'),
            'default' => false,
            'url'     => haptic_dashboard_widget_tracking_url(),
            'tile'    => 'haptic_dashboard_widget_tracking_hidden_tile',
        ];
        if (class_exists('WooCommerce')) {
            $metrics['track_sales'] = [
                'label'   => __('Sales', 'optimizr'),
                'default' => true,
                'url'     => haptic_dashboard_widget_tracking_url(),
                'tile'    => 'haptic_dashboard_widget_tracking_sales_tile',
            ];
        }
        $metrics['track_alerts'] = [
            'label'   => __('Tracking: items to check', 'optimizr'),
            'default' => false,
            'url'     => haptic_dashboard_widget_tracking_url(),
            'tile'    => 'haptic_dashboard_widget_tracking_alerts_tile',
        ];
    }

    $metrics = (array) apply_filters('haptic_dashboard_widget_metrics', $metrics);
    return array_filter($metrics, function ($metric) {
        return is_array($metric) && !empty($metric['label']) && isset($metric['tile']) && is_callable($metric['tile']);
    });
}

/**
 * Tuile d'un score du dernier audit PageSpeed.
 *
 * @param string      $category  performance, accessibility, best-practices ou seo
 * @param string|null $strategy  mobile ou desktop ; null : mobile, sinon ordinateur
 */
function haptic_dashboard_widget_audit_tile($category, $strategy)
{
    $results = function_exists('haptic_audit_results') ? haptic_audit_results() : [];
    $labels = haptic_audit_strategies();
    foreach ($strategy ? [$strategy] : ['mobile', 'desktop'] as $candidate) {
        if (!isset($results[$candidate]['scores'][$category])) {
            continue;
        }
        $score = (int) $results[$candidate]['scores'][$category];
        $rating = haptic_audit_rating($score);
        return [
            'label'  => haptic_audit_categories()[$category],
            'value'  => number_format_i18n($score),
            'detail' => $labels[$candidate] . ' · ' . wp_date(get_option('date_format'), (int) $results[$candidate]['time']),
            'status' => $rating === 'pass' ? 'ok' : ($rating === 'average' ? 'warn' : 'bad'),
            'url'    => haptic_admin_tab_url('audit'),
        ];
    }
    return null;
}

/** Tuile du cache de pages. */
function haptic_dashboard_widget_cache_tile()
{
    if (!function_exists('haptic_cache_stats') || !function_exists('haptic_cache_page_active')) {
        return null;
    }
    if (!haptic_cache_page_active()) {
        return [
            'label'  => __('Pages cached', 'optimizr'),
            'value'  => _x('Off', 'cache status', 'optimizr'),
            'detail' => __('The page cache is off.', 'optimizr'),
            'status' => 'warn',
            'url'    => haptic_admin_tab_url('cache'),
        ];
    }
    $stats = haptic_cache_stats();
    $last = (int) get_option('haptic_cache_last_purge');
    return [
        'label'  => __('Pages cached', 'optimizr'),
        'value'  => number_format_i18n($stats['count']) . ($stats['more'] ? '+' : ''),
        /* translators: %s: date */
        'detail' => $last ? sprintf(__('Cleared on %s', 'optimizr'), wp_date(get_option('date_format'), $last)) : size_format($stats['size']),
        'url'    => haptic_admin_tab_url('cache'),
    ];
}

/* ---------- Indicateurs du suivi des conversions (functions/tracking.php) ---------- */

/** Durée des indicateurs de suivi : 30 jours, comme la période par défaut de l'onglet Suivi. */
const HAPTIC_DASHBOARD_WIDGET_TRACKING_DAYS = 30;

function haptic_dashboard_widget_tracking_url()
{
    return add_query_arg('days', HAPTIC_DASHBOARD_WIDGET_TRACKING_DAYS, haptic_admin_tab_url('tracking'));
}

/**
 * Données de l'onglet Suivi sur 30 jours, lues une seule fois par affichage du widget (une requête sur la table
 * des conversions). null tant qu'Optimizr ne compte pas encore (suivi jamais démarré).
 */
function haptic_dashboard_widget_tracking_report()
{
    static $report = false;
    if ($report === false) {
        $report = (string) get_option('haptic_tracking_since', '') === '' ? null : haptic_tracking_report(HAPTIC_DASHBOARD_WIDGET_TRACKING_DAYS);
    }
    return $report;
}

/** Évolution par rapport aux 30 jours précédents, au format des tuiles (null sans point de comparaison). */
function haptic_dashboard_widget_tracking_delta($now, $before)
{
    $delta = haptic_tracking_delta($now, $before);
    if ($delta === null) {
        return null;
    }
    return ['text' => haptic_tracking_format_delta($delta), 'class' => $delta > 0 ? 'is-up' : ($delta < 0 ? 'is-down' : 'is-flat')];
}

/** Ligne grise des tuiles de suivi. */
function haptic_dashboard_widget_tracking_detail()
{
    /* translators: %d: number of days */
    return sprintf(__('Last %d days', 'optimizr'), HAPTIC_DASHBOARD_WIDGET_TRACKING_DAYS);
}

/** Toutes les conversions (étapes d'achat exclues). */
function haptic_dashboard_widget_tracking_total_tile()
{
    $report = haptic_dashboard_widget_tracking_report();
    if (!$report) {
        return null;
    }
    return [
        'label'  => __('Conversions', 'optimizr'),
        'value'  => number_format_i18n($report['total']),
        'detail' => haptic_dashboard_widget_tracking_detail(),
        'delta'  => haptic_dashboard_widget_tracking_delta($report['total'], $report['previous']),
        'url'    => haptic_dashboard_widget_tracking_url(),
    ];
}

/** Conversions d'une famille d'actions (contacts, rendez-vous et visites, engagement). */
function haptic_dashboard_widget_tracking_group_tile($group)
{
    $report = haptic_dashboard_widget_tracking_report();
    if (!$report) {
        return null;
    }
    $before = 0;
    foreach ($report['rows'] as $key => $row) {
        if ($row['group'] === $group && !haptic_tracking_is_step($key)) {
            $before += $row['previous'];
        }
    }
    $now = (int) ($report['groups'][$group] ?? 0);
    return [
        'label'  => haptic_tracking_groups()[$group][0],
        'value'  => number_format_i18n($now),
        'detail' => haptic_dashboard_widget_tracking_detail(),
        'delta'  => haptic_dashboard_widget_tracking_delta($now, $before),
        'url'    => haptic_dashboard_widget_tracking_url(),
    ];
}

/** Part des conversions de visiteurs qui ont refusé la mesure d'audience : Google Analytics ne les voit pas. */
function haptic_dashboard_widget_tracking_hidden_tile()
{
    $report = haptic_dashboard_widget_tracking_report();
    if (!$report || $report['seen'] + $report['hidden'] === 0) {
        return null;
    }
    $share = $report['hidden'] / ($report['seen'] + $report['hidden']) * 100;
    return [
        'label'  => __('Unseen by Google Analytics', 'optimizr'),
        'value'  => number_format_i18n($share, 0) . "\u{00a0}%",
        /* translators: %s: number of conversions */
        'detail' => sprintf(_n('%s conversion, last 30 days', '%s conversions, last 30 days', $report['hidden'], 'optimizr'), number_format_i18n($report['hidden'])),
        'url'    => haptic_dashboard_widget_tracking_url(),
    ];
}

/** Ventes WooCommerce (hors livraison et taxes) et nombre de commandes. */
function haptic_dashboard_widget_tracking_sales_tile()
{
    $report = haptic_dashboard_widget_tracking_report();
    if (!$report) {
        return null;
    }
    $previous_days = haptic_tracking_day_list(HAPTIC_DASHBOARD_WIDGET_TRACKING_DAYS, HAPTIC_DASHBOARD_WIDGET_TRACKING_DAYS);
    $before = (float) haptic_tracking_sum($report['data']['purchase'] ?? [], $previous_days, 'value');
    $comparable = !empty($report['rows']['purchase']['previous']);
    return [
        'label'  => __('Sales', 'optimizr'),
        'value'  => haptic_tracking_money($report['revenue']),
        /* translators: %s: number of orders */
        'detail' => sprintf(_n('%s order, last 30 days', '%s orders, last 30 days', $report['orders'], 'optimizr'), number_format_i18n($report['orders'])),
        'delta'  => $comparable ? haptic_dashboard_widget_tracking_delta($report['revenue'], $before) : null,
        'url'    => haptic_dashboard_widget_tracking_url(),
    ];
}

/** Points à vérifier de l'onglet Suivi (formulaire qui ne reçoit plus rien, action jamais vue…). */
function haptic_dashboard_widget_tracking_alerts_tile()
{
    $report = haptic_dashboard_widget_tracking_report();
    if (!$report) {
        return null;
    }
    $count = count($report['alerts']);
    return [
        'label'  => __('Tracking: items to check', 'optimizr'),
        'value'  => number_format_i18n($count),
        'detail' => $count ? (string) $report['alerts'][0][1] : __('Every tracked action is coming in.', 'optimizr'),
        'status' => $count ? 'warn' : 'ok',
        'url'    => haptic_dashboard_widget_tracking_url(),
    ];
}

/**
 * Indicateurs affichés pour le compte connecté, dans son ordre : son choix (métadonnée
 * `haptic_dashboard_widget_metrics`), sinon ceux marqués 'default'. Un indicateur disparu du catalogue est ignoré.
 *
 * @return string[] Clés d'indicateurs
 */
function haptic_dashboard_widget_selected(array $metrics)
{
    $saved = get_user_meta(get_current_user_id(), 'haptic_dashboard_widget_metrics', true);
    if (is_array($saved)) {
        return array_values(array_filter(array_unique(array_map('strval', $saved)), function ($key) use ($metrics) {
            return isset($metrics[$key]);
        }));
    }
    return array_keys(array_filter($metrics, function ($metric) {
        return !empty($metric['default']);
    }));
}

/** Tuile d'un indicateur : celle de sa fonction, ou une tuile « pas encore de donnée ». */
function haptic_dashboard_widget_tile($key, array $metric)
{
    $tile = call_user_func($metric['tile']);
    if (!is_array($tile)) {
        $tile = [
            'label'  => $metric['label'],
            'value'  => '–',
            'detail' => __('No data yet', 'optimizr'),
            'url'    => $metric['url'] ?? '',
        ];
    }
    return $tile;
}

/** Une tuile : lien vers son onglet ; en mode personnalisation, poignée de déplacement et boutons ajouter / retirer. */
function haptic_render_dashboard_widget_tile($key, array $tile, $label, $index)
{
    $status = in_array($tile['status'] ?? '', ['ok', 'warn', 'bad'], true) ? $tile['status'] : '';
    $url = (string) ($tile['url'] ?? '');
    ?>
    <li class="optimizr-dw__tile optimizr-dw__tile--<?php echo esc_attr(sanitize_html_class((string) $key)); ?>" data-metric="<?php echo esc_attr($key); ?>" data-index="<?php echo esc_attr((string) $index); ?>">
        <?php if ($url !== '') : ?>
            <a class="optimizr-dw__tile-link" href="<?php echo esc_url($url); ?>"><span class="screen-reader-text"><?php echo esc_html($tile['label'] ?? $label); ?></span></a>
        <?php endif; ?>
        <span class="optimizr-dw__tile-label"><?php echo esc_html($tile['label'] ?? $label); ?></span>
        <span class="optimizr-dw__tile-value<?php echo $status ? ' is-' . esc_attr($status) : ''; ?>">
            <?php echo esc_html($tile['value'] ?? '–'); ?>
            <?php if (!empty($tile['delta']['text'])) : ?>
                <span class="optimizr-dw__delta <?php echo esc_attr($tile['delta']['class'] ?? 'is-flat'); ?>"><?php echo esc_html($tile['delta']['text']); ?></span>
            <?php endif; ?>
        </span>
        <?php if (!empty($tile['detail'])) : ?>
            <span class="optimizr-dw__tile-detail"><?php echo esc_html($tile['detail']); ?></span>
        <?php endif; ?>
        <span class="optimizr-dw__chip" aria-hidden="true"><?php echo esc_html($label); ?></span>
        <button type="button" class="optimizr-dw__toggle" data-dw-toggle
            data-label-add="<?php /* translators: %s: indicator name */ echo esc_attr(sprintf(__('Add “%s” to the widget', 'optimizr'), $label)); ?>"
            data-label-remove="<?php /* translators: %s: indicator name */ echo esc_attr(sprintf(__('Remove “%s” from the widget', 'optimizr'), $label)); ?>">
            <?php echo wp_kses(haptic_icon('close', 14), haptic_kses_ui()); ?>
        </button>
    </li>
    <?php
}

add_action('wp_ajax_haptic_dashboard_widget_metrics', function () {
    check_ajax_referer('haptic_dashboard_widget_metrics');
    if (!haptic_dashboard_widget_should_show()) {
        wp_send_json_error(['message' => __('Access denied', 'optimizr')], 403);
    }

    $metrics = haptic_dashboard_widget_metrics();
    $keys = isset($_POST['metrics']) && is_array($_POST['metrics']) ? array_map('sanitize_key', wp_unslash($_POST['metrics'])) : [];
    $keys = array_values(array_filter(array_unique($keys), function ($key) use ($metrics) {
        return isset($metrics[$key]);
    }));

    if (!empty($_POST['reset'])) {
        delete_user_meta(get_current_user_id(), 'haptic_dashboard_widget_metrics');
    } else {
        update_user_meta(get_current_user_id(), 'haptic_dashboard_widget_metrics', $keys);
    }
    wp_send_json_success(['metrics' => haptic_dashboard_widget_selected($metrics)]);
});

/** Contenu du widget. */
function haptic_render_dashboard_widget()
{
    $checks = haptic_site_health_checks();
    $warnings = array_values(array_filter($checks, function ($check) {
        return ($check['status'] ?? '') === 'warn';
    }));
    $passed = count(array_filter($checks, function ($check) {
        return ($check['status'] ?? '') === 'ok';
    }));
    $count = count($warnings);
    $shown = array_slice($warnings, 0, 4);

    if ($count === 0) {
        $title = __('Everything is in order', 'optimizr');
        $intro = __('Your site is protected, fast and easy to find.', 'optimizr');
    } else {
        /* translators: %s: number of items to fix */
        $title = sprintf(_n('%s item to fix', '%s items to fix', $count, 'optimizr'), number_format_i18n($count));
        /* translators: %s: number of checks passed */
        $intro = $passed ? sprintf(_n('%s other check passed.', '%s other checks passed.', $passed, 'optimizr'), number_format_i18n($passed)) : '';
    }
    $metrics = haptic_dashboard_widget_metrics();
    $selected = haptic_dashboard_widget_selected($metrics);
    $available = array_diff(array_keys($metrics), $selected);
    $order = array_flip(array_keys($metrics));
    $defaults = array_keys(array_filter($metrics, function ($metric) {
        return !empty($metric['default']);
    }));
    $actions = haptic_dashboard_actions();
    ?>
    <div class="optimizr-dw">
        <div class="optimizr-dw__status optimizr-dw__status--<?php echo $count ? 'warn' : 'ok'; ?>">
            <span class="optimizr-dw__badge" aria-hidden="true"><?php echo wp_kses(haptic_icon($count ? 'alert' : 'check', 22), haptic_kses_ui()); ?></span>
            <div class="optimizr-dw__status-text">
                <strong class="optimizr-dw__title"><?php echo esc_html($title); ?></strong>
                <?php if ($intro !== '') : ?>
                    <span class="optimizr-dw__intro"><?php echo esc_html($intro); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($shown) : ?>
            <ul class="optimizr-dw__list">
                <?php foreach ($shown as $check) : ?>
                    <li class="optimizr-dw__row">
                        <span class="optimizr-dw__dot" aria-hidden="true"></span>
                        <span class="optimizr-dw__label"><?php echo esc_html($check['label']); ?></span>
                        <?php if (!empty($check['link'])) : ?>
                            <a class="optimizr-dw__fix" href="<?php echo esc_url($check['link']); ?>"><?php echo esc_html($check['link_label'] ?? __('Fix', 'optimizr')); ?></a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
                <?php if ($count > count($shown)) : ?>
                    <li class="optimizr-dw__row optimizr-dw__row--more">
                        <a href="<?php echo esc_url(haptic_admin_tab_url('dashboard')); ?>"><?php
                            /* translators: %s: number of other items to fix */
                            echo esc_html(sprintf(_n('And %s other item →', 'And %s other items →', $count - count($shown), 'optimizr'), number_format_i18n($count - count($shown))));
                        ?></a>
                    </li>
                <?php endif; ?>
            </ul>
        <?php endif; ?>

        <div class="optimizr-dw__metrics" data-dw-metrics data-nonce="<?php echo esc_attr(wp_create_nonce('haptic_dashboard_widget_metrics')); ?>" data-defaults="<?php echo esc_attr(wp_json_encode($defaults)); ?>">
            <p class="optimizr-dw__edit-help" hidden><?php esc_html_e('Drag the indicators to reorder them, or drag one from the list below into the widget. Changes are saved as you go.', 'optimizr'); ?></p>
            <ul class="optimizr-dw__tiles<?php echo $selected ? '' : ' is-empty'; ?>" data-dw-shown data-empty="<?php esc_attr_e('Drag indicators here', 'optimizr'); ?>" aria-label="<?php esc_attr_e('Indicators shown', 'optimizr'); ?>">
                <?php foreach ($selected as $key) {
                    haptic_render_dashboard_widget_tile($key, haptic_dashboard_widget_tile($key, $metrics[$key]), $metrics[$key]['label'], $order[$key]);
                } ?>
            </ul>
            <div class="optimizr-dw__tray" hidden>
                <p class="optimizr-dw__tray-title"><?php esc_html_e('Available indicators', 'optimizr'); ?></p>
                <ul class="optimizr-dw__chips<?php echo $available ? '' : ' is-empty'; ?>" data-dw-available data-empty="<?php esc_attr_e('All indicators are in the widget.', 'optimizr'); ?>" aria-label="<?php esc_attr_e('Available indicators', 'optimizr'); ?>">
                    <?php foreach ($available as $key) {
                        haptic_render_dashboard_widget_tile($key, haptic_dashboard_widget_tile($key, $metrics[$key]), $metrics[$key]['label'], $order[$key]);
                    } ?>
                </ul>
            </div>
        </div>

        <div class="optimizr-dw__foot">
            <a class="button button-primary" href="<?php echo esc_url(haptic_admin_tab_url('dashboard')); ?>"><?php esc_html_e('Open Optimizr', 'optimizr'); ?></a>
            <?php foreach ($actions as $action) : ?>
                <a class="button optimizr-dw__action" href="<?php echo esc_url($action['url']); ?>"><?php echo esc_html($action['label']); ?></a>
            <?php endforeach; ?>
            <span class="optimizr-dw__customize">
                <span class="optimizr-dw__saved" role="status" data-text="<?php esc_attr_e('Saved', 'optimizr'); ?>" data-error="<?php esc_attr_e('Could not save. Try again.', 'optimizr'); ?>"></span>
                <button type="button" class="button-link optimizr-dw__reset" data-dw-reset hidden><?php esc_html_e('Restore defaults', 'optimizr'); ?></button>
                <button type="button" class="button optimizr-dw__edit" data-dw-edit aria-expanded="false" title="<?php esc_attr_e('Choose the indicators', 'optimizr'); ?>" data-label-done="<?php esc_attr_e('Done', 'optimizr'); ?>"><?php echo wp_kses(haptic_icon('sliders', 16), haptic_kses_ui()); ?><span class="screen-reader-text"><?php esc_html_e('Customize', 'optimizr'); ?></span></button>
            </span>
        </div>
    </div>
    <?php
}

/* ---------- Réglage : onglet Outils ---------- */

add_action('admin_post_haptic_save_dashboard_widget', function () {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Access denied', 'optimizr'));
    }
    check_admin_referer('haptic_save_dashboard_widget');

    update_option('haptic_dashboard_widget', empty($_POST['haptic_dashboard_widget']) ? 0 : 1);

    wp_safe_redirect(add_query_arg('haptic_message', 'dashboard_widget', haptic_admin_tab_url('tools')));
    exit;
});

function haptic_render_dashboard_widget_card()
{
    ?>
    <form class="optimizr-card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="haptic_save_dashboard_widget">
        <?php wp_nonce_field('haptic_save_dashboard_widget'); ?>
        <div class="optimizr-card__header">
            <div>
                <h2 class="optimizr-card__title"><?php esc_html_e('WordPress dashboard widget', 'optimizr'); ?></h2>
                <p class="optimizr-card__desc"><?php esc_html_e('On the WordPress home dashboard, an Optimizr summary: items to fix, indicators and quick actions. Shown to administrators; each of them chooses their indicators with “Customize” and can hide the widget in Screen Options.', 'optimizr'); ?></p>
            </div>
            <?php echo wp_kses(haptic_switch_input('haptic_dashboard_widget', haptic_dashboard_widget_enabled(), __('Show the widget on the WordPress dashboard', 'optimizr')), haptic_kses_ui()); ?>
        </div>
        <div class="optimizr-card__foot">
            <a class="optimizr-link" href="<?php echo esc_url(admin_url('index.php')); ?>"><?php esc_html_e('Open the WordPress dashboard →', 'optimizr'); ?></a>
            <button type="submit" class="optimizr-btn optimizr-btn--primary optimizr-btn--sm"><?php esc_html_e('Save', 'optimizr'); ?></button>
        </div>
    </form>
    <?php
}
