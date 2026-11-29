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
 * - Indicateurs : tuiles du filtre `haptic_dashboard_widget_tiles` (Optimizr : audit et cache ; Optimizr Pro :
 *   Google Search, avis Google, pages introuvables).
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
});

/**
 * Tuiles d'indicateurs du widget, dans l'ordre d'affichage.
 *
 * Chaque tuile : 'label' (titre), 'value' (chiffre), et au choix 'detail' (ligne grise), 'status' (ok|warn|bad :
 * couleur du chiffre), 'delta' (['text' => '+12 %', 'class' => 'is-up|is-down|is-flat']), 'url' (lien de la tuile).
 * Filtre `haptic_dashboard_widget_tiles` : Optimizr Pro y ajoute les siennes.
 */
function haptic_dashboard_widget_tiles()
{
    $tiles = [];

    // Dernier audit : score Performance sur mobile (sinon sur ordinateur)
    $results = function_exists('haptic_audit_results') ? haptic_audit_results() : [];
    $labels = haptic_audit_strategies();
    $audit = null;
    foreach (['mobile', 'desktop'] as $strategy) {
        if (isset($results[$strategy]['scores']['performance'])) {
            $audit = ['strategy' => $strategy, 'result' => $results[$strategy]];
            break;
        }
    }
    if ($audit) {
        $score = (int) $audit['result']['scores']['performance'];
        $rating = haptic_audit_rating($score);
        $tiles['audit'] = [
            'label'  => __('Performance', 'optimizr'),
            'value'  => number_format_i18n($score),
            'detail' => $labels[$audit['strategy']] . ' · ' . wp_date(get_option('date_format'), (int) $audit['result']['time']),
            'status' => $rating === 'pass' ? 'ok' : ($rating === 'average' ? 'warn' : 'bad'),
            'url'    => haptic_admin_tab_url('audit'),
        ];
    } else {
        $tiles['audit'] = [
            'label'  => __('Performance', 'optimizr'),
            'value'  => '–',
            'detail' => __('No audit yet', 'optimizr'),
            'url'    => haptic_admin_tab_url('audit'),
        ];
    }

    // Cache de pages (arrêté : déjà dans les points à régler)
    if (haptic_is_module_active('cache') && function_exists('haptic_cache_stats') && function_exists('haptic_cache_page_active') && haptic_cache_page_active()) {
        $stats = haptic_cache_stats();
        $last = (int) get_option('haptic_cache_last_purge');
        $tiles['cache'] = [
            'label'  => __('Pages cached', 'optimizr'),
            'value'  => number_format_i18n($stats['count']) . ($stats['more'] ? '+' : ''),
            /* translators: %s: date */
            'detail' => $last ? sprintf(__('Cleared on %s', 'optimizr'), wp_date(get_option('date_format'), $last)) : size_format($stats['size']),
            'url'    => haptic_admin_tab_url('cache'),
        ];
    }

    return apply_filters('haptic_dashboard_widget_tiles', $tiles);
}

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
    $tiles = haptic_dashboard_widget_tiles();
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

        <?php if ($tiles) : ?>
            <div class="optimizr-dw__tiles">
                <?php foreach ($tiles as $key => $tile) :
                    $status = in_array($tile['status'] ?? '', ['ok', 'warn', 'bad'], true) ? $tile['status'] : '';
                    $tag = empty($tile['url']) ? 'div' : 'a';
                    ?>
                    <<?php echo esc_html($tag); ?> class="optimizr-dw__tile optimizr-dw__tile--<?php echo esc_attr(sanitize_html_class((string) $key)); ?>"<?php echo $tag === 'a' ? ' href="' . esc_url($tile['url']) . '"' : ''; ?>>
                        <span class="optimizr-dw__tile-label"><?php echo esc_html($tile['label'] ?? ''); ?></span>
                        <span class="optimizr-dw__tile-value<?php echo $status ? ' is-' . esc_attr($status) : ''; ?>">
                            <?php echo esc_html($tile['value'] ?? '–'); ?>
                            <?php if (!empty($tile['delta']['text'])) : ?>
                                <span class="optimizr-dw__delta <?php echo esc_attr($tile['delta']['class'] ?? 'is-flat'); ?>"><?php echo esc_html($tile['delta']['text']); ?></span>
                            <?php endif; ?>
                        </span>
                        <?php if (!empty($tile['detail'])) : ?>
                            <span class="optimizr-dw__tile-detail"><?php echo esc_html($tile['detail']); ?></span>
                        <?php endif; ?>
                    </<?php echo esc_html($tag); ?>>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="optimizr-dw__foot">
            <a class="button button-primary" href="<?php echo esc_url(haptic_admin_tab_url('dashboard')); ?>"><?php esc_html_e('Open Optimizr', 'optimizr'); ?></a>
            <?php foreach ($actions as $action) : ?>
                <a class="button" href="<?php echo esc_url($action['url']); ?>"><?php echo esc_html($action['label']); ?></a>
            <?php endforeach; ?>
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
                <p class="optimizr-card__desc"><?php esc_html_e('On the WordPress home dashboard, an Optimizr summary: items to fix, latest audit, cache and quick actions. Shown to administrators; each of them can hide it in Screen Options.', 'optimizr'); ?></p>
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
