# Road Map

## Pendientes prioritarios

### 1. Compatibilidad multisite con plugins `network-active`

Problema detectado:
- Los filtros sobre `site_option_active_sitewide_plugins` pueden no detectar correctamente VitePOS o Vite Rewards cuando estan activados a nivel de red.
- En ese caso, la optimizacion puede no aplicarse aunque el plugin si este activo.

Objetivo:
- Ajustar la deteccion de plugins presentes para soportar correctamente arrays asociativos de `active_sitewide_plugins`, donde los basenames viven en las claves y no en los valores.

Impacto esperado:
- Compatibilidad real con entornos multisite.
- Comportamiento consistente entre `option_active_plugins` y `site_option_active_sitewide_plugins`.

---

### 2. Matching de rutas mas preciso

Problema detectado:
- La logica actual usa coincidencia por substring en varias superficies legitimas.
- Eso puede sobre-permitir rutas que solo comparten prefijo con la ruta real esperada.

Objetivo:
- Sustituir el matching por substring por una verificacion mas precisa basada en limites de segmento o comparacion normalizada de path base + subruta valida.

Impacto esperado:
- Menos falsos positivos.
- Allowlist mas estricta y predecible.
- Menor fragilidad frente a slugs parecidos.

---

### 3. Permisos dinamicos de Rewards en cart y checkout

Problema detectado:
- Hoy Rewards puede quedar permitido en cart y checkout aunque el propio plugin tenga deshabilitado el widget de puntos en una o ambas superficies.
- En esos casos se pierde una oportunidad adicional de reducir carga innecesaria.

Objetivo:
- Detectar si Vite Rewards tiene habilitado el widget en carrito, checkout o ambos.
- En funcion de esa configuracion, permitir o bloquear Rewards dinamicamente en esas paginas.

Impacto esperado:
- Menor carga en cart y checkout cuando Rewards no se usa ahi.
- Allowlist mas alineada con la configuracion real del plugin.
- Mejor optimizacion sin necesidad de desactivar Vite Rewards por completo.

