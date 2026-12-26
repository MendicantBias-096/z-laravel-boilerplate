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

El boilerplate corre en Postgres 16 y en MySQL 8.4, y `make setup` pregunta cuál
quieres. MariaDB no sirve: le falta la intercalación con la que las búsquedas
distinguen acentos.

Se elige una vez, porque cambiarlo borra la base. Si de verdad lo quieres, y el
proyecto está en Postgres:

```bash
ddev delete -O
cp .ddev/config.mysql.yaml.example .ddev/config.mysql.yaml
rm .ddev/docker-compose.db.yaml
make setup
```

De MySQL a Postgres se borra `.ddev/config.mysql.yaml` y se recupera
`.ddev/docker-compose.db.yaml` del historial de git, con el nombre de base que diga
`.ddev/config.yaml`.

## Complementos

Paquetes de la casa que no todo producto necesita. `make setup` pregunta por cada
uno, lo agrega con Composer y al final te dice dónde está su guía, porque
configurarlo pide decisiones tuyas.

| Clave | Paquete | Cuándo conviene |
|---|---|---|
| `trace` | `zygma/trace` | Alguien va a pedir cuentas: quién cambió un dato, desde dónde, y la prueba de que nadie alteró el registro. Sin eso, basta el historial de cambios que ya trae la base |

**Trazabilidad se decide al crear el proyecto.** Lee antes [su guía][guia-trace]: pide
un worker de cola, una segunda cuenta en la base y una llave que hay que guardar, porque
sin ella el registro ya no se puede comprobar.

Trae su propia tabla `audits`, y el paso 4 borra la que ya tienes, con su historial. En
un proyecto con datos no corras ese paso: sigue [«Si `audits` ya tiene filas»][con-filas],
que copia el historial con la aplicación en mantenimiento. Aquí sus dos migraciones van
en `app/Modules/Platform/Database/Migrations`, no en `database/migrations` (R26).

[guia-trace]: https://github.com/Zagashi-SS/zygma-trace/blob/trunk/INSTALL.md
[con-filas]: https://github.com/Zagashi-SS/zygma-trace/blob/trunk/INSTALL.md#si-audits-ya-tiene-filas

Para agregar uno después:

```bash
ddev composer config repositories.zygma-trace vcs https://github.com/Zagashi-SS/zygma-trace
ddev composer require zygma/trace
```

Y sigue su `INSTALL.md`, dentro de `vendor/`, desde el paso 2. Un complemento nuevo se
ofrece con una línea en `ADDONS`, al principio de `setup.sh`, y su fila en esta tabla.

## Si tu producto lleva sucursales o departamentos

Decídelo también antes de `make setup`, porque los roles por lugar cambian la primera
migración. Qué se toca y por qué está en
[una empresa con varias sucursales](patterns/company-and-branches.md).

## Lo que `make setup` cambia

- El nombre del proyecto, sus direcciones y el nombre de su base, en
  `.ddev/config.yaml` y en el `.env`. Las de `.ddev/config.yaml` ganan: si un enlace
  sale con otra dirección, es esa.
- El motor, con `.ddev/config.mysql.yaml` si elegiste MySQL, y los complementos, en
  `composer.json`. Haz un commit con todo: quien clone tu producto ya no elige.
- Crea dos bases: la de la aplicación y `laravel_testing`, la de las pruebas.
- Activa los hooks de git, que revisan el formato en cada commit. Si tu máquina
  ya tiene los suyos en `core.hooksPath`, los respeta.

Correrlo otra vez no pisa tu configuración ni borra datos: sirve para terminar una
instalación que se quedó a medias. Solo devuelve su clave a los dos usuarios de prueba.

¿Te equivocaste de nombre o de motor? Antes de tu primer commit se empieza de nuevo
así, y se pierde la base recién creada:

```bash
ddev delete -O
git checkout .ddev composer.json composer.lock
rm -f .env .ddev/config.local.yaml .ddev/config.mysql.yaml
make setup
```

Si otro programa ya usa el puerto de Vite o el de Reverb, propone otros. Para
cambiarlos tú, reemplaza el número en todas sus líneas de `.ddev/config.local.yaml` y
corre `ddev restart`.

La base vive en el contenedor de tu proyecto, así que no choca con otra. En MySQL
se llama `db`; en Postgres, como tu proyecto: `mi_producto_db`.

### Sin preguntas

Cada respuesta se puede pasar como opción. Con `--no-interaction`, lo que falte toma
su valor por defecto: el nombre de la carpeta, Postgres y ningún complemento.

```bash
bash setup.sh --nombre=mi-producto --motor=mysql --con=trace --no-interaction
```

`bash setup.sh --help` enseña las opciones y las claves de los complementos.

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
