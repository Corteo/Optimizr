<?php

/*
 * Test sans WordPress : les variables des motifs SEO et la balise « robots » des contenus masqués
 * (functions/seo/seo-output.php).
 *
 * Un motif comme « {titre_page} - {nom_site} » donne le titre et la description d'une page pour Google.
 * Ce que le test protège :
 * - chaque variable est remplacée par sa valeur, dans les deux écritures (française d'origine, anglaise) ;
 * - la date de publication suit le format de date du site, et non un format imposé ;
 * - un texte entre accolades qui n'est pas une variable est laissé tel quel ;
 * - un contenu masqué de Google reçoit « noindex, follow » : il sort des résultats, ses liens restent suivis ;
 *   le filtre haptic_seo_noindex_nofollow rétablit « noindex, nofollow » ;
 * - un contenu visible garde la balise de WordPress.
 *
 * Usage : php tests/seo-variables.php   (lancé par bin/run-tests.sh et par l'intégration continue)
 */

define('ABSPATH', __DIR__ . '/');

/* ---------- Doublures de WordPress ---------- */

$GLOBALS['test_noindex'] = [];        // Identifiants des contenus masqués
$GLOBALS['test_queried'] = 7;         // Contenu affiché
$GLOBALS['test_nofollow'] = null;     // Réponse du filtre haptic_seo_noindex_nofollow (null : pas de filtre)
$GLOBALS['test_date_format'] = null;  // Format demandé à get_the_date()

function add_action($hook, $callback, $priority = 10, $args = 1)
{
}

function add_filter($hook, $callback, $priority = 10, $args = 1)
{
}

function apply_filters($hook, $value)
{
    return $hook === 'haptic_seo_noindex_nofollow' && $GLOBALS['test_nofollow'] !== null ? $GLOBALS['test_nofollow'] : $value;
}

function __($text, $domain = null)
{
    return $text;
}

function get_post($post_id)
{
    return (object) ['ID' => (int) $post_id, 'post_author' => 3];
}

function get_current_blog_id()
{
    return 1;
}

function get_the_title($post_id)
{
    return 'Nos services';
}

function get_bloginfo($field)
{
    return $field === 'name' ? 'Atelier Durand' : 'Menuiserie à Limoges';
}

function get_the_category($post_id)
{
    return [(object) ['name' => 'Conseils'], (object) ['name' => 'Bois']];
}

function wp_list_pluck($list, $field)
{
    return array_map(function ($item) use ($field) {
        return $item->$field;
    }, $list);
}

function get_the_excerpt($post_id)
{
    return 'Un r&eacute;sum&eacute; de la page.';
}

function get_the_author_meta($field, $user_id)
{
    return 'Claire Durand';
}

function get_post_type($post_id)
{
    return 'page';
}

function get_post_type_object($type)
{
    return (object) ['labels' => (object) ['singular_name' => 'Page']];
}

/** Comme WordPress : un format vide donne le format de date du site (ici « j F Y »). */
function get_the_date($format, $post_id)
{
    $GLOBALS['test_date_format'] = $format;
    return $format === '' ? '1 décembre 2026' : '01/12/2026';
}

function wp_strip_all_tags($text)
{
    return trim(strip_tags((string) $text));
}

function is_singular()
{
    return $GLOBALS['test_queried'] > 0;
}

function is_home()
{
    return false;
}

function is_front_page()
{
    return false;
}

function get_queried_object_id()
{
    return $GLOBALS['test_queried'];
}

function get_post_meta($post_id, $key, $single = false)
{
    return $key === '_haptic_noindex' && in_array((int) $post_id, $GLOBALS['test_noindex'], true) ? '1' : '';
}

require dirname(__DIR__) . '/functions/seo/seo-output.php';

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

/* ---------- Variables, écriture d'origine ---------- */

test_same('Nos services - Atelier Durand', haptic_generate_seo_content('{titre_page} - {nom_site}', 7), 'motif par défaut du titre');
test_same('Un résumé de la page. - Atelier Durand', haptic_generate_seo_content('{resume} - {nom_site}', 7), 'motif par défaut de la description');
test_same('Menuiserie à Limoges | Conseils, Bois | Claire Durand | Page', haptic_generate_seo_content('{slogan} | {categorie} | {auteur} | {type_contenu}', 7), 'slogan, catégories, auteur, type de contenu');

