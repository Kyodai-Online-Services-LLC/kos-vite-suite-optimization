# KOS Vite Suite Optimization

Optimizacion hibrida para **VitePOS** y **Vite Rewards** en WordPress/WooCommerce.

El objetivo de este proyecto es reducir la carga global de ambos plugins sin romper:

- frontend general
- backend general
- pantallas admin propias de cada plugin
- POS
- Rewards en carrito, checkout, cuenta y POS

La solucion principal es un **MU-plugin unificado** que combina:

- bloqueo radical en frontend general
- allowlist precisa para superficies legitimas
- hook-stripping en admin general
- carga completa en las pantallas reales de cada plugin

## Estado recomendado

Si quieres optimizar **VitePOS y Vite Rewards al mismo tiempo**, el archivo recomendado para produccion es:

- [kos-vite-suite-optimizations.php](./kos-vite-suite-optimizations.php)

Si en cambio solo usas uno de esos plugins, lo ideal es usar su version standalone correspondiente:

- [standalone/kos-vitepos-optimization.php](./standalone/kos-vitepos-optimization.php)
- [standalone/kos-vite-rewards-optimization.php](./standalone/kos-vite-rewards-optimization.php)

## Problema que resuelve

Esta solucion se construyo porque el sitio estaba presentando lentitud anormal y variable, sobre todo en:

- frontend
- dashboard de WordPress
- algunas pantallas de administracion
- y en general distintas zonas del sitio cuando ciertos plugins estaban activos

La sospecha inicial no era un problema puro de base de datos o servidor, sino plugins mal aislados que estaban cargando logica, scripts y estilos donde no debian.

En particular se detecto que **VitePOS** y **Vite Rewards** comparten parte del framework `appsbd-lite` y registraban hooks globales como:

- `admin_enqueue_scripts`
- `wp_enqueue_scripts`
- `admin_print_styles`

Eso hacia que cargaran scripts, estilos y logica de modulos fuera de contexto, incluso cuando el usuario no estaba en una superficie real del POS o de Rewards.

El problema de fondo era este:

- cargaban demasiado fuera de contexto en frontend normal, admin general y pantallas ajenas a POS o Rewards
- contaminaban el admin con scripts, estilos y tambien con manipulacion de la cola global, incluyendo cargas y desqueues fuera de sus propias pantallas
- contaminaban el frontend con carga innecesaria aunque el usuario no estuviera usando POS ni Rewards
- sus checks internos de "esta es mi pagina o no" ocurrian demasiado tarde, despues de haber metido ya parte de su carga global

Bloquearlos "a lo bruto" en todas partes no sirve, porque ambos dependen tambien de requests auxiliares:

- `admin-ajax.php`
- `wp-json`
- `wc-ajax`
- manifest/PWA
- endpoints del POS

Por eso la estrategia final es hibrida y selectiva.

## Arquitectura

### VitePOS

- frontend general: bloqueo radical desde `option_active_plugins`
- admin general: no se bloquea por completo
- admin general: se quitan callbacks pesados por hook-stripping
- superficies legitimas: carga completa

Superficies legitimas contempladas:

- pagina real del POS detectada desde la configuracion de VitePOS
- REST `/wp-json/vitepos/`
- `rest_route=/vitepos/`
- `admin-ajax.php` con acciones `apbd-vite-pos*` y `vtp_*`
- manifest del POS
- admin propio del POS
- pagina admin propia de Rewards cuando Rewards necesita assets base compartidos de `VitePOS/DCI`

### Vite Rewards

- frontend general: bloqueo radical
- admin general: no se bloquea por completo
- admin general: hook-stripping
- superficies legitimas: carga completa

Superficies legitimas contempladas:

- carrito de WooCommerce
- checkout de WooCommerce
- pagina base de `My Account` de WooCommerce
- POS, porque Rewards se integra dentro del POS
- `admin-ajax.php` con acciones `apbd-rep-*`
- `wc-ajax=update_order_review`
- REST de VitePOS cuando Rewards depende del bootstrap/configuracion del POS
- admin propio de Rewards

## Regla critica

VitePOS y Vite Rewards comparten base AppsBD, pero **no deben tratarse igual** al detectar callbacks para recortar hooks.

- VitePOS si puede detectar callbacks por `vitepos` y `appsbd`
- Vite Rewards **no** debe usar `appsbd` como criterio
- Rewards debe detectar solo por `reward`, `vite_reward`, `vite-rewards`, `vite_rewards`

