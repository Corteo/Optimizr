#!/usr/bin/env node
/*
 * Tarteaucitron tel qu'Optimizr le fournit : ses seuls services utilisés, et les retouches d'Optimizr.
 *
 * 1. Services. Seuls ceux que le module Cookies peut activer sont fournis (functions/cookies.php,
 *    haptic_tarteaucitron_inline_script()). Les autres services de Tarteaucitron (plus de 200, chacun chargeant le
 *    script d'un tiers) ne le sont pas. Le script extrait les définitions demandées de tarteaucitron.services(.min).js
 *    et vérifie que chacune ne crée que son service.
 * 2. Retouches. Optimizr modifie quelques lignes de la librairie (liste RETOUCHES ci-dessous, repère « Optimizr : »
 *    dans les fichiers lisibles). Le script les applique lui-même, aux fichiers lisibles et aux fichiers compacts
 *    (.min.js) : plus rien n'est à reporter à la main. Une retouche déjà appliquée est laissée telle quelle. Si le
 *    passage attendu est introuvable (Tarteaucitron a changé ce code), le script s'arrête et le dit.
 *
 * Mettre Tarteaucitron à jour :
 *   - copier la nouvelle version par-dessus assets/tarteaucitron (les images imgs/facebook_btns sont à garder) ;
 *   - node bin/tarteaucitron-services.js
 *   - même commande pour Optimizr Pro, avec sa liste de services (README d'Optimizr Pro).
 *
 * Usage :
 *   node bin/tarteaucitron-services.js [dossier source]
 *     → assets/tarteaucitron : tarteaucitron.services(.min).js réduits et retouchés, tarteaucitron(.min).js retouchés.
 *       Sans dossier source, assets/tarteaucitron lui-même.
 *   node bin/tarteaucitron-services.js --check [dossier source]
 *     → n'écrit rien : vérifie que les quatre fichiers d'assets/tarteaucitron sont ceux que le script produirait
 *       (services attendus, retouches en place). Lancé par l'intégration continue.
 *   node bin/tarteaucitron-services.js <dossier source> <services,séparés,par,des,virgules> <fichier de sortie, sans .js>
 *     → mêmes définitions pour une autre liste (Optimizr Pro : assets/tarteaucitron/optimizr-pro-services)
 *
 * Le dossier source contient tarteaucitron(.min).js, tarteaucitron.services(.min).js et package.json.
 */
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');

const ASSETS = path.join(__dirname, '..', 'assets', 'tarteaucitron');

// Services du module Cookies : Google Analytics 4, Google Tag Manager, contenus intégrés et Google Consent Mode v2
const CORE_SERVICES = [
    'gtag', 'googletagmanager',
    'facebook', 'maps_noapi', 'twitterwidgetsapi', 'dailymotion', 'youtube', 'youtubeapi',
    'gcmadstorage', 'gcmanalyticsstorage', 'gcmfunctionality', 'gcmpersonalization', 'gcmadsuserdata', 'gcmsecurity',
];

const GCM_SERVICES = ['gcmadstorage', 'gcmanalyticsstorage', 'gcmfunctionality', 'gcmpersonalization', 'gcmadsuserdata', 'gcmsecurity'];

/*
 * Retouches d'Optimizr. Pour chacune : « avant » est le code de Tarteaucitron (expression régulière, trouvée une
 * seule fois), « apres » ce qui le remplace, et « repere » un extrait du code retouché, qui dit qu'elle est déjà en
 * place. Chaque retouche existe en deux écritures : fichier lisible et fichier compact.
 */
