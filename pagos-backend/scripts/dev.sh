#!/usr/bin/env bash
# uso scripts/dev.sh preparar, servir, probar o e2e
set -euo pipefail
cd "$(dirname "$0")/.."

CONTENEDOR=${MYSQL_CONTENEDOR:-mysql}
BASE=pagos

# la IP del contenedor puede cambiar al reiniciar docker
ip_mysql() {
    local ip
    ip=$(docker inspect "$CONTENEDOR" --format '{{range .NetworkSettings.Networks}}{{.IPAddress}} {{end}}' | awk '{print $1}')

    if [ -z "$ip" ]; then
        echo "El contenedor $CONTENEDOR no esta corriendo, ejecutar docker start $CONTENEDOR" >&2
        exit 1
    fi

    echo "$ip"
}

# entra como root usando la clave que ya tiene el contenedor
mysql_root() {
    docker exec -i "$CONTENEDOR" sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot --default-character-set=utf8mb4 "$@"' sh "$@"
}

# crea el usuario y el .env solo la primera vez
crear_env() {
    local clave linea
    clave=$(openssl rand -hex 16)

    mysql_root <<SQL
CREATE USER IF NOT EXISTS '$BASE'@'%' IDENTIFIED BY '$clave';
ALTER USER '$BASE'@'%' IDENTIFIED BY '$clave';
SQL

    (
        umask 077
        while IFS= read -r linea; do
            case $linea in
                DB_PASSWORD=*) linea="DB_PASSWORD=$clave" ;;
                JWT_SECRET=*) linea="JWT_SECRET=$(openssl rand -hex 32)" ;;
                PAGOS_LLAVE_CIFRADO=*) linea="PAGOS_LLAVE_CIFRADO=$(openssl rand -base64 32)" ;;
            esac
            printf '%s\n' "$linea"
        done < .env.example > .env
    )
    echo ".env creado"
}

preparar() {
    ip_mysql >/dev/null

    mysql_root <<SQL
CREATE DATABASE IF NOT EXISTS $BASE CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
CREATE DATABASE IF NOT EXISTS ${BASE}_test CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
CREATE DATABASE IF NOT EXISTS ${BASE}_e2e CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
SQL

    if [ -f .env ]; then
        echo ".env ya existe, no se modifica"
    else
        crear_env
    fi

    mysql_root <<SQL
GRANT ALL PRIVILEGES ON $BASE.* TO '$BASE'@'%';
GRANT ALL PRIVILEGES ON ${BASE}_test.* TO '$BASE'@'%';
GRANT ALL PRIVILEGES ON ${BASE}_e2e.* TO '$BASE'@'%';
SQL

    mysql_root "$BASE" < db/schema.sql
    echo "Base $BASE lista"
}

servir() {
    local ip
    ip=$(ip_mysql)
    DB_HOST=$ip exec php -d variables_order=EGPCS -d zend.exception_ignore_args=On -S "localhost:${PUERTO:-8000}" -t public public/index.php
}

probar() {
    local ip
    ip=$(ip_mysql)
    DB_HOST=$ip php -d variables_order=EGPCS tests/unidad.php
    DB_HOST=$ip exec php -d variables_order=EGPCS tests/run.php
}

# base limpia para las pruebas de extremo a extremo, siempre en modo simulado
e2e() {
    local ip
    ip=$(ip_mysql)

    mysql_root <<SQL
DROP DATABASE IF EXISTS ${BASE}_e2e;
CREATE DATABASE ${BASE}_e2e CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
SQL
    mysql_root "${BASE}_e2e" < db/schema.sql

    DB_HOST=$ip DB_DATABASE=${BASE}_e2e APP_ENV=production PAGOS_MODO=simulado \
        CORS_ORIGINS=http://localhost:4300 PAGOS_URL_PUBLICA=http://localhost:4300 \
        API_URL_PUBLICA=http://127.0.0.1:8001 \
        exec php -d variables_order=EGPCS -d zend.exception_ignore_args=On -S 127.0.0.1:8001 -t public public/index.php
}

case ${1:-} in
    preparar | servir | probar | e2e) "$1" ;;
    *)
        echo "uso scripts/dev.sh preparar|servir|probar|e2e" >&2
        exit 1
        ;;
esac
