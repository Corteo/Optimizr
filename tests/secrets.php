<?php

/*
 * Test sans WordPress : les clés d'API chiffrées en base (functions/secrets.php).
 *
 * Une clé d'API est chiffrée avant d'être enregistrée dans la table des options, et rendue en clair par get_option().
 * Ce que le test protège :
 * - en base, la clé n'est jamais en clair, que le réglage soit créé ou modifié ;
 * - le reste du code relit exactement la clé saisie ;
 * - la fonction de nettoyage du réglage voit toujours la vraie clé, jamais le texte chiffré ;
 * - une clé inchangée ne provoque aucune écriture, une clé vidée est bien effacée ;
 * - les clés enregistrées en clair par une version précédente sont chiffrées une fois, sans être modifiées ;
 * - si les clés de sécurité de wp-config.php changent, la clé n'est plus lisible : elle vaut '', sans erreur ;
 * - les réglages qui ne sont pas des clés ne sont pas touchés.
 *
 * Le test reproduit le parcours de WordPress : update_option() nettoie la valeur, compare avec l'ancienne, puis
 * écrit ; pour un réglage qui n'existe pas encore, add_option() la nettoie une seconde fois.
 *
 * Usage : php tests/secrets.php   (lancé par bin/run-tests.sh et par l'intégration continue)
 */

define('ABSPATH', __DIR__ . '/');

if (!function_exists('openssl_encrypt')) {
    echo "secrets : OpenSSL absent de ce PHP, test ignoré.\n";
    exit(0);
}

/* ---------- Doublures de WordPress : filtres et options ---------- */

$GLOBALS['test_filters'] = [];
$GLOBALS['test_db'] = [];        // Table des options : nom => valeur enregistrée
$GLOBALS['test_writes'] = 0;     // Nombre d'écritures en base
$GLOBALS['test_salt'] = 'sel-de-test-1';
$GLOBALS['test_seen'] = [];      // Valeurs reçues par la fonction de nettoyage du réglage

function add_filter($hook, $callback, $priority = 10, $args = 1)
{
    $GLOBALS['test_filters'][$hook][$priority][] = [$callback, $args];
}

function add_action($hook, $callback, $priority = 10, $args = 1)
{
    add_filter($hook, $callback, $priority, $args);
}

function apply_filters($hook, $value, ...$more)
{
    $callbacks = $GLOBALS['test_filters'][$hook] ?? [];
    ksort($callbacks);
    foreach ($callbacks as $group) {
        foreach ($group as $entry) {
            $value = call_user_func_array($entry[0], array_slice(array_merge([$value], $more), 0, $entry[1]));
        }
    }
    return $value;
}

function wp_salt($scheme = 'auth')
{
    return $GLOBALS['test_salt'];
}

function sanitize_text_field($value)
{
    return is_scalar($value) ? trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $value))) : '';
}

function get_option($option, $default = false)
{
    if (!array_key_exists($option, $GLOBALS['test_db'])) {
        return $default;
    }
    return apply_filters('option_' . $option, $GLOBALS['test_db'][$option], $option);
}

function sanitize_option($option, $value)
{
    return apply_filters('sanitize_option_' . $option, $value, $option, $value);
}

/** Comme WordPress : nettoyage, puis écriture. */
function add_option($option, $value)
{
    $GLOBALS['test_db'][$option] = sanitize_option($option, $value);
    $GLOBALS['test_writes']++;
    return true;
}

/** Comme WordPress : nettoyage, comparaison avec l'ancienne valeur, puis écriture (add_option() si le réglage n'existe pas). */
function update_option($option, $value)
{
    $value = sanitize_option($option, $value);
    $old = get_option($option);
    if ($value === $old) {
        return false;
    }
    if (!array_key_exists($option, $GLOBALS['test_db'])) {
        return add_option($option, $value);
    }
    $GLOBALS['test_db'][$option] = $value;
    $GLOBALS['test_writes']++;
    return true;
}

require dirname(__DIR__) . '/functions/secrets.php';

/* ---------- Mise en place : une extension déclare sa clé, les réglages ont leur fonction de nettoyage ---------- */

