# Instalación

El arranque es `make setup`, y lo cuenta el README. Aquí está lo que va antes, lo
que se elige una sola vez y lo que se consulta cuando algo falla.

## Docker y DDEV en tu sistema

### Mac

```bash
brew install --cask docker
brew install ddev/ddev/ddev
```

### Windows

En PowerShell, como administrador, y reinicia al terminar:

```powershell
wsl --install
```

Lo demás se hace dentro de Ubuntu, igual que en Linux. También los comandos del
proyecto.

### Linux

```bash
sudo apt install -y git make       # en Fedora, dnf
curl -fsSL https://get.docker.com | sh
sudo usermod -aG docker $USER      # cierra la terminal y ábrela otra vez
curl -fsSL https://ddev.com/install.sh | bash
```

Para comprobarlo: `docker run hello-world` y `ddev version`.

## Elegir el motor

El boilerplate corre en Postgres 16 y en MySQL 8.4. Nace en Postgres: si es el
que quieres, no hay nada que hacer. Para MySQL, antes de `make setup`:

```bash
cp .ddev/config.mysql.yaml.example .ddev/config.mysql.yaml
rm .ddev/docker-compose.db.yaml
```

Los dos cambios van en el repositorio de tu producto. MariaDB no sirve: le falta
la intercalación con la que las búsquedas distinguen acentos.

Cambiar de motor más adelante borra la base. Si de verdad lo quieres:
`ddev delete -O`, cambia los archivos y corre `make setup` otra vez.

## Si tu producto lleva sucursales o departamentos

Decídelo también antes de `make setup`, porque los roles por lugar cambian la primera
migración. Qué se toca y por qué está en
[una empresa con varias sucursales](patterns/company-and-branches.md).

## Lo que `make setup` cambia

- El nombre del proyecto y sus direcciones, en `.ddev/config.yaml` y en el `.env`.
  Las de `.ddev/config.yaml` ganan: si un enlace sale con otra dirección, es esa.
- Crea dos bases: la de la aplicación y `laravel_testing`, la de las pruebas.
- Activa los hooks de git, que revisan el formato en cada commit. Si tu máquina
  ya tiene los suyos en `core.hooksPath`, los respeta.

Si otro proyecto ya usa los mismos puertos, cámbialos en
`.ddev/config.local.yaml` y corre `ddev restart`.

La base vive en el contenedor de tu proyecto, así que no choca con otra. En MySQL
se llama `db`. En Postgres, `laravel_boilerplate_db`; para darle otro nombre,
cámbialo antes del primer arranque en `.ddev/docker-compose.db.yaml` y en
`.ddev/config.yaml`, con el mismo valor.

## Cuando Vite no recarga

1. ¿Está corriendo? `make dev`, en su propia terminal.
2. Abre `https://mi-producto.ddev.site:5173/@vite/client`. Si no devuelve
   JavaScript, revisa el puerto en `.ddev/config.local.yaml` y corre
   `ddev restart`.
3. Si la página se ve sin estilos y no necesitas la recarga: `make build`.
4. Si cambiaste la configuración: `ddev artisan optimize:clear`.

Si el navegador desconfía del certificado:

```bash
ddev poweroff
mkcert -install
ddev start
```

## Sin DDEV: Herd o Laragon

Funciona, y la configuración de Vite ya lo contempla. Necesitas PHP 8.5, Bun y
dos bases en Postgres 16 o MySQL 8.4: la tuya y `laravel_testing`, la de las
pruebas.

```bash
cp .env.example .env      # y pon tu APP_URL y tus DB_*
composer install
php artisan key:generate
bun install && bun run build
php artisan migrate --seed
php artisan storage:link
scripts/install-hooks.sh
```

`make check` usa el PHP de tu máquina. Si también tienes DDEV, lo usa solo cuando
este proyecto está arriba ahí.

## Producción

DDEV es solo para desarrollar. En el servidor, Nginx y PHP-FPM sirven la carpeta
`public/`:

```nginx
server {
    listen 443 ssl;
    server_name mi-producto.com;
    root /var/www/mi-producto/public;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

Y cada despliegue:

```bash
composer install --no-dev --optimize-autoloader
bun install --frozen-lockfile && bun run build
php artisan migrate --force
php artisan optimize
```
