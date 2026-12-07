/**
 * Optimizr — suivi des conversions sur le site (functions/conversions.php).
 *
 * Actions suivies (window.optimizrConversions.actions) : formulaire envoyé (form : Contact Form 7, WPForms, Gravity
 * Forms, Fluent Forms, Elementor Pro, Ninja Forms, Formidable), inscription à la lettre d'information MailPoet,
 * Brevo ou Mailchimp for WordPress, ou par une case cochée dans un de ces formulaires, une commande WooCommerce, un
 * commentaire ou une création de compte (newsletter), page de remerciement (thankyou), clic sur un numéro de téléphone
 * (phone), une adresse email (email), WhatsApp (whatsapp), un service de prise de rendez-vous (booking), un
 * itinéraire (directions), un élément de classe optimizr-conversion (cta), un fichier (download), le formulaire
 * d'avis Google (review), un réseau social (social) ; WooCommerce : add_to_cart, begin_checkout, purchase.
 * Chaque conversion part :
 * - vers gtag() (Google Analytics 4, Google Ads), qui applique le Google Consent Mode v2 ;
 * - vers le dataLayer de Google Tag Manager : { event: 'optimizr_conversion', conversion_action, conversion_event } ;
 * - en évènement DOM « optimizr:conversion » sur document, pour les extensions (Optimizr Pro : Google Ads, Meta).
 * Rien n'est envoyé à un outil que tarteaucitron.js n'a pas chargé. Un signal anonyme compte la conversion sur le
 * site (onglet Suivi, functions/tracking.php), que le visiteur ait accepté les cookies ou non : action, page, accord,
 * type d'appareil et élément du site qui a servi (numéro appelé, fichier, formulaire, texte du bouton). Rien n'est
 * lu ni écrit dans le navigateur pour cela (ni cookie, ni stockage local).
 * Autres formulaires ou boutons : window.optimizrConversion('form', { form_id: 'devis' }).
 */