Si Rewards usa `appsbd` para hook-stripping, puede romper estilos y scripts de VitePOS.

Tambien se confirmo otra regla importante en admin:

- una pagina admin propia de Rewards puede necesitar assets base compartidos del ecosistema `VitePOS/DCI`
- por eso, cuando la request actual es una pagina real de Rewards, el hook-stripping de VitePOS no debe ejecutarse ahi
- si se recorta VitePOS dentro de `page=vite-rewards`, Rewards puede quedar en blanco aunque su propia allowlist este correcta

## Deteccion dinamica actual

El MU-plugin detecta dinamicamente estas superficies:

- pagina real del POS desde la configuracion de VitePOS
- pagina de carrito de WooCommerce
- pagina de checkout de WooCommerce
- pagina base de `My Account` de WooCommerce

Esto significa que no depende de slugs fijos para:

- POS
- cart
- checkout
- my-account

## Dependencias

Este proyecto **no reemplaza** VitePOS ni Vite Rewards. Su funcion es **optimizar la carga** de esos plugins dentro de WordPress.

Dependiendo del archivo que uses:

- [kos-vite-suite-optimizations.php](./kos-vite-suite-optimizations.php): pensado para sitios donde se usa **VitePOS** y **Vite Rewards**, con especial foco en instalaciones donde conviven los dos.
- [standalone/kos-vitepos-optimization.php](./standalone/kos-vitepos-optimization.php): requiere **VitePOS** instalado y activo.
- [standalone/kos-vite-rewards-optimization.php](./standalone/kos-vite-rewards-optimization.php): requiere **Vite Rewards** instalado y activo.

Asegurate de tener instalado y activo el plugin que quieres optimizar: **VitePOS**, **Vite Rewards** o ambos.

## Instalacion

1. Copia el archivo que vayas a usar dentro de `wp-content/mu-plugins/`.
2. Asegurate de tener instalado y activo el plugin que quieres optimizar: **VitePOS**, **Vite Rewards** o ambos.
3. Si usas los dos plugins a la vez, instala el unificado.
4. Si usas solo uno, instala su standalone correspondiente.
5. Verifica en el admin que el menu del plugin siga visible y que las superficies legitimas carguen completas.

## Telemetria de prueba

Durante pruebas puedes habilitar headers de telemetria con:

```php
define( 'KOS_VITE_SUITE_DEBUG_HEADERS', true );
```

Con eso podras inspeccionar en DevTools headers como:

- `X-KOS-MU-Plugin`
- `X-KOS-VitePOS-State`
- `X-KOS-VitePOS-Detail`
- `X-KOS-ViteRewards-State`
- `X-KOS-ViteRewards-Detail`

Esto es util para confirmar si una request fue permitida, bloqueada o tratada como superficie legitima. Para produccion se recomienda dejar esta constante desactivada.

## Compatibilidad probada

Probado con:

- Vite Rewards for WooCommerce `1.0.8`
- Vite Rewards Pro `1.0.5`
- Vitepos Pro - Point of sale (POS) for WooCommerce `3.4.3`
- Vitepos - Point of Sale (POS) for WooCommerce `3.3.4`

## Requisitos

- WordPress con soporte para MU-plugins
- WooCommerce en los escenarios donde corresponda
- PHP `7.4+` segun el encabezado actual de los archivos

## Versionado

Este repositorio usa **Semantic Versioning** como referencia practica:

- cambios mayores cuando se altera comportamiento, estrategia o compatibilidad de forma relevante
- cambios menores cuando se agregan capacidades nuevas manteniendo compatibilidad
- parches para correcciones puntuales, documentacion y ajustes pequenos sin cambio funcional importante

Versiones actuales:

- unificado: `1.0.0`
- standalone VitePOS: `6.0.1`
- standalone Vite Rewards: `3.0.1`

## Pendientes documentados

Los pendientes tecnicos y mejoras futuras estan documentados en:

- [ROADMAP.md](./ROADMAP.md)

## Contribuciones

Si quieres proponer mejoras, correcciones o nuevas ideas, puedes abrir un issue o enviar un pull request.

## Soporte

Para reportes de bugs o problemas de uso, utiliza GitHub Issues.

Mantenido por Kyodai Online Services
https://kyodaionlineservices.com

## Licencia

Este proyecto se distribuye bajo licencia **GPLv2**.

Consulta el archivo [LICENSE](./LICENSE) para el texto completo.
