<?php

/*
 * Test sans WordPress : les codes de la double authentification (functions/security-2fa.php).
 *
 * Après le mot de passe, le compte saisit un code : celui de son application (TOTP, RFC 6238), un code reçu par
 * email ou un code de secours. Ce que le test protège :
 * - les codes de l'application sont ceux de la norme (valeurs de référence de la RFC 6238) : sinon aucune
 *   application ne donnerait le bon code ;
 * - un code n'est accepté que pendant son intervalle de 30 secondes, le précédent et le suivant ;
 * - un code déjà utilisé n'est pas accepté une seconde fois (code intercepté puis rejoué) ;
 * - un code de secours ne sert qu'une fois, et seule son empreinte est enregistrée ;
 * - un code reçu par email est lié au compte ;
 * - les limites : 5 codes faux en 15 minutes, 10 emails par heure.
 *
 * Usage : php tests/security-2fa.php   (lancé par bin/run-tests.sh et par l'intégration continue)
 */

define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);

/* ---------- Doublures de WordPress et d'Optimizr ---------- */

$GLOBALS['test_meta'] = [];
$GLOBALS['test_sec'] = ['two_factor' => 1];

class WP_User
{
    public $ID = 0;
    public $roles = [];

    public function __construct($id, array $roles = [])
    {
        $this->ID = $id;
        $this->roles = $roles;
    }
}

class WP_Error
{
}

function add_action($hook, $callback, $priority = 10, $args = 1)
{
}

function add_filter($hook, $callback, $priority = 10, $args = 1)
{
}

/** Réglage de l'onglet Sécurité (functions/security.php). */
function haptic_sec_option($key, $default = null)
{
    return array_key_exists($key, $GLOBALS['test_sec']) ? $GLOBALS['test_sec'][$key] : $default;
}

function get_user_meta($user_id, $key, $single = false)
{
    return $GLOBALS['test_meta'][$user_id][$key] ?? '';
}

function update_user_meta($user_id, $key, $value)
{
    $GLOBALS['test_meta'][$user_id][$key] = $value;
    return true;
}

function delete_user_meta($user_id, $key)
{
    unset($GLOBALS['test_meta'][$user_id][$key]);
    return true;
}

/** Les comptes 1 et 2 existent ; le compte 2 est administrateur. */
function get_userdata($user_id)
{
    return in_array((int) $user_id, [1, 2], true) ? new WP_User((int) $user_id, (int) $user_id === 2 ? ['administrator'] : ['editor']) : false;
}

function wp_hash_password($password)
{
    return 'empreinte:' . hash('sha256', 'sel' . $password);
}

function wp_check_password($password, $hash)
{
    return hash_equals($hash, wp_hash_password($password));
}

function wp_salt($scheme = 'auth')
{
    return 'sel-du-site-d-essai';
}

require dirname(__DIR__) . '/functions/security-2fa.php';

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

/** Intervalle de 30 secondes en cours. */
function test_step()
{
    return (int) floor(time() / HAPTIC_2FA_PERIOD);
}

/**
 * Lance des vérifications qui dépendent de l'heure, et les relance si l'intervalle de 30 secondes a changé en
 * cours de route (le résultat ne serait plus celui attendu).
 *
 * @param callable $run Reçoit l'intervalle en cours, rend les valeurs obtenues.
 */
function test_in_step(callable $run)
{
    do {
        $step = test_step();
        $result = $run($step);
    } while (test_step() !== $step);
    return $result;
}

/* ---------- Clé secrète en base32 ---------- */

foreach (['f' => 'MY', 'fo' => 'MZXQ', 'foo' => 'MZXW6', 'foob' => 'MZXW6YQ', 'fooba' => 'MZXW6YTB', 'foobar' => 'MZXW6YTBOI'] as $binary => $text) {
    test_same($text, haptic_2fa_base32_encode($binary), 'base32 de « ' . $binary . ' » (RFC 4648)');
    test_same($binary, haptic_2fa_base32_decode($text), 'lecture du base32 « ' . $text . ' »');
}
test_same('foobar', haptic_2fa_base32_decode('mzxw 6ytb-oi=='), 'clé saisie en minuscules, avec espaces, tirets et « = »');
$secret = haptic_2fa_generate_secret();
test_same([32, 20, 1], [strlen($secret), strlen(haptic_2fa_base32_decode($secret)), preg_match('/^[A-Z2-7]+$/', $secret)], 'nouvelle clé : 160 bits, en base32');
test_same(false, $secret === haptic_2fa_generate_secret(), 'deux clés différentes');