(function () {
    'use strict';

    var config = window.optimizrConversions;
    if (!config || !config.actions || !config.actions.length) return;

    var enabled = {};
    config.actions.forEach(function (action) { enabled[action] = true; });
    var last = {};

    // Type d'appareil pour l'onglet Suivi : 1 mobile, 2 tablette, 3 ordinateur. Seul ce chiffre quitte le navigateur.
    function deviceType() {
        var ua = navigator.userAgent || '';
        // iPadOS se présente comme un Mac : l'écran tactile fait la différence
        if (/iPad|Tablet|PlayBook|Silk/i.test(ua) || (/Android/i.test(ua) && !/Mobile/i.test(ua))
            || (/Macintosh/i.test(ua) && navigator.maxTouchPoints > 1)) return '2';
        return /Mobi|iPhone|iPod|Android/i.test(ua) ? '1' : '3';
    }

    // Élément du site qui a servi, d'après les paramètres de la conversion : formulaire (extension et identifiant),
    // fichier, texte du bouton, domaine du lien, produit. Jamais une saisie du visiteur.
    function elementOf(action, params) {
        var value = '';
        if (action === 'form' || action === 'newsletter') {
            var source = params.form_plugin || params.method || '';
            value = source && params.form_id ? source + ' #' + params.form_id : (source || params.form_id || '');
        } else if (action === 'download') {
            value = params.file_name;
        } else if (action === 'cta') {
            value = params.link_text;
        } else if (action === 'booking' || action === 'directions' || action === 'social') {
            value = params.link_domain;
        } else if (action === 'add_to_cart' && params.items && params.items[0]) {
            value = params.items[0].item_name || params.items[0].item_id;
        }
        return String(value || '');
    }

    // Numéro ou adresse d'un lien tel:, mailto: ou WhatsApp : ce que le site affiche, sans les paramètres du lien
    function linkTarget(action, link) {
        var href = (link.getAttribute('href') || '').trim();
        var value = '';
        if (action === 'phone' || action === 'email') {
            value = href.slice(href.indexOf(':') + 1).split('?')[0];
        } else if (action === 'whatsapp') {
            var phone = /[?&]phone=([^&#]+)/.exec(href);
            value = phone ? phone[1] : ((link.hostname || '').toLowerCase() === 'wa.me' ? (link.pathname || '').replace(/\//g, '') : '');
        }
        try { value = decodeURIComponent(value); } catch (e) { /* valeur telle quelle */ }
        // Un même numéro s'écrit de plusieurs façons d'un lien à l'autre : seuls les chiffres et le + sont gardés
        return action === 'email' ? value.trim().toLowerCase() : value.replace(/[^\d+]/g, '');
    }

    function track(action, params, extra, element) {
        var event = config.events[action];
        if (!event) return;

        // Double clic, ou formulaire renvoyé dans la seconde : une seule conversion
        var now = Date.now();
        if (last[action] && now - last[action] < 1500) return;
        last[action] = now;

        params = params || {};

        // Compte connecté qui peut modifier le site (7.36.0) : la conversion est montrée, pas comptée ni envoyée
        if (config.preview) {
            notice(action);
            return;
        }

        // Google Analytics / Google Ads : gtag() n'existe qu'une fois le script de Google chargé par Tarteaucitron,
        // après le chargement de la page. Une conversion vue avant (commande, page de remerciement) l'attend.
        if (config.gtag) {
            when(function () { return typeof window.gtag === 'function'; }, function () {
                window.gtag('event', event.ga4, params);
            }, TOOL_WAIT);
        }
        // Google Tag Manager lit toute sa file à son chargement : la conversion peut y être déposée d'avance
        if (config.gtm) {
            window.dataLayer = window.dataLayer || [];
            var data = { event: 'optimizr_conversion', conversion_action: action, conversion_event: event.ga4 };
            Object.keys(params).forEach(function (key) { data[key] = params[key]; });
            window.dataLayer.push(data);
        }

        var detail = { action: action, event: event, params: params };
        if (extra) {
            Object.keys(extra).forEach(function (key) { detail[key] = extra[key]; });
        }
        // Champs du formulaire (7.36.0) : seules les adresses e-mail accompagnent la conversion, et seulement si
        // quelqu'un s'en sert (conversions améliorées d'Optimizr Pro). Le reste de la saisie ne quitte pas le formulaire.
        if (detail.inputs) detail.inputs = config.inputs ? emailsOnly(detail.inputs) : [];
        // Une conversion vue pendant la lecture de la page est annoncée une fois la page lue : les scripts placés
        // après celui-ci (Optimizr Pro) n'écoutent pas encore
        onReady(function () {
            var custom;
            try {
                custom = new CustomEvent('optimizr:conversion', { detail: detail });
            } catch (e) {
                custom = document.createEvent('CustomEvent');
                custom.initCustomEvent('optimizr:conversion', false, false, detail);
            }
            document.dispatchEvent(custom);
        });

        // Compte anonyme pour l'onglet Suivi : action, chemin de la page, accord du visiteur pour la mesure
        // d'audience, type d'appareil, élément du site qui a servi ; numéro de commande pour un achat (le montant
        // est relu côté serveur). Ni cookie ni donnée du visiteur. L'accord n'est connu qu'une fois le bandeau
        // prêt : le signal l'attend, et part de toute façon si le visiteur quitte la page avant.
        if (config.ping && navigator.sendBeacon && window.FormData) {
            var label = (element || elementOf(action, params)).slice(0, 100);
            when(settled, function () {
                var body = new FormData();
                body.append('action', 'haptic_conversion_seen');
                body.append('type', action);
                // Chemin de la page et sa signature, écrits par le site : le compteur refuse une adresse inventée
                body.append('page', config.page || window.location.pathname);
                if (config.sig) body.append('sig', config.sig);
                body.append('consent', consentState());
                body.append('device', deviceType());
                body.append('element', label);
                if (action === 'purchase' && config.woo && config.woo.purchase) body.append('order', config.woo.purchase.order || '');
                navigator.sendBeacon(config.ping, body);
            }, SETTLE_WAIT, true);
        }
    }

    /*
     * Attente d'un outil. Tarteaucitron lance ses services après le chargement de la page, et le script de Google
     * arrive encore après : une conversion vue dès l'ouverture de la page (commande WooCommerce, page de
     * remerciement, inscription annoncée par le serveur) partait avant, donc nulle part.
     * when(test, run, limit, always) : run() dès que test() est vrai, vérifié quatre fois par seconde pendant
     * limit millisecondes. Passé ce délai, la conversion est abandonnée (l'outil n'est jamais venu : visiteur qui
     * refuse, bloqueur de publicité), sauf avec always, qui l'envoie quand même, comme à la fermeture de la page.
     */
    var TOOL_WAIT = 120000;
    var SETTLE_WAIT = 8000;
    var waiting = [];
    var timer = null;

    function check(leaving) {
        var now = Date.now();
        waiting = waiting.filter(function (item) {
            var ready = false;
            try { ready = item.test(); } catch (e) { /* outil illisible : on attend */ }
            if (ready || (item.always && (leaving || now > item.until))) {
                try { item.run(); } catch (e) { /* une conversion en échec ne bloque pas les autres */ }
                return false;
            }
            return now <= item.until;
        });
        if (!waiting.length && timer) {
            clearInterval(timer);
            timer = null;
        }
    }

    function when(test, run, limit, always) {
        waiting.push({ test: test, run: run, until: Date.now() + limit, always: !!always });
        check(false);
        if (waiting.length && !timer) timer = setInterval(function () { check(false); }, 250);
    }

    window.addEventListener('pagehide', function () { check(true); });

    // Le bandeau a-t-il lu le choix du visiteur ? Oui quand Tarteaucitron a traité tous les services déclarés.
    function settled() {
        var tac = window.tarteaucitron;
        if (!tac) return document.readyState === 'complete';
        var jobs = Array.isArray(tac.job) ? tac.job : [];
        var added = tac.added || {};
        if (!jobs.length) return false;
        for (var i = 0; i < jobs.length; i++) {
            if (added[jobs[i]] !== true) return false;
        }
        return true;
    }

    function emailsOnly(inputs) {
        return (inputs || []).filter(function (field) {
            return field && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(field.value || '').trim());
        });
    }

    // Message affiché à un compte connecté : la conversion est reconnue, mais ses essais ne faussent pas les chiffres
    function notice(action) {
        var text = (config.preview && config.preview[action]) || action;
        var box = document.getElementById('optimizr-conversion-notice');
        if (!box) {
            box = document.createElement('div');
            box.id = 'optimizr-conversion-notice';
            box.setAttribute('role', 'status');
            box.style.cssText = 'position:fixed;left:16px;bottom:16px;z-index:999999;max-width:340px;padding:12px 14px;border-radius:8px;'
                + 'background:#1e1e1e;color:#fff;font:14px/1.45 system-ui,sans-serif;box-shadow:0 4px 16px rgba(0,0,0,.25)';
            (document.body || document.documentElement).appendChild(box);
        }
        box.textContent = (config.preview.message || '').replace('%s', text);
        box.style.display = 'block';
        clearTimeout(notice.timer);
        notice.timer = setTimeout(function () { box.style.display = 'none'; }, 8000);
    }

    // 1 : Google Analytics ou Tag Manager accepté ; 0 : refusé ; 3 : pas encore répondu au bandeau (7.36.0) ;
    // 2 : aucun outil de mesure
    function consentState() {
        if (!config.gtag && !config.gtm) return '2';
        var state = window.tarteaucitron && window.tarteaucitron.state ? window.tarteaucitron.state : {};
        if ((config.gtag && state.gtag === true) || (config.gtm && state.googletagmanager === true)) return '1';
        return (config.gtag && state.gtag === false) || (config.gtm && state.googletagmanager === false) ? '0' : '3';
    }

    // API publique : formulaires d'autres extensions, boutons du thème
    window.optimizrConversion = function (action, params) {
        if (enabled[action]) track(action, params);
    };

    var DOWNLOAD = /\.(pdf|docx?|xlsx?|pptx?|odt|ods|odp|csv|zip|rar|7z|epub)$/i;

    function hostMatches(host, domains) {
        host = host.replace(/^www\./, '');
        for (var i = 0; i < domains.length; i++) {
            if (host === domains[i] || host.slice(-domains[i].length - 1) === '.' + domains[i]) return true;
        }
        return false;
    }

    var SOCIAL = ['facebook.com', 'fb.com', 'instagram.com', 'linkedin.com', 'tiktok.com', 'youtube.com', 'youtu.be',
        'x.com', 'twitter.com', 'pinterest.com', 'pinterest.fr', 'threads.net', 'snapchat.com'];

    function linkAction(link) {
        var href = (link.getAttribute('href') || '').trim();
        var lower = href.toLowerCase();
        if (lower.indexOf('tel:') === 0) return 'phone';
        if (lower.indexOf('mailto:') === 0) return 'email';
        if (lower.indexOf('whatsapp:') === 0) return 'whatsapp';
        if (lower.indexOf('geo:') === 0 || lower.indexOf('maps:') === 0) return 'directions';
        if (!/^https?:/i.test(link.href)) return '';
        if (link.hasAttribute('download') || DOWNLOAD.test(link.pathname || '')) return 'download';
        var host = (link.hostname || '').toLowerCase().replace(/^www\./, '');
        var path = (link.pathname || '').toLowerCase();
        if (host === 'wa.me' || hostMatches(host, ['whatsapp.com'])) return 'whatsapp';
        if (config.booking && config.booking.length && hostMatches(host, config.booking)) return 'booking';
        // Avis Google avant l'itinéraire : les deux passent par des adresses Google
        if ((host === 'g.page' && /\/review\/?$/.test(path)) || path.indexOf('writereview') > -1) return 'review';
        if (/^(maps\.)?google\.[a-z.]+$/.test(host) && (host.indexOf('maps.') === 0 || path.indexOf('/maps') === 0)) return 'directions';
        if (host === 'maps.app.goo.gl' || (host === 'goo.gl' && path.indexOf('/maps') === 0)
            || hostMatches(host, ['waze.com', 'maps.apple.com'])) return 'directions';
        if (hostMatches(host, SOCIAL)) return 'social';
        return '';
    }

    function linkLocation(el) {
        return el.closest('header, nav') ? 'header' : (el.closest('footer') ? 'footer' : 'content');
    }

    document.addEventListener('click', function (e) {
        var target = e.target && e.target.closest ? e.target : null;
        if (!target) return;

        // Bouton ou lien marqué de la classe optimizr-conversion (en plus de l'action propre au lien)
        var marked = enabled.cta ? target.closest('.optimizr-conversion') : null;
        if (marked) {
            track('cta', {
                link_text: (marked.getAttribute('aria-label') || marked.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 100),
                link_location: linkLocation(marked)
            });
        }

        var link = target.closest('a[href]');
        if (!link) return;
        var action = linkAction(link);
        if (!action || !enabled[action]) return;

        var params = { link_location: linkLocation(link) };
        if (action === 'booking' || action === 'directions' || action === 'social') params.link_domain = (link.hostname || '').replace(/^www\./, '');
        if (action === 'download') {
            var file = (link.pathname || '').split('/').pop() || '';
            try { file = decodeURIComponent(file); } catch (e) { /* nom tel quel */ }
            params.file_name = file;
            params.file_extension = file.indexOf('.') > -1 ? file.split('.').pop().toLowerCase() : '';
        }
        track(action, params, null, linkTarget(action, link));
    }, true);

    function onReady(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback);
        } else {
            callback();
        }
    }

    // Page de remerciement : chemin de la page parmi ceux saisis (sans barre finale ni majuscules)
    if (enabled.thankyou && config.thankyou && config.thankyou.length) {
        var here = '/' + window.location.pathname.toLowerCase().replace(/^\/+|\/+$/g, '');
        try { here = decodeURI(here); } catch (e) { /* chemin tel quel */ }
        // Page rechargée ou retrouvée par « Précédent » : le contact a déjà été compté à son premier affichage (7.36.0)
        var arrival = window.performance && performance.getEntriesByType ? (performance.getEntriesByType('navigation')[0] || {}).type : '';
        if (config.thankyou.indexOf(here) > -1 && arrival !== 'reload' && arrival !== 'back_forward') track('thankyou', { page_path: here });
    }

    /*
     * Lettre d'information. method : outil d'emailing ou extension d'origine (paramètre recommandé de l'évènement
     * GA4 sign_up). inputs : champs du formulaire [{ name, value }], comme pour Contact Form 7 (Optimizr Pro en tire
     * l'email des conversions améliorées). element : élément du site pour l'onglet Suivi.
     */
    function signUp(method, formId, inputs, element) {
        if (!enabled.newsletter) return;
        track('newsletter', { method: method, form_id: String(formId || '') }, { inputs: inputs || [] }, element);
    }

    /*
     * Case « Je souhaite recevoir la newsletter » d'un formulaire (functions/conversions-optin.php) : case cochée
     * (ou bouton « Oui » choisi) reconnue par son nom ou son libellé. Renvoie { method } ou null.
     */
    var test = function (re, text) { return !!(re && text && re.test(text)); };
    // Espaces et apostrophes typographiques ramenés à leur forme simple (’ saisi ' dans l'assistant, et l'inverse)
    var clean = function (text) { return String(text || '').replace(/[\u2018\u2019\u02bc`]/g, "'").replace(/\s+/g, ' ').trim(); };
    var optin = null;
    if (enabled.newsletter && config.optin) {
        var regex = function (source) {
            try { return source ? new RegExp(source, 'i') : null; } catch (e) { return null; }
        };
        optin = {
            names: regex(config.optin.names),
            excludeNames: regex(config.optin.exclude_names),
            labels: regex(config.optin.labels),
            excludeLabels: regex(config.optin.exclude_labels),
            tools: Object.keys(config.optin.tools || {}).map(function (tool) { return [tool, regex(config.optin.tools[tool])]; }),
            // Cases propres au site, saisies dans l'assistant : texte de la case (ou une partie), ou nom du champ
            custom: (config.optin.custom || []).map(function (entry) { return clean(entry).toLowerCase(); }).filter(Boolean)
        };
    }

    // Libellé d'une case : balise label, attribut aria-label, ou bloc du champ s'il est court
    function optinLabel(input) {
        var text = input.getAttribute('aria-label') || '';
        if (input.id && window.CSS && CSS.escape) {
            var forLabel = input.form ? input.form.querySelector('label[for="' + CSS.escape(input.id) + '"]') : null;
            if (forLabel) text += ' ' + forLabel.textContent;
        }
        var label = input.closest('label');
        if (label) text += ' ' + label.textContent;
        var group = input.closest('.wpcf7-form-control-wrap, .gfield, .wpforms-field, .elementor-field-group, .ff-el-group, '
            + '.nf-field-container, .frm_form_field, .form-row, .comment-form-cookies-consent, p, li');
        if (group && clean(group.textContent).length < 300) text += ' ' + group.textContent;
        return clean(text);
    }

    // Case désignée par le propriétaire du site : classe CSS optimizr-newsletter (sur la case ou son bloc), texte
    // saisi dans l'assistant contenu dans le libellé, ou nom du champ
    function customOptin(input, text) {
        if (input.closest('.optimizr-newsletter')) return true;
        text = text.toLowerCase();
        var name = (input.name || '').toLowerCase();
        for (var i = 0; i < optin.custom.length; i++) {
            var entry = optin.custom[i];
            if (text.indexOf(entry) > -1 || name === entry || (entry.indexOf(' ') === -1 && name.indexOf(entry) > -1)) return true;
        }
        return false;
    }

    function optinOf(form) {
        if (!optin || !form || !form.querySelectorAll) return null;
        var inputs = form.querySelectorAll('input[type="checkbox"]:checked, input[type="radio"]:checked');
        for (var i = 0; i < inputs.length; i++) {
            var input = inputs[i];
            var name = (input.name || '') + ' ' + (input.id || '');
            var value = clean(input.value);
            var label = optinLabel(input);
            // Bouton radio : seulement la réponse « Oui » d'une question sur la lettre d'information
            if (input.type === 'radio' && !/^(oui|yes|y|1|true|on|si|sí|ja)$/i.test(value)) continue;
            if (!customOptin(input, label + ' ' + value)) {
                if (test(optin.excludeNames, name) || test(optin.excludeLabels, label + ' ' + value)) continue;
                if (!test(optin.names, input.name || '') && !test(optin.labels, label + ' ' + value)) continue;
            }
            var method = '';
            for (var t = 0; t < optin.tools.length; t++) {
                if (test(optin.tools[t][1], input.name || '')) { method = optin.tools[t][0]; break; }
            }
            return { method: method };
        }
        return null;
    }

    /*
     * Formulaires : message réellement envoyé, jamais au simple clic. Les champs saisis sont relevés à l'envoi
     * (l'extension vide souvent le formulaire avant d'annoncer le succès) et accompagnent la conversion (inputs).
     */
    if (enabled.form || enabled.newsletter) {
        var submitted = window.WeakMap ? new WeakMap() : null;
        var lastFields = [];
        var lastOptin = null;
        var formFields = function (form) {
            var fields = [];
            if (!form || !window.FormData) return fields;
            try {
                new FormData(form).forEach(function (value, name) {
                    if (typeof value === 'string' && value !== '' && !/password|token|nonce|captcha|^_/i.test(name)) {
                        fields.push({ name: name, value: value });
                    }
                });
            } catch (e) { /* formulaire illisible */ }
            return fields;
        };
        document.addEventListener('submit', function (e) {
            if (!e.target || e.target.tagName !== 'FORM') return;
            lastFields = formFields(e.target);
            // Case d'inscription cochée au moment de l'envoi (l'extension peut vider le formulaire avant le succès)
            lastOptin = enabled.newsletter ? optinOf(e.target) : null;
            if (submitted) submitted.set(e.target, { fields: lastFields, optin: lastOptin });
        }, true);
        var sentOf = function (form) {
            return (form && submitted && submitted.get(form)) || { fields: lastFields, optin: lastOptin };
        };
        var formSent = function (plugin, formId, form, inputs) {
            var sent = sentOf(form);
            var fields = inputs && inputs.length ? inputs : sent.fields;
            if (enabled.form) track('form', { form_plugin: plugin, form_id: String(formId || '') }, { inputs: fields });
            // Message envoyé avec la case « Je souhaite recevoir la newsletter » cochée : inscription aussi
            if (sent.optin) {
                signUp(sent.optin.method || plugin, formId, fields, plugin + (formId ? ' #' + formId : ''));
                sent.optin = null;
                if (!form) lastOptin = null;
            }
        };

        // Contact Form 7
        document.addEventListener('wpcf7mailsent', function (e) {
            var detail = e.detail || {};
            formSent('Contact Form 7', detail.contactFormId, e.target, detail.inputs || []);
        });

        // Fluent Forms : évènement DOM sur document
        document.addEventListener('fluentform_submission_success', function (e) {
            var form = e.detail && e.detail.form;
            formSent('Fluent Forms', form && form.getAttribute ? (form.getAttribute('data-form_id') || form.id) : '', form);
        });

        onReady(function () {
            var $ = window.jQuery;
            if ($ && $.fn && $.fn.on) {
                // WPForms (AJAX ; aussi avant une redirection)
                $(document).on('wpformsAjaxSubmitSuccess', function (e) {
                    var form = e.target;
                    formSent('WPForms', form && form.getAttribute ? form.getAttribute('data-formid') : '', form);
                });
                // Gravity Forms (AJAX)
                $(document).on('gform_confirmation_loaded', function (e, formId) {
                    formSent('Gravity Forms', formId, document.getElementById('gform_' + formId));
                });
                // Elementor Pro
                $(document).on('submit_success', function (e) {
                    var form = e.target;
                    if (!form || !form.closest || !form.closest('.elementor-form, .elementor-widget-form')) return;
                    var id = form.querySelector('input[name="form_id"]');
                    formSent('Elementor Pro', id ? id.value : '', form);
                });
                // Formidable (AJAX)
                $(document).on('frmFormComplete', function (e, form) {
                    var el = form && form.jquery ? form[0] : form;
                    var id = el && el.querySelector ? el.querySelector('input[name="form_id"]') : null;
                    formSent('Formidable', id ? id.value : '', el);
                });
            }

            // Ninja Forms : canal « forms » de sa messagerie interne
            if (window.nfRadio && typeof window.nfRadio.channel === 'function') {
                window.nfRadio.channel('forms').on('submit:response', function (response) {
                    response = response || {};
                    var errors = response.errors;
                    if (errors && (Array.isArray(errors) ? errors.length : Object.keys(errors).length)) return;
                    var formId = response.data && response.data.form_id;
                    formSent('Ninja Forms', formId, document.querySelector('#nf-form-' + formId + '-cont form'));
                });
            }

            // Envoi sans AJAX : la page rechargée affiche le message de confirmation
            var confirmations = [
                ['WPForms', '[id^="wpforms-confirmation-"]', /(\d+)$/],
                ['Gravity Forms', '[id^="gform_confirmation_message_"]', /(\d+)$/],
                ['Formidable', '.frm_forms .frm_message', null]
            ];
            confirmations.forEach(function (c) {
                var el = document.querySelector(c[1]);
                if (!el) return;
                var match = c[2] ? (el.id || '').match(c[2]) : null;
                var container = c[2] ? null : el.closest('[id^="frm_form_"]');
                var id = match ? match[1] : (container ? (container.id.match(/frm_form_(\d+)/) || [])[1] : '');
                formSent(c[0], id, null, []);
            });
        });
    }

    /*
     * Lettre d'information : inscription confirmée par l'extension (formulaires MailPoet, Brevo, Mailchimp for
     * WordPress), jamais au simple clic. Les cases à cocher sont vues avec les formulaires, plus haut.
     */
    if (enabled.newsletter) {
        // Requête AJAX jQuery : données envoyées en chaîne (a=1&b=2) ou en tableau [{ name, value }]
        var ajaxFields = function (data) {
            var fields = [];
            if (Array.isArray(data)) {
                data.forEach(function (field) {
                    if (field && field.name) fields.push({ name: String(field.name), value: String(field.value || '') });
                });
            } else if (typeof data === 'string' && window.URLSearchParams) {
                new URLSearchParams(data).forEach(function (value, name) { fields.push({ name: name, value: value }); });
            }
            return fields;
        };
        var fieldValue = function (fields, name) {
            for (var i = 0; i < fields.length; i++) {
                if (fields[i].name === name) return fields[i].value;
            }
            return '';
        };

        // MailPoet (endpoint subscribers, méthode subscribe) et Brevo (sib_form_action=subscribe_form_submit) :
        // envoi AJAX par jQuery, réponse lue dans l'évènement global ajaxSuccess
        var watchAjax = function () {
            var $ = window.jQuery;
            if (!$ || !$.fn || !$.fn.on) return;
            $(document).on('ajaxSuccess', function (e, xhr, settings, response) {
                var fields = ajaxFields(settings && settings.data);
                if (!fields.length) return;
                response = response || (xhr && xhr.responseJSON) || {};

                if (fieldValue(fields, 'action') === 'mailpoet' && fieldValue(fields, 'endpoint') === 'subscribers'
                    && fieldValue(fields, 'method') === 'subscribe') {
                    // Champs « data[form_field_…] » : seuls ceux du visiteur sont gardés
                    var mailpoet = fields.filter(function (field) { return field.name.indexOf('data[form_field_') === 0; });
                    if (!response.errors || !response.errors.length) signUp('MailPoet', fieldValue(fields, 'data[form_id]'), mailpoet);
                    return;
                }
                if (fieldValue(fields, 'sib_form_action') === 'subscribe_form_submit') {
                    // « already_exist » : déjà inscrit, pas de nouvelle conversion
                    if (response.status === 'success' || response.status === 'update') {
                        signUp('Brevo', fieldValue(fields, 'sib_form_id'), fields.filter(function (field) {
                            return field.name !== 'security' && field.name.indexOf('sib_') !== 0;
                        }));
                    }
                }
            });
        };

        // Formulaire Brevo intégré (code HTML copié depuis Brevo, envoyé à sibforms.com) : le panneau
        // #success-message s'affiche, ou la page de confirmation remplace le formulaire
        var watchBrevoEmbed = function () {
            var container = document.getElementById('sib-form-container');
            var form = document.getElementById('sib-form');
            if (!container || !form || !window.MutationObserver) return;
            var type = form.getAttribute('data-type');
            if (type && type !== 'subscription') return;

            var pending = null;
            form.addEventListener('submit', function () {
                var fields = [];
                if (window.FormData) {
                    new FormData(form).forEach(function (value, name) {
                        if (typeof value === 'string' && name !== 'g-recaptcha-response') fields.push({ name: name, value: value });
                    });
                }
                pending = fields;
            }, true);

            new MutationObserver(function () {
                if (!pending) return;
                var success = container.querySelector('#success-message');
                var error = container.querySelector('#error-message');
                if ((success && success.classList.contains('sib-form-message-panel--active')) || !container.contains(form)) {
                    signUp('Brevo', form.getAttribute('action') ? form.getAttribute('action').split('/').pop() : '', pending);
                    pending = null;
                } else if (error && error.classList.contains('sib-form-message-panel--active')) {
                    pending = null;
                }
            }).observe(container, { attributes: true, attributeFilter: ['class'], childList: true, subtree: true });
        };

        // Mailchimp for WordPress : évènement « subscribed » de son API (formulaire envoyé en AJAX ou page rechargée).
        // Si son script n'est pas encore chargé, la file d'attente qu'il lit au démarrage est créée comme il le fait.
        if (config.mc4wp) {
            window.mc4wp = window.mc4wp || {
                listeners: [],
                forms: {
                    on: function (event, callback) { window.mc4wp.listeners.push({ event: event, callback: callback }); }
                }
            };
        }
        if (window.mc4wp && window.mc4wp.forms && typeof window.mc4wp.forms.on === 'function') {
            window.mc4wp.forms.on('subscribed', function (form, data) {
                var inputs = [];
                Object.keys(data || {}).forEach(function (name) {
                    if (typeof data[name] === 'string' && name.indexOf('_mc4wp') !== 0) inputs.push({ name: name, value: data[name] });
                });
                signUp('Mailchimp', form && form.id, inputs);
            });
        }

        onReady(function () { watchAjax(); watchBrevoEmbed(); });
    }

    /*
     * WooCommerce : ajout au panier (AJAX par les listes et les blocs ; formulaire classique préparé par le serveur),
     * page de commande et confirmation de commande (montant, devise et articles préparés par le serveur).
     */
    var woo = config.woo || {};
    var currency = woo.currency || '';
    var shop = function (action, data, extra) {
        if (!enabled[action] || !data) return;
        var params = { currency: data.currency || currency, value: Number(data.value) || 0 };
        if (data.items && data.items.length) params.items = data.items;
        if (data.transaction_id) params.transaction_id = data.transaction_id;
        track(action, params, extra);
    };
    if (woo.added) shop('add_to_cart', woo.added);
    if (woo.checkout) shop('begin_checkout', woo.checkout);
    if (woo.purchase) shop('purchase', woo.purchase, { inputs: woo.purchase.email ? [{ name: 'email', value: woo.purchase.email }] : [] });

    /*
     * Case d'inscription cochée dans une commande WooCommerce (lue par le serveur, une fois par commande), un
     * commentaire ou une création de compte (jeton à usage unique de l'adresse, retiré ensuite de la barre d'adresse).
     */
    if (woo.signup) {
        signUp(woo.signup.method, 'checkout', woo.signup.email ? [{ name: 'email', value: woo.signup.email }] : [], woo.signup.element);
    }
    if (config.signup) {
        signUp(config.signup.method, '', [], config.signup.element);
    }
    if (window.history && history.replaceState && /[?&]optimizr-signup=/.test(window.location.search)) {
        var search = window.location.search.replace(/([?&])optimizr-signup=[^&]*&?/, '$1').replace(/[?&]$/, '');
        history.replaceState(history.state, '', window.location.pathname + search + window.location.hash);
    }

    if (enabled.add_to_cart) {
        var addedToCart = function (button) {
            var params = { currency: currency };
            var id = button && button.getAttribute ? (button.getAttribute('data-product_sku') || button.getAttribute('data-product_id')) : '';
            if (id) params.items = [{ item_id: String(id), quantity: Number(button.getAttribute('data-quantity')) || 1 }];
            track('add_to_cart', params);
        };
        onReady(function () {
            var $ = window.jQuery;
            if ($ && $.fn && $.fn.on) {
                $(document.body).on('added_to_cart', function (e, fragments, hash, $button) {
                    addedToCart($button && $button.jquery ? $button[0] : $button);
                });
            }
            // Blocs WooCommerce (le même ajout peut aussi passer par added_to_cart : une seule conversion)
            document.body.addEventListener('wc-blocks_added_to_cart', function () { addedToCart(null); });
        });
    }
})();
