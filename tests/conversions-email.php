<?php

/*
 * Test sans WordPress : l'adresse e-mail de l'acheteur dans la page de confirmation de commande
 * (functions/conversions.php, haptic_conversions_email_wanted()).
 *
 * Cette adresse sert aux « conversions améliorées » d'Optimizr Pro. C'est une donnée personnelle, et une fois
 * écrite dans la page, tous les scripts de la page peuvent la lire. Ce que le test protège :
 * - sans Optimizr Pro, ou avec les conversions améliorées coupées, l'adresse n'est jamais écrite ;
 * - avec elles, l'adresse n'est écrite que si le visiteur a accepté les données publicitaires dans le bandeau
 *   (service « gcmadsuserdata », noté dans le cookie « tarteaucitron ») ;
 * - un refus, une absence de réponse ou un cookie trafiqué ne suffisent pas ;
 * - une extension peut demander ou interdire l'adresse par le filtre haptic_conversions_purchase_email, sans
 *   jamais se passer de l'accord du visiteur.
 *
 * Usage : php tests/conversions-email.php   (lancé par bin/run-tests.sh et par l'intégration continue)
 */

define('ABSPATH', __DIR__ . '/');

/* ---------- Doublures de WordPress et d'Optimizr Pro ---------- */

// Réglage « Conversions améliorées » d'Optimizr Pro, et réponse imposée par une extension (null : aucune)
$GLOBALS['test_enhanced'] = false;
$GLOBALS['test_filter'] = null;

function add_action($hook, $callback, $priority = 10, $args = 1)
{
}

function add_filter($hook, $callback, $priority = 10, $args = 1)
{
}

function apply_filters($hook, $value)
{
    return $hook === 'haptic_conversions_purchase_email' && $GLOBALS['test_filter'] !== null ? $GLOBALS['test_filter'] : $value;
}

function wp_unslash($value)
{
    return is_string($value) ? stripslashes($value) : $value;
}

function sanitize_text_field($value)
{
    // Comme WordPress : un tableau ou un objet donne une chaîne vide
    return is_scalar($value) ? trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $value))) : '';
}

/** Réglages du suivi des campagnes d'Optimizr Pro (functions/campaigns.php du plugin Pro). */
function haptic_pro_campaigns_settings()
{
    return ['ads_labels' => [], 'enhanced' => $GLOBALS['test_enhanced'], 'meta_verification' => ''];
}

require dirname(__DIR__) . '/functions/conversions.php';

/* ---------- Outils du test ---------- */

$GLOBALS['test_failed'] = 0;
$GLOBALS['test_count'] = 0;

function test_same($expected, $actual, $label)
{
    $GLOBALS['test_count']++;
    if ($expected === $actual) {
        return;
    }
    $GLOBALS['test_failed']++;
    echo 'ÉCHEC : ' . $label . ' (attendu ' . var_export($expected, true) . ', obtenu ' . var_export($actual, true) . ")\n";
}

/**
 * L'adresse est-elle écrite dans la page ?
 *
 * @param bool        $enhanced Conversions améliorées activées dans Optimizr Pro.
 * @param string|null $cookie   Cookie du bandeau, null si le visiteur n'a pas répondu.
 * @param bool|null   $filter   Réponse imposée par une extension, null si aucune.
 */
function test_wanted($enhanced, $cookie, $filter = null)
{
    $GLOBALS['test_enhanced'] = $enhanced;
    $GLOBALS['test_filter'] = $filter;
    $_COOKIE = $cookie === null ? [] : ['tarteaucitron' => $cookie];
    return haptic_conversions_email_wanted();
}

$accepted = '!gcmadstorage=true!gcmadsuserdata=true!gtag=true';
$refused = '!gcmadstorage=false!gcmadsuserdata=false!gtag=false';

/* ---------- Conversions améliorées et accord du visiteur ---------- */

test_same(true, test_wanted(true, $accepted), 'conversions améliorées et accord : adresse écrite');
test_same(true, test_wanted(true, '!gtag=true!gcmadsuserdata=true'), 'accord noté en dernier dans le cookie');
test_same(false, test_wanted(false, $accepted), 'conversions améliorées coupées : rien, même avec l\'accord');
test_same(false, test_wanted(true, $refused), 'refus du visiteur : rien');
test_same(false, test_wanted(true, null), 'visiteur qui n\'a pas répondu au bandeau : rien');
test_same(false, test_wanted(true, ''), 'cookie vide : rien');
test_same(false, test_wanted(true, '!gcmadstorage=true!gtag=true'), 'publicité acceptée mais pas les données publicitaires : rien');
test_same(false, test_wanted(true, '!gcmadsuserdata=wait'), 'réponse en attente : rien');

// Le nom du service doit être exact : pas un autre service au nom proche, pas une valeur qui commence par « true »
test_same(false, test_wanted(true, '!xgcmadsuserdata=true'), 'autre service au nom proche : rien');
test_same(false, test_wanted(true, 'gcmadsuserdata=true'), 'cookie sans le séparateur du bandeau : rien');
test_same(false, test_wanted(true, '!gcmadsuserdata=truefaux'), 'valeur qui commence par « true » : rien');
test_same(false, test_wanted(true, ['!gcmadsuserdata=true']), 'cookie envoyé sous forme de tableau : rien');

/* ---------- Filtre haptic_conversions_purchase_email ---------- */

test_same(true, test_wanted(false, $accepted, true), 'une extension demande l\'adresse, visiteur d\'accord : écrite');
test_same(false, test_wanted(false, $refused, true), 'une extension demande l\'adresse, visiteur pas d\'accord : rien');
test_same(false, test_wanted(true, $accepted, false), 'une extension interdit l\'adresse : rien');

if ($GLOBALS['test_failed'] > 0) {
    echo $GLOBALS['test_failed'] . ' vérification(s) en échec sur ' . $GLOBALS['test_count'] . ".\n";
    exit(1);
}
echo 'conversions-email : ' . $GLOBALS['test_count'] . " vérifications réussies.\n";
