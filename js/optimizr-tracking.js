/**
 * Optimizr — onglet Suivi (functions/tracking.php).
 *
 * - Infobulle du graphique : son contenu est préparé par le serveur dans chaque barre (.optimizr-track__tipdata) ;
 *   il est affiché au survol et au focus clavier, à côté de la barre, sans sortir de l'écran.
 * - Clavier : le graphique ne prend qu'un arrêt de tabulation ; les flèches gauche et droite (Début, Fin) passent
 *   d'une barre à l'autre, Entrée ouvre le détail.
 * - Changement de vue (barre ouverte, filtre, période) : les liens marqués data-track-nav sont de vrais liens, qui
 *   marchent sans ce script. Ici, la page demandée est chargée en arrière-plan et seul le contenu de l'onglet est
 *   remplacé, sans recharger la page ni perdre la position de défilement. Le bouton « Précédent » revient à la vue
 *   d'avant. Au moindre souci (réseau, session expirée), le lien est suivi normalement.
 */
(function () {
    'use strict';

    var root = document.querySelector('.optimizr-track');
    if (!root) {
        return;
    }

    /* ---------- Infobulle ---------- */

    var tip = document.createElement('div');
    tip.className = 'optimizr-track__tip';
    tip.setAttribute('role', 'tooltip');
    tip.hidden = true;
    // Hors du contenu remplacé à chaque changement de vue, mais dans l'interface d'Optimizr (variables de couleur)
    root.parentNode.appendChild(tip);

    var shown = null;

    function showTip(bar) {
        var data = bar.querySelector('.optimizr-track__tipdata');
        if (!data) {
            return;
        }
        mark(false);
        shown = bar;
        mark(true);
        tip.innerHTML = data.innerHTML;
        tip.hidden = false;

        // À côté de la barre, vers le milieu du graphique, pour ne cacher ni la barre survolée ni la fenêtre
        var column = bar.getBoundingClientRect();
        var plot = bar.parentNode.getBoundingClientRect();
        var page = document.documentElement;
        var width = tip.offsetWidth;
        var height = tip.offsetHeight;
        var onRight = column.left + column.width / 2 < plot.left + plot.width / 2;
        var left = onRight ? column.right + 10 : column.left - width - 10;
        var top = plot.top + plot.height / 2 - height / 2;
        if (left < 8 || left + width > page.clientWidth - 8) {
            // Écran étroit : pas la place sur le côté, l'infobulle passe au-dessus du graphique
            left = Math.max(8, Math.min(column.left + column.width / 2 - width / 2, page.clientWidth - width - 8));
            top = plot.top - height - 10;
        }
        // 40 px : sous la barre d'administration de WordPress
        top = Math.max(40, Math.min(top, page.clientHeight - height - 8));
        tip.style.left = Math.round(left) + 'px';
        tip.style.top = Math.round(top) + 'px';
    }

    function hideTip() {
        mark(false);
        shown = null;
        tip.hidden = true;
    }

    function allBars() {
        return Array.prototype.slice.call(root.querySelectorAll('.optimizr-track__bar'));
    }

    // Barre survolée et colonne de la courbe des visites : marquées ensemble
    function mark(on) {
        if (!shown) {
            return;
        }
        var column = root.querySelector('[data-track-col="' + allBars().indexOf(shown) + '"]');
        shown.classList.toggle('is-hover', on);
        if (column) {
            column.classList.toggle('is-hover', on);
        }
    }

    // La barre visée : elle-même, ou celle de la colonne survolée dans la courbe des visites
    function barOf(target) {
        if (!target || !target.closest) {
            return null;
        }
        var column = target.closest('[data-track-col]');
        if (column) {
            return allBars()[parseInt(column.getAttribute('data-track-col'), 10)] || null;
        }
        return target.closest('.optimizr-track__bar');
    }

    root.addEventListener('pointerover', function (event) {
        // Au doigt, le toucher ouvre directement le détail : pas d'infobulle qui resterait affichée
        if (event.pointerType === 'touch') {
            return;
        }
        var bar = barOf(event.target);
        if (bar && bar !== shown) {
            showTip(bar);
        }
    });

    root.addEventListener('pointerout', function (event) {
        var bar = barOf(event.target);
        if (bar && bar !== barOf(event.relatedTarget)) {
            hideTip();
        }
    });

    root.addEventListener('focusin', function (event) {
        var bar = barOf(event.target);
        // Seulement au clavier : après un clic, la barre garde le focus sans raison d'afficher l'infobulle
        if (bar && bar.matches(':focus-visible')) {
            showTip(bar);
        }
    });

    root.addEventListener('focusout', function (event) {
        if (barOf(event.target)) {
            hideTip();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            hideTip();
        }
    });

    window.addEventListener('scroll', hideTip, true);
    window.addEventListener('resize', hideTip);

    /* ---------- Clavier : un seul arrêt de tabulation pour le graphique, les flèches entre les barres ---------- */

    function rove() {
        var bars = root.querySelectorAll('.optimizr-track__bar');
        var stop = root.querySelector('.optimizr-track__bar.is-open') || bars[bars.length - 1];
        for (var i = 0; i < bars.length; i++) {
            bars[i].tabIndex = bars[i] === stop ? 0 : -1;
        }
    }

    rove();

    root.addEventListener('keydown', function (event) {
        var bar = barOf(event.target);
        if (!bar) {
            return;
        }
        var bars = Array.prototype.slice.call(root.querySelectorAll('.optimizr-track__bar'));
        var index = bars.indexOf(bar);
        var next = { ArrowLeft: index - 1, ArrowRight: index + 1, Home: 0, End: bars.length - 1 }[event.key];
        if (next === undefined || !bars[next]) {
            return;
        }
        event.preventDefault();
        bar.tabIndex = -1;
        bars[next].tabIndex = 0;
        bars[next].focus();
    });

    /* ---------- Changement de vue sans recharger la page ---------- */

    if (!window.fetch || !window.DOMParser || !window.history || !window.history.pushState) {
        return;
    }

    var request = 0;

    function load(url, push, key) {
        var current = ++request;
        hideTip();
        root.classList.add('is-loading');
        root.setAttribute('aria-busy', 'true');

        window.fetch(url, { credentials: 'same-origin' })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('http');
                }
                return response.text();
            })
            .then(function (html) {
                if (current !== request) {
                    return;
                }
                var next = new DOMParser().parseFromString(html, 'text/html').querySelector('.optimizr-track');
                if (!next) {
                    throw new Error('content');
                }
                root.innerHTML = next.innerHTML;
                rove();
                root.classList.remove('is-loading');
                root.removeAttribute('aria-busy');
                if (push) {
                    window.history.pushState({ optimizrTrack: true }, '', url);
                }
                restoreFocus(key);
            })
            .catch(function () {
                if (current === request) {
                    window.location.href = url;
                }
            });
    }

    // Le contenu vient d'être remplacé : le focus retourne sur le détail ouvert, ou sur le lien qui vient de servir
    function restoreFocus(key) {
        if (!key) {
            return;
        }
        var day = root.querySelector('.optimizr-track__day');
        var target = null;
        if (key.indexOf('day:') === 0 && day) {
            target = day;
        } else {
            var links = root.querySelectorAll('[data-track-nav]');
            for (var i = 0; i < links.length; i++) {
                if (links[i].getAttribute('data-track-nav') === key) {
                    target = links[i];
                    break;
                }
            }
        }
        if (!target) {
            return;
        }
        target.focus({ preventScroll: true });
        if (target === day && day.scrollIntoView) {
            var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            day.scrollIntoView({ block: 'nearest', behavior: still ? 'auto' : 'smooth' });
        }
    }

    root.addEventListener('click', function (event) {
        // Une colonne de la courbe des visites ouvre le détail, comme sa barre
        var column = event.target.closest ? event.target.closest('[data-track-col]') : null;
        var link = column ? barOf(column) : (event.target.closest ? event.target.closest('a[data-track-nav]') : null);
        if (!link || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        event.preventDefault();
        load(link.href, true, link.getAttribute('data-track-nav'));
    });

    window.addEventListener('popstate', function () {
        load(window.location.href, false, '');
    });
})();
