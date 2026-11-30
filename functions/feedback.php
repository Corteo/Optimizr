<?php

if (!defined('ABSPATH')) {
    exit;
}

/*
 * « Donner mon avis » : un bouton de l'en-tête de la page d'options ouvre une fenêtre où l'administrateur
 * écrit un retour (problème, idée, question) à l'auteur d'Optimizr.
 *
 * Envoi : wp_mail(), depuis le serveur du site, vers HAPTIC_OPTIMIZR_FEEDBACK_EMAIL (filtre haptic_feedback_recipient).
 * Rien ne part sans clic sur « Envoyer », la fenêtre dit ce qui est joint, et l'adresse de réponse
 * comme les informations techniques peuvent être retirées. Limité à 5 envois par heure et par compte.
 */

// Destinataire des retours (adresse de contact d'Optimizr)
if (!defined('HAPTIC_OPTIMIZR_FEEDBACK_EMAIL')) {
    define('HAPTIC_OPTIMIZR_FEEDBACK_EMAIL', 'hello@hapticstudio.fr');
}
// Envois autorisés par compte et par heure
define('HAPTIC_FEEDBACK_LIMIT', 5);
// Longueur maximale du message (caractères)
define('HAPTIC_FEEDBACK_MAX_LENGTH', 5000);

/** Adresse qui reçoit les retours (vide : le bouton n'est pas affiché). */
function haptic_feedback_recipient()
{
    $email = sanitize_email(apply_filters('haptic_feedback_recipient', HAPTIC_OPTIMIZR_FEEDBACK_EMAIL));
    return is_email($email) ? $email : '';
}

/** Le compte courant peut-il envoyer un retour ? Même droit que pour les réglages d'Optimizr. */
function haptic_feedback_can_send()
{
    return current_user_can('manage_options') && haptic_feedback_recipient() !== '';
}

/** Types de retour : clé => libellé. */
function haptic_feedback_types()
{
    return [
        'bug'      => __('Something is not working', 'optimizr'),
        'idea'     => __('An idea or a suggestion', 'optimizr'),
        'question' => __('A question', 'optimizr'),
        'other'    => __('Something else', 'optimizr'),
    ];
}

/**
 * Informations techniques jointes au retour (libellé => valeur), sans donnée personnelle ni réglage sensible.
 */
function haptic_feedback_context()
{
    global $wp_version;

    $modules = [];
    foreach (haptic_modules() as $slug => $module) {
        if (haptic_is_module_active($slug)) {
            $modules[] = wp_strip_all_tags($module['label'] ?? $slug);
        }
    }
    $theme = wp_get_theme();

    $context = [
        __('Site', 'optimizr')      => home_url('/'),
        'Optimizr'                  => HAPTIC_OPTIMIZR_VERSION,
        'Optimizr Pro'              => defined('HAPTIC_OPTIMIZR_PRO_VERSION') ? HAPTIC_OPTIMIZR_PRO_VERSION : __('not installed', 'optimizr'),
        'WordPress'                 => $wp_version . (is_multisite() ? ' (multisite)' : ''),
        'PHP'                       => PHP_VERSION,
        __('Theme', 'optimizr')     => $theme->get('Name') . ' ' . $theme->get('Version'),
        __('Language', 'optimizr')  => get_user_locale(),
        __('Modules', 'optimizr')   => $modules ? implode(', ', $modules) : '-',
    ];

    return apply_filters('haptic_feedback_context', $context);
}

/* ---------- Bouton et fenêtre ---------- */