const RETOUCHES = {
    // Définition de chaque service gcm* (Google Consent Mode v2)
    services: [
        {
            nom: 'Consent Mode : « denied » envoyé seulement après un vrai refus du visiteur (7.18.1)',
            cles: GCM_SERVICES,
            lisible: {
                avant: /("fallback": function \(\) \{\n {8}"use strict";\n\n)( {8}if \(tarteaucitron\.parameters\.googleConsentMode === true)(\) \{\n)/,
                apres: "$1        // Optimizr : « refusé » seulement après un vrai refus, pas tant que le visiteur n'a pas choisi\n$2 && tarteaucitron.cookie.read().indexOf('!' + this.key + '=false') >= 0$3",
                repere: "googleConsentMode === true && tarteaucitron.cookie.read().indexOf('!' + this.key + '=false') >= 0) {",
            },
            compact: {
                avant: /(fallback:function\(\)\{"use strict";if\(tarteaucitron\.parameters\.googleConsentMode===true)(\)\{)/,
                apres: '$1&&tarteaucitron.cookie.read().indexOf("!"+this.key+"=false")>=0$2',
                repere: 'googleConsentMode===true&&tarteaucitron.cookie.read().indexOf("!"+this.key+"=false")>=0){',
            },
        },
    ],
    // tarteaucitron.js et tarteaucitron.min.js
    librairie: [
        {
            nom: 'Fichiers toujours servis par le plugin : cas particulier de cdn.jsdelivr.net retiré (7.30.0)',
            lisible: {
                avant: /useMinifiedJS = \(\(new URL\(cdn,tarteaucitronPath\)\.host == 'cdn\.jsdelivr\.net'\) \|\| \(tarteaucitronPath\.indexOf\('\.min\.'\) >= 0\) \|\| \(tarteaucitronUseMin !== ''\)\),\n/,
                apres: "useMinifiedJS = ((tarteaucitronPath.indexOf('.min.') >= 0) || (tarteaucitronUseMin !== '')), // Optimizr : fichiers toujours servis par le plugin, sans cas particulier de CDN\n",
                repere: "useMinifiedJS = ((tarteaucitronPath.indexOf('.min.') >= 0) || (tarteaucitronUseMin !== '')), // Optimizr :",
            },
            compact: {
                avant: /useMinifiedJS=new URL\(cdn,tarteaucitronPath\)\.host=="cdn\.jsdelivr\.net"\|\|tarteaucitronPath\.indexOf\("\.min\."\)>=0\|\|tarteaucitronUseMin!==""/,
                apres: 'useMinifiedJS=tarteaucitronPath.indexOf(".min.")>=0||tarteaucitronUseMin!==""',
                repere: 'useMinifiedJS=tarteaucitronPath.indexOf(".min.")>=0||tarteaucitronUseMin!==""',
            },
        },
        {
            nom: 'Version ajoutée à l\'adresse du fichier des services, pour vider le cache du navigateur (7.18.1)',
            lisible: {
                avant: /(pathToServices = cdn \+ 'tarteaucitron\.services' \+ \(useMinifiedJS \? '\.min' : ''\) \+ '\.js'),\n/,
                apres: "$1 + (window.tarteaucitronServicesVersion ? '?ver=' + encodeURIComponent(window.tarteaucitronServicesVersion) : ''), // Optimizr : version pour vider le cache navigateur\n",
                repere: "'.js' + (window.tarteaucitronServicesVersion ? '?ver=' + encodeURIComponent(window.tarteaucitronServicesVersion) : ''),",
            },
            compact: {
                avant: /(cdn\+"tarteaucitron\.services"\+\(useMinifiedJS\?"\.min":""\)\+"\.js"),/,
                apres: '$1+(window.tarteaucitronServicesVersion?"?ver="+encodeURIComponent(window.tarteaucitronServicesVersion):""),',
                repere: '".js"+(window.tarteaucitronServicesVersion?"?ver="+encodeURIComponent(window.tarteaucitronServicesVersion):""),',
            },
        },
        {
            nom: 'Aucun appel à tarteaucitron.io : envoi de statistiques retiré de proPing (7.30.0)',
            lisible: {
                avant: /("proPing": function \(\) \{\n {8}"use strict";\n) {8}if \(tarteaucitron\.uuid !== ''[^\n]*\{\n[\s\S]*?https:\/\/tarteaucitron\.io\/log\/\?[\s\S]*?\n {12}tarteaucitron\.proTemp = '';\n {8}\}\n/,
                apres: "$1        // Optimizr : statistiques de tarteaucitron.io (compte uuid) retirées, aucun appel au site de Tarteaucitron\n        tarteaucitron.proTemp = '';\n",
                repere: "// Optimizr : statistiques de tarteaucitron.io (compte uuid) retirées, aucun appel au site de Tarteaucitron\n        tarteaucitron.proTemp = '';\n",
            },
            compact: {
                avant: /(proPing:function\(\)\{"use strict";)if\(tarteaucitron\.uuid!==""[^}]*?https:\/\/tarteaucitron\.io\/log\/\?.*?(tarteaucitron\.proTemp="")\}(tarteaucitron\.cookie\.number\(\)\})/,
                apres: '$1$2;$3',
                repere: 'proPing:function(){"use strict";tarteaucitron.proTemp="";tarteaucitron.cookie.number()}',
            },
        },
    ],
};

/** Nombre d'occurrences d'un texte. */
function count(text, needle) {
    return text.split(needle).length - 1;
}

/** Applique une retouche à un texte ; la laisse si elle est déjà en place ; s'arrête si le code attendu a changé. */
function retouche(text, patch, minified, where) {
    const form = minified ? patch.compact : patch.lisible;
    const all = new RegExp(form.avant.source, 'g');
    const found = (text.match(all) || []).length;
    const done = count(text, form.repere);
    if (found === 1 && done === 0) {
        const result = text.replace(form.avant, form.apres);
        if (count(result, form.repere) !== 1) {
            throw new Error(`Retouche mal appliquée dans ${where} : ${patch.nom}`);
        }
        return result;
    }
    if (found === 0 && done === 1) {
        return text;
    }
    throw new Error(`Retouche impossible dans ${where} : ${patch.nom}\n`
        + `  Code de Tarteaucitron attendu : trouvé ${found} fois (1 attendu). Retouche déjà en place : ${done} fois.\n`
        + '  Tarteaucitron a sans doute changé ce passage : adapter la retouche dans bin/tarteaucitron-services.js.');
}

/** Définitions « tarteaucitron.services.<clé> = {…}; » du fichier, chacune vérifiée comme instruction complète. */
function definitions(file, minified) {
    const src = fs.readFileSync(file, 'utf8');
    const re = minified ? /tarteaucitron\.services\.([A-Za-z0-9_]+)=\{/g : /^tarteaucitron\.services\.([A-Za-z0-9_]+)\s*=\s*\{/gm;
    const starts = [];
    let m;
    while ((m = re.exec(src))) {
        starts.push({ key: m[1], index: m.index });
    }

    const blocks = new Map();
    starts.forEach((start, i) => {
        let code = src.slice(start.index, i + 1 < starts.length ? starts[i + 1].index : src.length);
        if (!minified) {
            // Le commentaire « // service » qui suit annonce la définition suivante
            code = code.replace(/\n(\/\/[^\n]*\n|\s*\n)*$/, '\n');
        }
        new vm.Script(code, { filename: start.key });
        blocks.set(start.key, code.trimEnd());
    });
    return blocks;
}

/** Exécutée seule, une définition ne doit créer que tarteaucitron.services[clé]. */
function check(key, code) {
    const services = {};
    const context = { tarteaucitron: { services, user: {} } };
    vm.runInNewContext(code, context);
    if (Object.keys(services).join() !== key || Object.keys(context.tarteaucitron).join() !== 'services,user') {
        throw new Error(`Définition inattendue pour le service ${key}`);
    }
}

/** Fichiers produits : nom de fichier => contenu. */
function build(source, keys, out, library) {
    const version = JSON.parse(fs.readFileSync(path.join(source, 'package.json'), 'utf8')).version;
    const banner = `/*
 * Tarteaucitron ${version} (https://github.com/AmauriC/tarteaucitron.js, licence MIT) : services ${keys.join(', ')},
 * extraits de tarteaucitron.services.js par bin/tarteaucitron-services.js d'Optimizr. Les lignes modifiées par
 * Optimizr portent le repère « Optimizr : » dans le fichier non minifié.
 */`;
    const files = new Map();

    for (const minified of [false, true]) {
        const name = `tarteaucitron.services${minified ? '.min' : ''}.js`;
        const blocks = definitions(path.join(source, name), minified);
        const picked = keys.map((key) => {
            if (!blocks.has(key)) {
                throw new Error(`Service absent de Tarteaucitron ${version} : ${key}`);
            }
            let code = blocks.get(key);
            for (const patch of RETOUCHES.services) {
                if (patch.cles.includes(key)) {
                    code = retouche(code, patch, minified, `${name}, service ${key}`);
                }
            }
            new vm.Script(code, { filename: key });
            check(key, code);
            return code;
        });
        files.set(`${out}${minified ? '.min' : ''}.js`, banner + '\n' + picked.join(minified ? '' : '\n\n') + '\n');

        if (library) {
            const lib = `tarteaucitron${minified ? '.min' : ''}.js`;
            let code = fs.readFileSync(path.join(source, lib), 'utf8');
            for (const patch of RETOUCHES.librairie) {
                code = retouche(code, patch, minified, lib);
            }
            new vm.Script(code, { filename: lib });
            files.set(path.join(ASSETS, lib), code);
        }
    }
    return { version, files };
}

const args = process.argv.slice(2);
const checking = args[0] === '--check';
if (checking) {
    args.shift();
}
const [source = ASSETS, list, output] = args;
if (list && !output) {
    console.error('Usage : node bin/tarteaucitron-services.js [--check] [dossier source] [services] [sortie]');
    process.exit(1);
}
const keys = list ? list.split(',') : CORE_SERVICES;

let result;
try {
    // Les fichiers tarteaucitron(.min).js ne sont produits que pour Optimizr, pas pour la liste d'une autre extension
    result = build(source, keys, output || path.join(ASSETS, 'tarteaucitron.services'), !list);
} catch (error) {
    console.error(error.message);
    process.exit(1);
}

if (checking) {
    const stale = [...result.files].filter(([file, content]) => !fs.existsSync(file) || fs.readFileSync(file, 'utf8') !== content).map(([file]) => path.relative(process.cwd(), file));
    if (stale.length) {
        console.error(`Fichiers différents de ce que produit bin/tarteaucitron-services.js : ${stale.join(', ')}.\nIls ne se modifient pas à la main : relancer « node bin/tarteaucitron-services.js ».`);
        process.exit(1);
    }
    console.log(`Tarteaucitron ${result.version} : ${keys.length} services et ${RETOUCHES.services.length + RETOUCHES.librairie.length} retouches d'Optimizr en place, fichiers à jour.`);
} else {
    for (const [file, content] of result.files) {
        fs.writeFileSync(file, content);
    }
    console.log(`${keys.length} services de Tarteaucitron ${result.version} : ${[...result.files.keys()].map((file) => path.relative(process.cwd(), file)).join(', ')}`);
}
