#!/bin/sh
# Arranca FacturaScripts 2025.81 en http://localhost:8095 e instala el plugin.
# Usuario y contraseña de pruebas: admin / admin. Solo escucha en este equipo.
set -e
cd "$(dirname "$0")"
docker compose up -d

echo 'Esperando a FacturaScripts...'
i=0
until curl -fs -o /dev/null http://localhost:8095/; do
  i=$((i + 1))
  [ "$i" -lt 60 ] || { echo 'No responde. Revisa: docker compose logs'; exit 1; }
  sleep 1
done

if ! docker compose exec -T web test -f config.php; then
  curl -fs http://localhost:8095/ \
    -d unattended=1 -d fs_lang=es_ES -d fs_timezone=Europe/Madrid \
    -d fs_db_type=mysql -d fs_db_host=db -d fs_db_port=3306 -d fs_db_name=facturascripts \
    -d fs_db_user=root -d fs_db_pass=facturascripts -d mysql_socket= \
    -d fs_initial_user=admin -d fs_initial_pass=admin
  echo
fi

docker compose exec -T web php < enable-plugin.php
echo 'Listo: http://localhost:8095'