add_action('haptic_header_actions', function () {
    if (!haptic_feedback_can_send()) {
        return;
    }
    $user = wp_get_current_user();
    ?>
    <button type="button" class="optimizr-btn optimizr-btn--ghost" data-optimizr-feedback-open aria-haspopup="dialog"><?php echo wp_kses(haptic_icon('mail', 16), haptic_kses_ui()); ?><?php esc_html_e('Give feedback', 'optimizr'); ?></button>

    <dialog class="optimizr-feedback" data-optimizr-feedback aria-labelledby="optimizr-feedback-title">
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="optimizr-feedback__form">
            <input type="hidden" name="action" value="haptic_send_feedback">
            <?php wp_nonce_field('haptic_send_feedback'); ?>
            <input type="hidden" name="tab" value="<?php echo esc_attr(haptic_current_tab()); ?>">

            <div class="optimizr-feedback__head">
                <h2 id="optimizr-feedback-title" class="optimizr-card__title"><?php esc_html_e('Give feedback on Optimizr', 'optimizr'); ?></h2>
                <p class="optimizr-card__desc"><?php esc_html_e('A problem, an idea, a question? Your message goes straight to the author of Optimizr, who reads every one.', 'optimizr'); ?></p>
            </div>

            <div class="optimizr-feedback__body">
                <p>
                    <label for="optimizr-feedback-type"><?php esc_html_e('Your message is about', 'optimizr'); ?></label>
                    <select id="optimizr-feedback-type" name="haptic_feedback[type]">
                        <?php foreach (haptic_feedback_types() as $key => $label) : ?>
                            <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p>
                    <label for="optimizr-feedback-message"><?php esc_html_e('Message', 'optimizr'); ?></label>
                    <textarea id="optimizr-feedback-message" name="haptic_feedback[message]" rows="6" required minlength="10" maxlength="<?php echo (int) HAPTIC_FEEDBACK_MAX_LENGTH; ?>" placeholder="<?php esc_attr_e('What happened, what you expected, or what you would like to see in Optimizr…', 'optimizr'); ?>"></textarea>
                </p>
                <p>
                    <label for="optimizr-feedback-email"><?php esc_html_e('Email for the reply', 'optimizr'); ?></label>
                    <input type="email" id="optimizr-feedback-email" name="haptic_feedback[email]" value="<?php echo esc_attr($user->user_email); ?>" autocomplete="email">
                    <span class="optimizr-field__help"><?php esc_html_e('Leave empty if you do not need an answer.', 'optimizr'); ?></span>
                </p>
                <label class="optimizr-check">
                    <input type="checkbox" name="haptic_feedback[context]" value="1" checked>
                    <span><?php esc_html_e('Attach technical information', 'optimizr'); ?> <span class="optimizr-muted">(<?php echo esc_html(implode(', ', array_keys(haptic_feedback_context()))); ?>)</span></span>
                </label>
                <p class="optimizr-field__help"><?php
                /* translators: %s: email address that receives the feedback */
                echo esc_html(sprintf(__('Sent by email to %s from this site\'s server. No password, setting or content of the site is sent.', 'optimizr'), haptic_feedback_recipient()));
                ?></p>
            </div>

            <div class="optimizr-feedback__actions">
                <button type="button" class="optimizr-btn optimizr-btn--ghost" data-optimizr-feedback-close><?php esc_html_e('Cancel', 'optimizr'); ?></button>
                <button type="submit" class="optimizr-btn optimizr-btn--primary"><?php echo wp_kses(haptic_icon('mail', 16), haptic_kses_ui()); ?><?php esc_html_e('Send', 'optimizr'); ?></button>
            </div>
        </form>
    </dialog>
    <?php
});

/* ---------- Envoi ---------- */

