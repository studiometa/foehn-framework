<?php

declare(strict_types=1);

/**
 * Amorçage de la suite.
 *
 * Écrit par studiometa/foehn-base-dev à chaque `composer install` et
 * `composer update` : ne pas le modifier, la prochaine exécution de Composer
 * l'écrit de nouveau. Les stubs du projet vont dans stubs.php.
 *
 * L'autoloader ne se trouve pas au même endroit selon la disposition : à la
 * racine du paquet dans un projet créé depuis ce starter, à la racine du dépôt
 * dans ce monorepo, qui installe une seule fois pour tous les paquets. Compter
 * les niveaux ne peut être juste que pour l'une des deux — c'était le défaut
 * corrigé ici — donc on remonte jusqu'à le trouver.
 */
$autoload = null;

for ($dossier = __DIR__; $dossier !== dirname($dossier); $dossier = dirname($dossier)) {
    if (!is_file($dossier . '/vendor/autoload.php')) {
        continue;
    }

    $autoload = $dossier . '/vendor/autoload.php';

    break;
}

if ($autoload === null) {
    fwrite(STDERR, "vendor/autoload.php introuvable : lancer composer install.\n");

    exit(1);
}

require_once $autoload;

// Les stubs du projet d'abord : ceux de studiometa/foehn ne définissent une
// fonction que si elle n'existe pas encore, donc une fonction déclarée dans
// stubs.php l'emporte toujours, même quand une version de Føhn en ajoute une
// du même nom.
require_once __DIR__ . '/stubs.php';
require_once dirname($autoload) . '/studiometa/foehn/tests/wp-stubs.php';
