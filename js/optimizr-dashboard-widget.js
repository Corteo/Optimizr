/*
 * Optimizr — widget du tableau de bord de WordPress : personnalisation des indicateurs (functions/dashboard-widget.php).
 * « Personnaliser » affiche la liste des indicateurs disponibles ; on les glisse dans le widget, on les range et on les
 * retire (glisser-déposer de jQuery UI Sortable, fourni par WordPress, ou boutons + / × au clavier).
 * Chaque changement est enregistré aussitôt pour le compte connecté (AJAX haptic_dashboard_widget_metrics).
 */
(function ($) {
    'use strict';

    $(function () {
        var $box = $('[data-dw-metrics]');
        if (!$box.length) {
            return;
        }
        var $widget = $box.closest('.optimizr-dw');
        var $shown = $box.find('[data-dw-shown]');
        var $available = $box.find('[data-dw-available]');
        var $edit = $widget.find('[data-dw-edit]');
        var $reset = $widget.find('[data-dw-reset]');
        var $saved = $widget.find('.optimizr-dw__saved');
        var editLabel = $edit.find('span').text();
        var timer = null;
        var started = false;

        function refresh() {
            $shown.toggleClass('is-empty', !$shown.children().length);
            $available.toggleClass('is-empty', !$available.children().length);
            $box.find('[data-dw-toggle]').each(function () {
                var inWidget = $(this).closest('[data-dw-shown]').length > 0;
                $(this).attr('aria-label', $(this).data(inWidget ? 'label-remove' : 'label-add'));
            });
        }

        function sortAvailable() {
            $available.children().sort(function (a, b) {
                return $(a).data('index') - $(b).data('index');
            }).appendTo($available);
        }

        function save(reset) {
            var data = {
                action: 'haptic_dashboard_widget_metrics',
                _ajax_nonce: $box.data('nonce'),
                metrics: $shown.children().map(function () {
                    return $(this).data('metric');
                }).get()
            };
            if (reset) {
                data.reset = 1;
            }
            clearTimeout(timer);
            $saved.text('');
            return $.post(window.ajaxurl, data).done(function (response) {
                if (!response || !response.success) {
                    $saved.text($saved.data('error'));
                    return;
                }
                $saved.text($saved.data('text'));
                timer = setTimeout(function () {
                    $saved.text('');
                }, 2500);
                if (reset) {
                    $shown.children().appendTo($available);
                    $.each(response.data.metrics, function (i, key) {
                        $available.children('[data-metric="' + key + '"]').appendTo($shown);
                    });
                    sortAvailable();
                    refresh();
                }
            }).fail(function () {
                $saved.text($saved.data('error'));
            });
        }

        function start() {
            if (started) {
                return;
            }
            started = true;
            $shown.add($available).sortable({
                items: '> li',
                connectWith: '.optimizr-dw [data-dw-shown], .optimizr-dw [data-dw-available]',
                placeholder: 'optimizr-dw__placeholder',
                tolerance: 'pointer',
                cursor: 'grabbing',
                forcePlaceholderSize: true,
                start: function (event, ui) {
                    ui.placeholder.addClass(ui.item.parent().is($shown) ? 'is-tile' : 'is-chip');
                },
                over: function (event, ui) {
                    ui.placeholder.toggleClass('is-tile', $(this).is($shown)).toggleClass('is-chip', !$(this).is($shown));
                },
                update: function (event, ui) {
                    // Appelé pour chaque liste touchée : un seul enregistrement, depuis la liste d'arrivée
                    if (ui.sender || this === ui.item.parent()[0]) {
                        if ($(this).is($available)) {
                            sortAvailable();
                        }
                        refresh();
                        save(false);
                    }
                }
            });
        }

        $edit.on('click', function () {
            var editing = !$widget.hasClass('is-editing');
            start();
            $widget.toggleClass('is-editing', editing);
            $box.find('.optimizr-dw__tray, .optimizr-dw__edit-help').prop('hidden', !editing);
            $reset.prop('hidden', !editing);
            $edit.attr('aria-expanded', editing ? 'true' : 'false');
            $edit.find('span').text(editing ? $edit.data('label-done') : editLabel).toggleClass('screen-reader-text', !editing);
            $shown.add($available).sortable(editing ? 'enable' : 'disable');
            refresh();
        });

        // Clavier : + ajoute à la fin du widget, × renvoie dans la liste des indicateurs disponibles
        $box.on('click', '[data-dw-toggle]', function () {
            var $item = $(this).closest('li');
            if ($item.parent().is($shown)) {
                $item.appendTo($available);
                sortAvailable();
            } else {
                $item.appendTo($shown);
            }
            refresh();
            $(this).trigger('focus');
            save(false);
        });

        // En mode personnalisation, une tuile ne mène plus à son onglet
        $box.on('click', '.optimizr-dw__tile-link', function (event) {
            if ($widget.hasClass('is-editing')) {
                event.preventDefault();
            }
        });

        $reset.on('click', function () {
            save(true);
        });
    });
})(jQuery);