/* ---------- Codes de l'application : valeurs de référence de la RFC 6238 ---------- */

// Clé de la norme : « 12345678901234567890 ». Codes à 8 chiffres de la norme, dont on garde les 6 derniers.
$rfc = haptic_2fa_base32_encode('12345678901234567890');
foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $time => $code) {
    test_same($code, haptic_2fa_totp($rfc, (int) floor($time / 30)), 'code de la norme à l\'instant ' . $time);
}

/* ---------- Code accepté ou refusé ---------- */

$result = test_in_step(function ($step) use ($secret) {
    $code = haptic_2fa_totp($secret, $step);
    return [
        haptic_2fa_check_totp($secret, $code) === $step,
        haptic_2fa_check_totp($secret, substr($code, 0, 3) . ' ' . substr($code, 3)) === $step,
        haptic_2fa_check_totp($secret, haptic_2fa_totp($secret, $step - 1)) === $step - 1,
        haptic_2fa_check_totp($secret, haptic_2fa_totp($secret, $step + 1)) === $step + 1,
        haptic_2fa_check_totp($secret, haptic_2fa_totp($secret, $step - 2)),
        haptic_2fa_check_totp($secret, haptic_2fa_totp($secret, $step + 2)),
        haptic_2fa_check_totp($secret, $code, $step),
        haptic_2fa_check_totp($secret, haptic_2fa_totp($secret, $step - 1), $step),
        haptic_2fa_check_totp($secret, haptic_2fa_totp($secret, $step + 1), $step) === $step + 1,
        haptic_2fa_check_totp(haptic_2fa_generate_secret(), $code),
    ];
});
foreach ([
    [true, 'code de l\'intervalle en cours accepté'],
    [true, 'code saisi avec un espace accepté'],
    [true, 'code de l\'intervalle précédent accepté (horloge en retard)'],
    [true, 'code de l\'intervalle suivant accepté (horloge en avance)'],
    [false, 'code vieux de deux intervalles refusé'],
    [false, 'code en avance de deux intervalles refusé'],
    [false, 'code déjà utilisé refusé'],
    [false, 'code plus ancien que le dernier utilisé refusé'],
    [true, 'code suivant accepté après une utilisation'],
    [false, 'code d\'une autre clé refusé'],
] as $i => $case) {
    test_same($case[0], $result[$i], $case[1]);
}
foreach (['', '12345', '1234567', 'abcdef', '12345a'] as $code) {
    test_same(false, haptic_2fa_check_totp($secret, $code), 'code mal formé refusé : « ' . $code . ' »');
}

/* ---------- Code saisi par un compte : application ---------- */

test_same(false, haptic_2fa_verify_code(1, '123456'), 'compte sans double authentification');

update_user_meta(1, 'haptic_2fa', ['secret' => $secret]);
$result = test_in_step(function ($step) use ($secret) {
    $GLOBALS['test_meta'][1]['haptic_2fa'] = ['secret' => $secret];
    $code = haptic_2fa_totp($secret, $step);
    return [haptic_2fa_verify_code(1, $code), $GLOBALS['test_meta'][1]['haptic_2fa']['last_step'] ?? null, haptic_2fa_verify_code(1, $code), $step];
});
test_same(['totp', $result[3], false], array_slice($result, 0, 3), 'code de l\'application accepté une fois, puis refusé');
test_same(false, haptic_2fa_verify_code(1, '000000', haptic_2fa_email_hash(1, '000000')), 'compte avec application : un code par email ne vaut rien');

// Codes de secours
$codes = haptic_2fa_new_backup_codes(1);
$stored = $GLOBALS['test_meta'][1]['haptic_2fa']['backup'];
test_same([10, 10, 10], [count($codes), count(array_unique($codes)), count($stored)], 'dix codes de secours différents');
test_same(1, preg_match('/^\d{5}-\d{5}$/', $codes[0]), 'code de secours : dix chiffres en deux groupes');
test_same([], array_intersect($stored, array_merge($codes, array_map(function ($code) {
    return str_replace('-', '', $code);
}, $codes))), 'les codes de secours ne sont pas enregistrés en clair');
test_same('backup', haptic_2fa_verify_code(1, $codes[3]), 'code de secours accepté');
test_same(9, count($GLOBALS['test_meta'][1]['haptic_2fa']['backup']), 'code de secours utilisé retiré');
test_same(false, haptic_2fa_verify_code(1, $codes[3]), 'code de secours refusé la seconde fois');
test_same('backup', haptic_2fa_verify_code(1, str_replace('-', ' ', $codes[4])), 'code de secours saisi avec un espace');
test_same(false, haptic_2fa_verify_code(1, '00000-00000'), 'code de secours inconnu refusé');
test_same([], haptic_2fa_new_backup_codes(2), 'pas de codes de secours sans double authentification');