add_filter('haptic_secret_options', function ($options) {
    $options[] = 'haptic_essai_api_key';
    $options[] = '';   // entrée invalide, ignorée
    return $options;
});

// Fonction de nettoyage d'un réglage, comme celle de la clé PageSpeed : elle retire tout caractère inattendu.
// Elle abîmerait un texte chiffré : elle ne doit jamais en recevoir.
foreach (['haptic_audit_api_key', 'haptic_essai_api_key'] as $option) {
    add_filter('sanitize_option_' . $option, function ($value) {
        $GLOBALS['test_seen'][] = $value;
        return preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $value);
    });
}

// plugins_loaded : les filtres de lecture et d'écriture sont posés
apply_filters('plugins_loaded', null);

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

/** La valeur en base est-elle chiffrée (et ne contient-elle pas la clé) ? */
function test_hidden($option, $key)
{
    $stored = $GLOBALS['test_db'][$option] ?? null;
    return is_string($stored) && strpos($stored, HAPTIC_SECRET_PREFIX) === 0 && strpos($stored, $key) === false;
}

/* ---------- Liste des réglages chiffrés ---------- */

test_same(['haptic_audit_api_key', 'haptic_essai_api_key'], haptic_secret_options(), 'liste : la clé PageSpeed et celle déclarée par une extension');

/* ---------- Chiffrer et déchiffrer ---------- */

$key = 'AIzaSyD-Exemple_123';
$encrypted = haptic_secret_encrypt($key);
test_same(true, haptic_secret_is_encrypted($encrypted), 'un texte chiffré se reconnaît à son début');
test_same(false, strpos($encrypted, $key) !== false, 'le texte chiffré ne contient pas la clé');
test_same($key, haptic_secret_decrypt($encrypted), 'déchiffré : la clé d\'origine');
test_same(false, $encrypted === haptic_secret_encrypt($key), 'deux chiffrements de la même clé donnent deux textes différents');
test_same($encrypted, sanitize_text_field($encrypted), 'le texte chiffré résiste au nettoyage de texte de WordPress');
test_same(null, haptic_secret_decrypt($key), 'une clé en clair n\'est pas « déchiffrée »');
test_same(null, haptic_secret_decrypt(HAPTIC_SECRET_PREFIX . 'pas-du-base64-!'), 'texte chiffré abîmé : null');
test_same(null, haptic_secret_decrypt(HAPTIC_SECRET_PREFIX . base64_encode('trop court')), 'texte chiffré trop court : null');
test_same(null, haptic_secret_decrypt(substr($encrypted, 0, -4) . 'AAAA'), 'texte chiffré modifié : null');

/* ---------- Première saisie (le réglage n'existe pas encore) ---------- */

test_same(true, update_option('haptic_audit_api_key', $key), 'première saisie : enregistrée');
test_same(true, test_hidden('haptic_audit_api_key', $key), 'première saisie : chiffrée en base');
test_same($key, get_option('haptic_audit_api_key'), 'première saisie : relue en clair');
test_same(1, $GLOBALS['test_writes'], 'première saisie : une écriture');
test_same([$key, $key], $GLOBALS['test_seen'], 'première saisie : la fonction de nettoyage a vu la clé, pas le texte chiffré');

/* ---------- Clé inchangée, modifiée, vidée ---------- */

$before = $GLOBALS['test_db']['haptic_audit_api_key'];
test_same(false, update_option('haptic_audit_api_key', $key), 'clé inchangée : rien à enregistrer');
test_same([1, $before], [$GLOBALS['test_writes'], $GLOBALS['test_db']['haptic_audit_api_key']], 'clé inchangée : aucune écriture');

$key2 = 'AIzaSyD-Nouvelle_456';
test_same(true, update_option('haptic_audit_api_key', $key2), 'clé modifiée : enregistrée');
test_same([true, $key2], [test_hidden('haptic_audit_api_key', $key2), get_option('haptic_audit_api_key')], 'clé modifiée : chiffrée en base, relue en clair');

test_same(true, update_option('haptic_audit_api_key', 'AIza Sy<b>D</b>!'), 'clé avec des caractères en trop : enregistrée');
test_same('AIzaSyD', get_option('haptic_audit_api_key'), 'clé avec des caractères en trop : nettoyée comme avant');

