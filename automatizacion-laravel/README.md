# API Laravel con integración continua · práctica 4.2

Réplica individual de la guía del **Grupo 04** (IS-803, tema 4.2 «Estrategias de despliegue y
automatización de flujos»): un pipeline de GitHub Actions que instala las dependencias de la API
Laravel, valida la sintaxis y ejecuta sus pruebas cada vez que se envían cambios o se abre una
solicitud de incorporación (pull request).

La API es la de la práctica 4.1 (solicitudes al Nodo L5 y `GET /api/health`), con su Dockerfile.

## El flujo

Archivo: [`.github/workflows/ci.yml`](../.github/workflows/ci.yml), en la raíz del repositorio
(GitHub solo busca flujos ahí). Se dispara con `push` y `pull_request`.

| Job | Pasos |
|---|---|
| **Composer, sintaxis y pruebas** | PHP 8.3 → `composer validate --strict` → `composer install` (con caché) → `php -l` a cada archivo PHP → `.env.example` copiado a `.env` y `key:generate` → `php artisan test` |
| **Imagen Docker y /api/health** | Solo si el job anterior pasó: `docker build` de la imagen de la 4.1 y un contenedor de prueba que debe responder `{"status":"ok"}` |

Los pasos de PHP se ejecutan en `automatizacion-laravel/` (`defaults.run.working-directory`).
El flujo no usa secretos: la clave de la aplicación se genera en cada ejecución y no se imprime.

## Pruebas de /api/health

`tests/Feature/HealthTest.php`:

| Prueba | Qué comprueba |
|---|---|
| `test_health_responde_ok_en_json` | HTTP 200, `"status":"ok"` y los campos de la respuesta |
| `test_health_identifica_la_instancia_configurada` | `instancia` sale de la configuración de la app (`config('app.instancia')`) y `host` es el nombre del equipo |
| `test_health_no_depende_de_la_base_de_datos` | Responde 200 aunque la base de datos no exista |

## Fallo controlado y corrección

| Ejecución | Commit | Resultado |
|---|---|---|
| [#1](https://github.com/Angel17jc/ServidorDeArchivos/actions/runs/47919971819) | `d2deb59` pipeline y API | ✅ 16 pruebas, imagen verificada |
| [#2](https://github.com/Angel17jc/ServidorDeArchivos/actions/runs/47920283884) | `4e8c8e7` fallo controlado | ❌ 1 prueba fallida, job de imagen omitido |
| [#3](https://github.com/Angel17jc/ServidorDeArchivos/actions/runs/47920474392) | `630bf5c` corrección | ✅ 16 pruebas, imagen verificada |

- **Fallo:** `HealthController` pasó a leer `env('INSTANCIA')` en lugar de `config('app.instancia')`.
- **Prueba que lo detectó:** `Tests\Feature\HealthTest::test_health_identifica_la_instancia_configurada`
  (`tests/Feature/HealthTest.php:23`). La prueba fija la instancia con `config(['app.instancia' => 'api-a'])`
  y esperaba `'api-a'`, pero `env()` devolvió `'local'`, el valor del `.env`.
- **Corrección:** volver a `config('app.instancia')`. En Laravel, `env()` solo se usa dentro de
  `config/`; fuera de ahí se salta la configuración y, con `php artisan config:cache`, devuelve `null`.

## Ejecutar lo mismo en local

Requiere PHP 8.3 o superior y Composer.

```powershell
cd automatizacion-laravel
composer validate --strict
composer install
copy .env.example .env
php artisan key:generate
php artisan test                 # 16 pruebas, 3 de /api/health
```

En GitHub: pestaña **Actions** → flujo **CI Laravel** → cada ejecución muestra sus dos jobs y el
registro de cada paso.

## Sin credenciales

`.env` y `.env.docker` están en `.gitignore`; `.env.example` no lleva `APP_KEY`. En el runner la
clave se crea con `php artisan key:generate` (que no la imprime) y, para el contenedor, con
`openssl rand`, enmascarada con `::add-mask::`.
