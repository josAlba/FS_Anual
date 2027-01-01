#!/bin/sh
# Genera Anual-<versión>.zip, instalable desde la pantalla de plugins, con el último commit.
set -e
cd "$(dirname "$0")/.."
version=$(sed -n 's/^version *= *//p' facturascripts.ini | tr -d "'\" \r")
# FacturaScripts exige una única carpeta en la raíz, con el mismo nombre que el plugin
git archive --format=zip --prefix=Anual/ -o "Anual-$version.zip" HEAD
echo "Anual-$version.zip"