/* ---------- Code saisi par un compte : email ---------- */

update_user_meta(2, 'haptic_2fa', ['method' => 'email', 'email' => 'alexandre@exemple.fr']);
$hash = haptic_2fa_email_hash(2, '123456');
test_same(false, strpos($hash, '123456'), 'le code envoyé par email n\'est pas enregistré en clair');
test_same('email', haptic_2fa_verify_code(2, '123456', $hash), 'code reçu par email accepté');
test_same('email', haptic_2fa_verify_code(2, '123 456', $hash), 'code reçu par email saisi avec un espace');
test_same(false, haptic_2fa_verify_code(2, '123457', $hash), 'autre code refusé');
test_same(false, haptic_2fa_verify_code(2, '123456', ''), 'aucun code envoyé : refusé');
test_same(false, haptic_2fa_verify_code(2, '123456', haptic_2fa_email_hash(1, '123456')), 'code envoyé à un autre compte refusé');
test_same(false, haptic_2fa_verify_code(2, '', hash_hmac('sha256', '2|', wp_salt('auth'))), 'code vide refusé, même avec son empreinte');

// Le réglage ne permet plus le code par email : le compte doit choisir une autre méthode
$GLOBALS['test_sec']['two_factor_email'] = 0;
test_same([null, false], [haptic_2fa_config(2), haptic_2fa_verify_code(2, '123456', $hash)], 'code par email désactivé dans les réglages');
$GLOBALS['test_sec'] = ['two_factor' => 1, 'two_factor_app_required' => 1, 'two_factor_roles' => ['administrator']];
test_same(null, haptic_2fa_config(2), 'application exigée pour ce rôle : le code par email ne suffit plus');
test_same(true, haptic_2fa_setup_required(get_userdata(2)), 'le compte doit mettre en place une application');
$GLOBALS['test_sec'] = ['two_factor' => 1];
test_same(false, haptic_2fa_config(2) === null, 'réglages par défaut : code par email permis');

test_same('a•••@exemple.fr', haptic_2fa_mask_email('alexandre@exemple.fr'), 'adresse masquée à l\'écran');

/* ---------- Limites ---------- */

for ($i = 0; $i < HAPTIC_2FA_MAX_ATTEMPTS - 1; $i++) {
    haptic_2fa_add_fail(1);
}
test_same(false, haptic_2fa_too_many_fails(1), 'quatre codes faux : encore un essai');
haptic_2fa_add_fail(1);
test_same(true, haptic_2fa_too_many_fails(1), 'cinq codes faux : compte bloqué');
test_same(false, haptic_2fa_too_many_fails(2), 'le blocage ne touche pas un autre compte');
$GLOBALS['test_meta'][1]['haptic_2fa_fails']['until'] = time() - 1;
test_same(false, haptic_2fa_too_many_fails(1), 'quinze minutes plus tard : débloqué');
haptic_2fa_add_fail(1);
test_same(1, $GLOBALS['test_meta'][1]['haptic_2fa_fails']['count'], 'le compte des codes faux repart de zéro');

$sent = 0;
for ($i = 0; $i < HAPTIC_2FA_EMAIL_HOURLY + 2; $i++) {
    $sent += haptic_2fa_mail_quota(1) ? 1 : 0;
}
test_same(HAPTIC_2FA_EMAIL_HOURLY, $sent, 'dix emails par heure au plus');
$GLOBALS['test_meta'][1]['haptic_2fa_mails'] = array_fill(0, HAPTIC_2FA_EMAIL_HOURLY, time() - HOUR_IN_SECONDS - 1);
test_same(true, haptic_2fa_mail_quota(1), 'les emails de plus d\'une heure ne comptent plus');

// Désactivation : plus rien n'est gardé
haptic_2fa_disable(1);
test_same([false, null], [isset($GLOBALS['test_meta'][1]['haptic_2fa']), haptic_2fa_config(1)], 'double authentification désactivée');

if ($GLOBALS['test_failed'] > 0) {
    echo $GLOBALS['test_failed'] . ' vérification(s) en échec sur ' . $GLOBALS['test_count'] . ".\n";
    exit(1);
}
echo 'security-2fa : ' . $GLOBALS['test_count'] . " vérifications réussies.\n";
