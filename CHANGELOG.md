# Changelog

## 1.0.0

- Primera publicacion del MU-plugin unificado para VitePOS y Vite Rewards.
- Se incluyen variantes standalone para VitePOS y Vite Rewards.
- Se implementa deteccion dinamica para:
  - pagina real del POS
  - carrito de WooCommerce
  - checkout de WooCommerce
  - pagina base de My Account de WooCommerce
- Se implementa hook-stripping en admin para ambas familias de plugins.
- Se anade telemetria opcional por headers para pruebas.
- Se corrige la allowlist AJAX de Rewards para permitir `remove_coupon` solo cuando la request proviene de cart o checkout.
- Se corrige el caso donde una pagina admin propia de Rewards quedaba en blanco porque necesitaba assets base compartidos de `VitePOS/DCI`.
- Se anade documentacion inicial del proyecto.
- Se anade roadmap y licencia GPLv2.
