# Instalación

Para levantar el boilerplate y para empezar un producto a partir de él. El
camino corto es `make setup`; esto es lo que hace falta además.

## Empezar un producto

Estos valores siguen apuntando al boilerplate en una copia, y fallan sin avisar.
Se cambian antes del primer arranque:

1. **`.ddev/config.yaml`**: `name:` y las direcciones de `web_environment`
   (`APP_URL`, `REVERB_HOST` y las `VITE_*`). DDEV las exporta como variables de
   entorno y **ganan sobre el `.env`**: una `APP_URL` vieja aquí estropea todos
   los enlaces mientras el `.env` se ve bien.
2. **Los puertos**, si otro proyecto ya usa los mismos: en
   `.ddev/config.local.yaml`.
3. **El motor de base de datos**: lo de abajo.

## Elegir el motor

El boilerplate corre en Postgres 16 y en MySQL 8.4. El motor se elige una vez.
MariaDB queda fuera: no tiene la intercalación que usamos en MySQL.

Los dos bloques dejan el esquema creado y la base `laravel_testing`, que es la
que usa la suite.

### Postgres 16, el de siempre

```bash
ddev start
ddev composer install
ddev bun install && ddev bun run build
ddev exec php artisan key:generate
ddev exec -s db 'PGPASSWORD="$POSTGRES_PASSWORD" psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "CREATE DATABASE laravel_testing"'
ddev exec php artisan migrate --seed
```

Para cambiar el nombre de la base o su usuario, hazlo antes en
`.ddev/docker-compose.db.yaml` y en `web_environment`, con los mismos valores: el
contenedor los crea en su primer arranque.

### MySQL 8.4

```bash
cp .ddev/config.mysql.yaml.example .ddev/config.mysql.yaml
rm .ddev/docker-compose.db.yaml
ddev start
ddev composer install
ddev bun install && ddev bun run build
ddev exec php artisan key:generate
ddev mysql -uroot -proot -e "CREATE DATABASE IF NOT EXISTS laravel_testing; GRANT ALL ON laravel_testing.* TO 'db'@'%';"
ddev exec php artisan migrate --seed
```

El primer archivo cambia el motor y apunta las `DB_*` a lo que DDEV crea solo en
MySQL: base, usuario y clave `db`. Va en el repositorio del producto.

### Cambiar de motor después

Borra la base: `ddev delete -O`, cambia los archivos y corre el bloque otra vez.
