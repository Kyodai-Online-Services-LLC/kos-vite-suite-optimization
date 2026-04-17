# TESTING

Registro de pruebas funcionales realizadas sobre el MU-plugin unificado y su comportamiento en produccion.

## Entorno probado

- Sitio: `https://example.com`
- Tipo de entorno: produccion
- Plugin evaluado: `kos-vite-suite-optimizations.php`
- Telemetria usada durante pruebas: `KOS_VITE_SUITE_DEBUG_HEADERS`
- Herramientas usadas:
  - Chrome DevTools MCP
  - inspeccion de headers
  - inspeccion de scripts y estilos cargados
  - inspeccion de XHR y fetch
  - navegacion manual autenticada

Nota:

- las URLs publicadas en este documento fueron anonimizadas para no exponer el dominio real del sitio probado

## Versiones probadas

- Vite Rewards for WooCommerce `1.0.8`
- Vite Rewards Pro `1.0.5`
- Vitepos Pro - Point of sale (POS) for WooCommerce `3.4.3`
- Vitepos - Point of Sale (POS) for WooCommerce `3.3.4`

## Criterio de validacion

Se considero correcta una superficie cuando se cumplieron estas condiciones segun el caso:

- el header de telemetria reflejo el estado esperado
- los scripts y estilos del plugin aparecieron solo donde debian aparecer
- las requests auxiliares necesarias respondieron correctamente
- el admin general quedo limpio de assets residuales de VitePOS y Rewards
- las pantallas propias de cada plugin cargaron completas
- no aparecieron errores de consola relevantes en las vistas probadas

## Pruebas completadas

### 1. Frontend general: home

URL probada:

- `https://example.com/`

Resultado esperado:

- `VitePOS` bloqueado
- `Vite Rewards` bloqueado

Resultado observado:

- correcto
- telemetria confirmada con:
  - `X-KOS-VitePOS-State: Blocked-Frontend`
  - `X-KOS-ViteRewards-State: Blocked-Frontend`

Estado:

- aprobado

### 2. Frontend legitimo: cart

URL probada:

- `https://example.com/cart/`

Resultado esperado:

- `Vite Rewards` permitido
- `VitePOS` bloqueado

Resultado observado:

- correcto
- telemetria confirmada con:
  - `X-KOS-ViteRewards-State: Allowed-Frontend-Cart`
  - `X-KOS-VitePOS-State: Blocked-Frontend`
- se detectaron assets reales de Rewards en la pagina:
  - `wp-content/plugins/vite-rewards/client-assets/js/script.js`
  - `wp-content/plugins/vite-rewards/client-assets/css/style.css`
- se detectaron tambien:
  - DOM propio de Rewards presente
  - request `admin-ajax.php?action=apbd-rep-m-vite-reward-settings-user-reward-data` con `200`
- flujo funcional validado:
  - aplicacion de `1500` puntos correcta
  - generacion del cupon `reward(1500)` correcta
  - total recalculado de `$27.72` a `$22.58`

Estado:

- aprobado

### 2.1 Frontend legitimo: checkout

URL probada:

- `https://example.com/checkout/`

Resultado esperado:

- `Vite Rewards` permitido
- `VitePOS` bloqueado
- requests criticas de checkout funcionando

Resultado observado:

- correcto
- se detectaron assets reales de Rewards en la pagina:
  - `wp-content/plugins/vite-rewards/client-assets/js/script.js`
  - `wp-content/plugins/vite-rewards/client-assets/css/style.css`
- request critica de WooCommerce confirmada con `200`:
  - `?wc-ajax=update_order_review`
- en el estado actual del sitio no se detecto un widget visual independiente de Rewards en el DOM de checkout
- aun asi, la superficie quedo permitida correctamente y el flujo de recalculo de checkout siguio operativo

Estado:

- aprobado

### 3. Frontend legitimo: my account

URL probada:

- `https://example.com/account/`

Resultado esperado:

- `Vite Rewards` permitido
- `VitePOS` bloqueado

Resultado observado:

