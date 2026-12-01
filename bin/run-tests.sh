#!/usr/bin/env bash
# Lance les tests du dossier tests/ : des scripts PHP autonomes, sans WordPress ni dépendance, qui sortent en
# erreur au premier écart. L'intégration continue les lance de PHP 7.4 à PHP 8.4.
#
# Usage : bin/run-tests.sh
set -euo pipefail

cd "$(dirname "$0")/.."
status=0
for file in tests/*.php; do
    php "$file" || status=1
done
exit "$status"