add_action('admin_post_haptic_send_feedback', function () {
    if (!haptic_feedback_can_send()) {
        wp_die(esc_html__('Access denied', 'optimizr'));
    }
    check_admin_referer('haptic_send_feedback');

    $tab = sanitize_key(wp_unslash($_POST['tab'] ?? 'dashboard'));
    $input = isset($_POST['haptic_feedback']) && is_array($_POST['haptic_feedback']) ? wp_unslash($_POST['haptic_feedback']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- chaque champ est nettoyé dans haptic_feedback_send()

    $result = haptic_feedback_send($input);
    wp_safe_redirect(add_query_arg('haptic_feedback', $result, haptic_admin_tab_url($tab)));
    exit;
});

/**
 * Envoie un retour à l'auteur.
 *
 * @param array $input type, message, email, context
 * @return string sent | empty | limit | failed
 */
function haptic_feedback_send(array $input)
{
    $types = haptic_feedback_types();
    $type = sanitize_key($input['type'] ?? '');
    $type = isset($types[$type]) ? $type : 'other';
    $message = trim(sanitize_textarea_field((string) ($input['message'] ?? '')));
    $email = sanitize_email((string) ($input['email'] ?? ''));
    $email = is_email($email) ? $email : '';

    if (mb_strlen($message) < 10) {
        return 'empty';
    }
    $message = mb_substr($message, 0, HAPTIC_FEEDBACK_MAX_LENGTH);

    // Limite d'envois par compte : une fenêtre d'une heure à partir du premier envoi
    $key = 'haptic_feedback_count_' . get_current_user_id();
    $window = get_transient($key);
    $window = is_array($window) && isset($window['count'], $window['until']) ? $window : ['count' => 0, 'until' => time() + HOUR_IN_SECONDS];
    if ($window['count'] >= HAPTIC_FEEDBACK_LIMIT) {
        return 'limit';
    }

    // Email lu par l'auteur : toujours en français, quelle que soit la langue du site
    $switched = switch_to_locale('fr_FR');

    $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    $details = [__('Type', 'optimizr') => $types[$type]];
    if ($email !== '') {
        $details[__('Reply to', 'optimizr')] = $email;
    }
    if (!empty($input['context'])) {
        $details += haptic_feedback_context();
    }

    /* translators: 1: type of feedback, 2: site name */
    $subject = sprintf(__('[Optimizr] %1$s - %2$s', 'optimizr'), $types[$type], $site);
    $args = [
        'label'      => __('Feedback', 'optimizr'),
        'title'      => $types[$type],
        // Un paragraphe par ligne : les retours à la ligne du message sont conservés
        'paragraphs' => array_values(array_filter(array_map('trim', preg_split('/\R/', $message)), 'strlen')),
        'details'    => $details,
    ];
    if ($email === '') {
        $args['note'] = __('No reply address was given.', 'optimizr');
    }

    // L'auteur répond directement à l'administrateur, pas à l'adresse d'envoi du site
    $headers = $email !== '' ? ['Reply-To: ' . $email] : [];
    $sent = haptic_mail_send(haptic_feedback_recipient(), $subject, $args, $headers);

    if ($switched) {
        restore_previous_locale();
    }
    if (!$sent) {
        return 'failed';
    }

    $window['count']++;
    set_transient($key, $window, max(1, $window['until'] - time()));
    return 'sent';
}

/* ---------- Message après l'envoi ---------- */

add_action('admin_notices', function () {
    $screen = get_current_screen();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- message affiché après la redirection d'un formulaire déjà vérifié par nonce, sans action
    $result = sanitize_key(wp_unslash($_GET['haptic_feedback'] ?? ''));
    if (!$screen || $screen->id !== HAPTIC_OPTIMIZR_ADMIN_HOOK || $result === '') {
        return;
    }

    $messages = [
        'sent'   => ['success', __('Thank you, your feedback has been sent.', 'optimizr')],
        'empty'  => ['error', __('Your feedback was not sent: the message must be at least 10 characters long.', 'optimizr')],
        'limit'  => ['warning', __('Your feedback was not sent: too many messages in the last hour. Try again later.', 'optimizr')],
        /* translators: %s: email address that receives the feedback */
        'failed' => ['error', sprintf(__('Your feedback could not be sent: this site cannot send emails. Check its email settings, or write to %s.', 'optimizr'), haptic_feedback_recipient())],
    ];
    if (!isset($messages[$result])) {
        return;
    }
    printf('<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr($messages[$result][0]), esc_html($messages[$result][1]));
});