- correcto
- telemetria confirmada con:
  - `X-KOS-ViteRewards-State: Allowed-Frontend-My-Account`
  - `X-KOS-VitePOS-State: Blocked-Frontend`
- se detectaron assets reales de Rewards en la pagina

Estado:

- aprobado

### 4. Frontend legitimo: POS

URL probada:

- `https://example.com/gepos`

Condicion de prueba:

- sesion autenticada

Resultado esperado:

- `VitePOS` permitido
- `Vite Rewards` permitido como integracion embebida del POS

Resultado observado:

- correcto
- telemetria confirmada con:
  - `X-KOS-VitePOS-State: Allowed-Frontend-POS`
  - `X-KOS-ViteRewards-State: Allowed-Frontend-POS-Embedded-Rewards`
- requests auxiliares criticas respondieron `200`:
  - `wp-json/vitepos/v1/user/outlet-panel`
  - `wp-json/vitepos/v1/basic/settings`
  - `wp-json/vitepos/v1/product/categories`
  - `wp-json/vitepos/v1/product/list`
  - `wp-json/vitepos/v1/system/heart-bit`

Estado:

- aprobado

### 4.1 Frontend legitimo: POS con Rewards en uso real

URL probada:

- `https://example.com/gepos`

Condicion de prueba:

- sesion autenticada
- cliente buscado y seleccionado dentro del POS

Resultado esperado:

- Rewards sigue operativo dentro del contexto del POS
- no aparecen valores rotos como `Available Points` vacio, `Max usage` vacio, `undefined` o `NaN`

Resultado observado:

- correcto
- se selecciono el cliente `Violeta Rivas` dentro del POS
- el request `wp-json/vitepos/v1/customer/list` respondio `200`
- la respuesta del cliente devolvio valores validos para Rewards:
  - `points: 0`
  - `max_usage: 0`
- el request `wp-json/vitepos/v1/basic/settings` siguio respondiendo `200` y mantuvo `reward_settings` disponibles dentro del bootstrap del POS
- no se detectaron cadenas `undefined` ni `NaN` en el DOM tras seleccionar el cliente
- en el estado actual del sitio no se renderizo un bloque visual independiente de Rewards dentro del POS, pero los datos llegaron con valores numericos validos y sin roturas de interfaz

Estado:

- aprobado

### 5. Admin general: dashboard

URL probada:

- `https://example.com/wp-admin/index.php`

Resultado esperado:

- sin scripts ni estilos residuales de `VitePOS`
- sin scripts ni estilos residuales de `Vite Rewards`

Resultado observado:

- correcto tras la correccion final
- telemetria confirmada con stripping en admin general
- inspeccion DOM sin assets residuales de ambos plugins

Estado:

- aprobado

### 6. Admin general: pantallas adicionales

URLs probadas:

- `https://example.com/wp-admin/admin.php?page=elementor-home#/home`
- `https://example.com/wp-admin/edit.php?post_type=page`
- `https://example.com/wp-admin/upload.php`
- `https://example.com/wp-admin/admin.php?page=wc-admin&path=%2Fanalytics%2Forders`
- `https://example.com/wp-admin/admin.php?page=wc-orders`
- `https://example.com/wp-admin/plugins.php`
- `https://example.com/wp-admin/users.php`

Resultado esperado:

- admin limpio
- sin assets residuales de `VitePOS` ni `Vite Rewards`

Resultado observado:

- correcto en todas las pantallas revisadas
- `wc-admin` y `wc-orders` siguieron siendo lentas, pero sin residuos de VitePOS o Rewards

Estado:

- aprobado

### 7. Admin propio de VitePOS

URLs probadas:

- `https://example.com/wp-admin/admin.php?page=apbd-vite-pos#/`
- `https://example.com/wp-admin/admin.php?page=apbd-vite-pos#/outlet`

Resultado esperado:

- carga completa del admin de VitePOS
- `Vite Rewards` recortado fuera de su propia pantalla

Resultado observado:

