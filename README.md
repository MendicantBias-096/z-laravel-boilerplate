# Laravel Boilerplate

La base de la que salen los productos nuevos: lo que todo sistema necesita y
nadie quiere volver a escribir ya está hecho, y un comando escribe cada
pantalla nueva.

Laravel 13 · Livewire 4 · Tailwind CSS 4 · Alpine 3 · PHP 8.5 · Postgres 16,
MySQL 8.4 o MariaDB 11.4

## Arrancar

Necesitas Docker, [DDEV](https://ddev.com), Git y `make`. Nada más: PHP, la base de datos
y Bun corren dentro de los contenedores. Si te falta alguno, la
[instalación](docs/INSTALACION.md) lo explica por sistema operativo.

```bash
git clone https://github.com/MendicantBias-096/z-laravel-boilerplate mi-producto
cd mi-producto
make setup
```

Pregunta el nombre del proyecto, el motor de base de datos y qué complementos
quieres, y hace el resto. La primera vez tarda unos minutos, porque Docker descarga
las imágenes. Al terminar tienes la aplicación en
`https://mi-producto.ddev.site`, con dos usuarios de prueba: la pantalla de
acceso trae un botón para entrar con cada uno.

También se puede correr [sin preguntas](docs/INSTALACION.md#sin-preguntas), para un
agente o un servidor.

## Qué trae

- **Acceso**: registro, verificación del correo, recuperar la contraseña, segundo
  factor y usuarios que se pueden desactivar.
- **Usuarios y roles**: altas, bajas y permisos por pantalla, con su matriz.
- **Listados**: búsqueda, filtros, orden, columnas a elegir, acciones en grupo,
  papelera y descarga a CSV.
- **Notificaciones** en la campana, en tiempo real, para quien tenga el permiso.
- **Ajustes**: nombre, logo e icono del sistema, y el perfil de cada quien.
- **Historial de cambios** de usuarios, perfiles y roles, sin guardar secretos.
- **Español e inglés**, modo claro y oscuro.

## Cómo está organizado

Cada área del negocio es un módulo, con todo lo suyo dentro:

```
app/Modules/
├── Access/      usuarios, roles, permisos, perfiles y acceso
└── Platform/    ajustes, notificaciones y piezas compartidas
config/          ajustes globales, como el menú lateral
database/        solo migraciones de infraestructura: colas, caché y tokens
docs/            la documentación, que también se lee dentro de la aplicación
resources/       estilos, layouts y componentes compartidos
stubs/           las plantillas con las que se generan los módulos
tests/           las pruebas que cruzan módulos
```

Los tuyos van junto a esos dos. Cada módulo explica en su `README.md` para qué
sirve y qué tablas, contratos y eventos tiene.

## Una pantalla nueva

```bash
ddev artisan make:crud
```

Pregunta qué quieres guardar y escribe el módulo completo: la tabla, el listado,
el formulario, los permisos, la entrada del menú, los textos en los dos idiomas y
las pruebas. Es código tuyo desde ese momento: ábrelo y cámbialo.

## El día a día

```bash
make start      # arrancar
make dev        # Vite, con recarga al editar estilos
make migrate    # aplicar migraciones nuevas
make check      # todo lo que mira el CI, en un minuto
make stop       # apagar
```

`make` a secas lista los demás.

## Para seguir

| Documento | Para qué |
|---|---|
| [Empezar aquí](docs/EMPEZAR_AQUI.md) | Si es tu primera vez en el proyecto: qué es cada cosa y cómo se trabaja |
| [Instalación](docs/INSTALACION.md) | Docker y DDEV por sistema, el motor de base, Vite, Herd y producción |
| [Reglas de arquitectura](docs/ARCHITECTURE_RULES.md) | Las 59 reglas numeradas que ordenan el código, y por qué existe cada una |
| [Patrones](docs/patterns/README.md) | Piezas que ya sirvieron en otros proyectos, con cuándo usarlas y cuándo no |
| [AGENTS.md](AGENTS.md) | Lo que leen los agentes de IA antes de tocar el código |
