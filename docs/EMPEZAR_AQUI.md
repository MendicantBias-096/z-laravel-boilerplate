# Empezar aquí

Este es el punto de entrada. Si nunca has tocado el proyecto, empieza por
arriba y sigue en orden; si ya lo tienes levantado, salta a
[El mapa](#el-mapa-que-hay-dentro).

## Qué es este proyecto

Es un **boilerplate**: una aplicación web a medio hacer que sirve de punto de
partida para construir productos nuevos. Ya trae resueltas las cosas que todo
sistema necesita y nadie quiere volver a escribir — entrar con usuario y
contraseña, permisos, subida de archivos, notificaciones, envío de correo — para
que al empezar un producto solo escribas lo que ese producto tiene de propio.

No es un producto en sí mismo. Es el suelo sobre el que se construyen.

## Qué necesitas instalado

Tres cosas, y ninguna es PHP:

- **Docker** — el motor que corre todo en contenedores aislados.
- **DDEV** — el que gestiona esos contenedores por ti. Es la única herramienta
  con la que hablas.
- **Git** — para clonar el repositorio.

PHP, PostgreSQL, Node y las demás piezas viven **dentro** de los contenedores.
No hace falta instalarlas en tu máquina, y de hecho es mejor que no.

Por eso todos los comandos empiezan por `ddev`: se ejecutan dentro del
contenedor, no en tu ordenador.

## Levantarlo por primera vez

```bash
git clone <url-del-repositorio> mi-proyecto
cd mi-proyecto
make setup
```

`make setup` pregunta el nombre del proyecto, el motor de base de datos y los
complementos, y hace el resto: crea la configuración, arranca los contenedores,
instala dependencias, crea la base de datos y la llena con datos de prueba. En un
proyecto que ya tiene nombre no vuelve a preguntarlos.

La primera vez tarda varios minutos porque Docker descarga las imágenes. Las
siguientes son segundos.

Cuando termine te dirá la dirección: `https://mi-proyecto.ddev.site`.

### Si algo sale mal

| Síntoma | Qué mirar |
|---|---|
| No abre la web | ¿Docker está corriendo? `ddev start` |
| Entra pero se ve sin estilos | falta compilar: `ddev bun run build` |
| «Estas credenciales no coinciden con nuestros registros» | falta sembrar: `ddev artisan db:seed` |
| Cambias un archivo y no se refleja | `ddev exec php artisan optimize:clear` |

## Entrar

En **local** la pantalla de login trae dos botones bajo la etiqueta `DEV`:

- **Admin** — entra con todos los permisos
- **Usuario** — entra sin permisos de administración

Son un atajo de desarrollo: el servidor los rechaza fuera de local, así que no
existen en producción aunque alguien los invoque a mano.

Si prefieres escribir las credenciales, los dos usuarios de prueba y sus
contraseñas están en
`app/Modules/Access/Database/Seeders/UsersTableSeeder.php`.

## El mapa: qué hay dentro

```
app/Modules/  los módulos: cada uno con todo lo suyo dentro
config/       ajustes globales: el menú lateral y la configuración de paquetes
database/     solo migraciones de infraestructura (cache, colas, tokens)
docs/         esta documentación
resources/    los estilos y las piezas de interfaz compartidas
routes/       lo que no pertenece a ningún módulo
tests/        las pruebas que cruzan módulos
```

**Casi todo lo que vas a tocar está dentro de un módulo.** Hoy hay dos:

```
app/Modules/Access/     usuarios, roles, permisos, perfiles, login
app/Modules/Platform/   configuración, notificaciones, piezas compartidas
```

Y cada uno tiene la misma forma por dentro: `Models/` para los datos,
`Livewire/` para las pantallas, `Resources/views/` para el HTML,
`Routes/web.php` para las direcciones, `Tests/` para sus pruebas. Si escribes
una notificación, va en `Notifications/`. No hay que decidir nada.

## Trece palabras que vas a leer todo el rato

Están ordenadas de más general a más específica. No hace falta memorizarlas:
vuelve aquí cuando te tropieces con una.

**Módulo** — un área completa del negocio, con todo lo suyo dentro: facturación,
inventario, usuarios. Es la unidad grande de organización.

**Pantalla** — una vista que el usuario ve, con su dirección web. Un módulo
puede tener varias, o ninguna.

**Migración** — un archivo que crea o cambia una tabla de la base de datos. Se
ejecutan en orden y quedan registradas, así que todos los ordenadores acaban con
la misma estructura.

**Seeder** — un archivo que rellena la base con datos de prueba: los usuarios
admin y usuario salen de ahí.

**Modelo** — la clase que representa una tabla. `User` es la tabla `users`.
Sirve para leer y guardar, no para decidir reglas del negocio.

**Action** — una cosa que la aplicación hace: guardar un usuario, emitir una
factura. Una clase, un método, un archivo. Es donde vive la lógica.

**DTO** — una caja de datos simple que se pasa de un sitio a otro. No sabe
guardarse ni consultarse: solo lleva valores.

**Contrato** — una promesa escrita de lo que un módulo sabe hacer, sin decir
cómo. Otros módulos hablan con esa promesa, no con el código de dentro.

**Evento** — un aviso de que algo pasó («se emitió una factura»). Quien lo
lanza no sabe ni le importa quién lo escucha.

**Cola** — la lista de trabajos pendientes que se hacen en segundo plano, para
que el usuario no espere. Los correos y los avisos entre módulos van ahí.

**Policy** — el sitio donde se decide si alguien puede hacer algo. La pantalla
la consulta para esconder botones; el Action, para bloquear de verdad.

**Livewire** — la herramienta que hace que las pantallas reaccionen sin escribir
JavaScript. Escribes PHP y la página se actualiza sola.

**Migración pendiente vs aplicada** — `ddev artisan migrate:status` te dice
cuáles se han ejecutado ya en tu base y cuáles no.

## Tu primera pantalla

Supón que necesitas llevar facturas. Escribe esto y contesta lo que pregunta:

```bash
ddev artisan make:crud
```

Te pide el módulo, el nombre de lo que vas a guardar, un icono y los campos uno
a uno. Al terminar recarga la aplicación: en el menú está tu listado, con
búsqueda, filtros, papelera y descarga a CSV, y desde ahí se da de alta y se
edita. Los permisos también quedan creados, y el rol Admin ya los tiene.

Todo lo que escribió es código tuyo, dentro de `app/Modules/`. Ábrelo y cámbialo.

Para probarlo con sesenta registros inventados (cambia `Billing` e `Invoices`
por los tuyos):

```bash
ddev artisan db:seed --class="App\Modules\Billing\Database\Seeders\InvoicesTableSeeder"
```

## Cómo se trabaja aquí

El ciclo de un cambio, de principio a fin:

```bash
git switch -c feat/mi-cambio     # 1. una rama para tu cambio
                                 # 2. escribes el código
ddev exec vendor/bin/pint        # 3. formatea el estilo
make check                       # 4. corre todo lo que mira el CI, en un minuto
git commit                       # 5. commit, en español
git push                         # 6. y abres un Pull Request
```

Tres cosas que conviene saber desde el primer día:

- **Los tests no son opcionales.** Cada caso de uso y cada pantalla llevan el
  suyo. La regla completa es R45.
- **El estilo no se discute.** Pint lo decide y punto; no hay debates de comas
  en las revisiones.
- **Hay reglas de arquitectura y algunas rompen el build.** No hace falta
  aprendértelas: cuando violes una, la herramienta te lo dirá con el número de
  la regla y podrás buscarla.

### Comandos del día a día

```bash
make start                    # arrancar el entorno
make dev                      # Vite con recarga automática al editar estilos
make migrate                  # aplicar migraciones nuevas
make fresh                    # borrar todo y empezar la base de cero
make shell                    # entrar al contenedor
make stop                     # apagar
```

`make` a secas lista todos los comandos disponibles.

## Los otros documentos

- **Reglas de arquitectura** — las 59 reglas que ordenan el proyecto. Cada una
  tiene un número citable (R25), una explicación en lenguaje llano y el motivo
  por el que existe. No se lee de corrido: se consulta.
- **Instalación** — Docker y DDEV en tu sistema, MySQL o MariaDB en vez de Postgres, y
  qué hacer cuando Vite no recarga.
- **Patrones** — piezas de código reutilizables que ya han demostrado servir en
  proyectos reales: tablas, documentos adjuntos, validaciones mexicanas.

Los tres están en el menú de la izquierda.

## Cómo sabes que vas bien

`make check` corre todas las verificaciones y es lo mismo que mira el CI: el
formato, los tipos, las reglas de arquitectura, las pruebas y los avisos de
seguridad. `setup.sh` deja además unos hooks que revisan el formato en cada
commit, así que lo más común ni siquiera llega ahí.

Para ver cómo se escribe una pantalla completa, abre `Access › Usuarios`: es la
más completa que hay. Copia su forma.