/* ---------- Écriture anglaise : même résultat ---------- */

test_same('Nos services - Atelier Durand', haptic_generate_seo_content('{page_title} - {site_name}', 7), 'écriture anglaise : titre et nom du site');
test_same('Un résumé de la page. - Atelier Durand', haptic_generate_seo_content('{excerpt} - {site_name}', 7), 'écriture anglaise : résumé');
test_same('Menuiserie à Limoges | Conseils, Bois | Claire Durand | Page', haptic_generate_seo_content('{tagline} | {category} | {author} | {content_type}', 7), 'écriture anglaise : slogan, catégories, auteur, type');
test_same('Nos services - Atelier Durand', haptic_generate_seo_content('{page_title} - {nom_site}', 7), 'les deux écritures dans le même motif');
test_same(array_values(haptic_seo_variable_aliases()), haptic_seo_variable_codes(), 'chaque variable a son écriture anglaise');

$values = haptic_seo_variables(7);
test_same([$values['{titre_page}'], $values['{date_publication}']], [$values['{page_title}'], $values['{publication_date}']], 'aperçu de l\'onglet SEO : mêmes valeurs dans les deux écritures');

/* ---------- Date de publication : format du site ---------- */

test_same('Publié le 1 décembre 2026', haptic_generate_seo_content('Publié le {date_publication}', 7), 'date de publication au format du site');
test_same('', $GLOBALS['test_date_format'], 'aucun format imposé à WordPress');
test_same('Publié le 1 décembre 2026', haptic_generate_seo_content('Publié le {publication_date}', 7), 'écriture anglaise : date de publication');

/* ---------- Ce qui n'est pas une variable ---------- */

test_same('Texte simple', haptic_generate_seo_content('Texte simple', 7), 'motif sans variable');
test_same('{inconnue} Nos services', haptic_generate_seo_content('{inconnue} {titre_page}', 7), 'accolades qui ne sont pas une variable : laissées');
test_same('{Page_Title}', haptic_generate_seo_content('{Page_Title}', 7), 'majuscules : pas une variable');
test_same('Nos services', haptic_generate_seo_content(' - {titre_page} | ', 7), 'séparateurs en trop retirés aux extrémités');

/* ---------- Balise robots des contenus masqués ---------- */

$wordpress = ['max-image-preview' => 'large', 'follow' => true];

test_same($wordpress, haptic_seo_noindex_robots($wordpress), 'contenu visible : balise de WordPress inchangée');

$GLOBALS['test_noindex'] = [7];
test_same(['noindex' => true, 'follow' => true], haptic_seo_noindex_robots($wordpress), 'contenu masqué : noindex, follow');
test_same(['noindex' => true, 'follow' => true], haptic_seo_noindex_robots(['nofollow' => true]), 'contenu masqué : un nofollow venu d\'ailleurs est retiré');
test_same(['noindex' => true, 'follow' => true], haptic_seo_noindex_robots([]), 'contenu masqué, balise vide au départ');

$GLOBALS['test_nofollow'] = true;
test_same(['noindex' => true, 'nofollow' => true], haptic_seo_noindex_robots($wordpress), 'filtre haptic_seo_noindex_nofollow : noindex, nofollow comme avant');
$GLOBALS['test_nofollow'] = null;

$GLOBALS['test_queried'] = 8;
test_same($wordpress, haptic_seo_noindex_robots($wordpress), 'autre contenu, visible : inchangé');
$GLOBALS['test_queried'] = 0;
test_same($wordpress, haptic_seo_noindex_robots($wordpress), 'page qui n\'est pas un contenu (archive, recherche) : inchangée');

if ($GLOBALS['test_failed'] > 0) {
    echo $GLOBALS['test_failed'] . ' vérification(s) en échec sur ' . $GLOBALS['test_count'] . ".\n";
    exit(1);
}
echo 'seo-variables : ' . $GLOBALS['test_count'] . " vérifications réussies.\n";