test_same(true, update_option('haptic_audit_api_key', ''), 'clé vidée : enregistrée');
test_same('', $GLOBALS['test_db']['haptic_audit_api_key'], 'clé vidée : vide en base');
test_same('', get_option('haptic_audit_api_key'), 'clé vidée : vide à la lecture');

// Valeur déjà chiffrée donnée à update_option() : remise en clair avant le nettoyage, chiffrée une seule fois
update_option('haptic_essai_api_key', haptic_secret_encrypt('cle-essai'));
test_same([true, 'cle-essai'], [test_hidden('haptic_essai_api_key', 'cle-essai'), get_option('haptic_essai_api_key')], 'valeur reçue déjà chiffrée : enregistrée une fois chiffrée');

/* ---------- Clés enregistrées en clair par une version précédente ---------- */

$GLOBALS['test_db'] = ['haptic_audit_api_key' => 'ancienne-cle_1', 'haptic_essai_api_key' => '', 'haptic_autre_reglage' => 'valeur'];
$GLOBALS['test_writes'] = 0;
test_same('ancienne-cle_1', get_option('haptic_audit_api_key'), 'ancienne clé en clair : lue telle quelle');
haptic_secret_migrate();
test_same([true, 'ancienne-cle_1'], [test_hidden('haptic_audit_api_key', 'ancienne-cle_1'), get_option('haptic_audit_api_key')], 'ancienne clé : chiffrée en base, inchangée à la lecture');
test_same('', $GLOBALS['test_db']['haptic_essai_api_key'], 'clé vide : laissée vide');
test_same('valeur', $GLOBALS['test_db']['haptic_autre_reglage'], 'un réglage qui n\'est pas une clé n\'est pas touché');
test_same(2, $GLOBALS['test_writes'], 'migration : la clé et le témoin, rien d\'autre');
haptic_secret_migrate();
test_same(2, $GLOBALS['test_writes'], 'migration déjà faite : aucune écriture');

// Clé gardée par un champ laissé vide alors qu'elle était encore en clair : chiffrée à cet enregistrement
$GLOBALS['test_db']['haptic_essai_api_key'] = 'cle-en-clair';
test_same(true, update_option('haptic_essai_api_key', get_option('haptic_essai_api_key')), 'clé en clair réenregistrée telle quelle : écrite');
test_same([true, 'cle-en-clair'], [test_hidden('haptic_essai_api_key', 'cle-en-clair'), get_option('haptic_essai_api_key')], 'clé en clair réenregistrée : chiffrée');

/* ---------- Clés de sécurité de wp-config.php changées ---------- */

$GLOBALS['test_salt'] = 'sel-de-test-2';
test_same('', get_option('haptic_audit_api_key'), 'clés de sécurité changées : la clé n\'est plus lisible, elle vaut une chaîne vide');
test_same('unreadable', haptic_secret_state('haptic_audit_api_key'), 'clés de sécurité changées : état « illisible »');
test_same(true, update_option('haptic_audit_api_key', 'cle-ressaisie'), 'clés de sécurité changées : la clé ressaisie est enregistrée');
test_same([true, 'cle-ressaisie'], [test_hidden('haptic_audit_api_key', 'cle-ressaisie'), get_option('haptic_audit_api_key')], 'clé ressaisie : chiffrée avec les nouvelles clés de sécurité');

/* ---------- Un réglage ordinaire n'est pas concerné ---------- */

update_option('haptic_autre_reglage', 'texte libre');
test_same('texte libre', $GLOBALS['test_db']['haptic_autre_reglage'], 'réglage ordinaire : enregistré en clair');
test_same(true, in_array('haptic_secrets_done', apply_filters('haptic_settings_internal_options', []), true), 'le témoin de migration n\'est ni exporté ni importé');

if ($GLOBALS['test_failed'] > 0) {
    echo $GLOBALS['test_failed'] . ' vérification(s) en échec sur ' . $GLOBALS['test_count'] . ".\n";
    exit(1);
}
echo 'secrets : ' . $GLOBALS['test_count'] . " vérifications réussies.\n";