- correcto
- assets presentes de VitePOS:
  - `apbd-dci-sdk-js`
  - `vitepos-admin-js`
  - `apbd-dci-sdk-vitepos_lite-css`
  - `vite-global-css-css`
  - `vitepos-admin-css`
- telemetria confirmada con:
  - `X-KOS-VitePOS-State: Allowed-Admin-Plugin-Page`
  - `X-KOS-ViteRewards-State: Hook-Stripped-Admin`

Estado:

- aprobado

### 8. Admin propio de Rewards

URL probada:

- `https://example.com/wp-admin/admin.php?page=vite-rewards`

Problema detectado durante el desarrollo:

- la pagina quedaba en blanco cuando el MU estaba activo

Causa confirmada:

- Rewards admin necesitaba assets base compartidos de `VitePOS/DCI`
- el hook-stripping de `VitePOS` seguia ejecutandose dentro de `page=vite-rewards`

Correccion aplicada:

- tratar la pagina admin real de Rewards como superficie compartida permitida para assets base de `VitePOS/DCI`

Resultado esperado tras la correccion:

- carga completa del admin de Rewards

Resultado observado:

- correcto
- telemetria confirmada con:
  - `X-KOS-ViteRewards-State: Allowed-Admin-Plugin-Page`
  - `X-KOS-VitePOS-State: Allowed-Admin-Shared-Rewards-Page`
- assets presentes:
  - `apbd-dci-sdk-js`
  - `vite-global-js-js`
  - `apbd-reward-admin-js`
  - `apbd-dci-sdk-vitepos_lite-css`
  - `vite-global-css-css`
  - `vite-rewards-lic-css`
  - `apbd-rwd-fonts-css`
  - `rwd-global-css-css`
  - `apbd-reward-admin-css`

Estado:

- aprobado

### 9. Rutas secundarias del SPA de Rewards

Rutas probadas:

- `#/reward-point-rules`
- `#/reward-points-table`
- `#/badge-list`
- `#/email-template`
- `#/settings`
- `#/shortcodes`
- `#/related-apps`
- `#/license`

Resultado esperado:

- navegacion interna funcional
- app visible en cada vista
- sin errores de consola
- XHR propios respondiendo correctamente

Resultado observado:

- correcto
- todas las rutas cambiaron y renderizaron contenido real en el contenedor del app
- no se detectaron errores de consola
- requests XHR/fetch de Rewards respondieron `200`, incluyendo:
  - `apbd-rep-m-vite-reward-rules-get-rules`
  - `apbd-rep-m-vite-reward-points-table-data`
  - `apbd-rep-m-vite-reward-badge-data`
  - `apbd-rep-m-vite-email-template-data`
  - `apbd-rep-m-vite-reward-settings-get-option`
  - `apbd-rep-m-appsbd-related-app-data`
  - `apbd-rep-m-vite-reward-pro-settings-get-lic-info`

Estado:

- aprobado

## Hallazgos importantes confirmados

- `Vite Rewards` no debe detectar callbacks por `appsbd`, porque eso rompe `VitePOS`
- una pagina admin propia de `Rewards` puede necesitar assets base compartidos de `VitePOS/DCI`
- por tanto, el hook-stripping de `VitePOS` no debe ejecutarse dentro de una pagina real de `Rewards`
- el admin general puede quedar limpio sin romper las pantallas propias de ambos plugins
- `cart` quedo validado con uso real de Rewards, incluyendo carga de assets, request auxiliar y aplicacion funcional del descuento
- `checkout` quedo validado como superficie permitida con assets reales y `wc-ajax=update_order_review` funcional, aunque en el estado actual del sitio no se observo widget visual independiente de Rewards
- el flujo real de POS con cliente seleccionado mantuvo datos validos de Rewards sin `undefined`, `NaN` ni campos vacios rotos

## Pruebas pendientes recomendadas

- validacion funcional adicional en `checkout` si el sitio llega a mostrar un widget visual independiente de Rewards en esa superficie
- validacion de menus visibles tras login en distintos perfiles si aplica
- validacion adicional en entornos multisite si el proyecto se usa en red
