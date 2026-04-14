<?php
/**
 * Plugin Name: KOS Vite Suite Optimization (Unified Hybrid)
 * Plugin URI: https://kyodaionlineservices.com
 * Description: Optimizacion unificada para VitePOS y Vite Rewards. Usa bloqueo radical en frontend general y hook-stripping en admin general, preservando las superficies legitimas de cada plugin.
 * Version: 1.0.0
 * Author: Kyodai Online Services
 * Author URI: https://kyodaionlineservices.com
 * Requires PHP: 7.4
 * License: GPLv2
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Update URI: https://kyodaionlineservices.com
 *
 * Tested with:
 * - Vite Rewards for WooCommerce 1.0.8
 * - Vite Rewards Pro 1.0.5
 * - Vitepos Pro - Point of sale (POS) for WooCommerce 3.4.3
 * - Vitepos - Point of Sale (POS) for WooCommerce 3.3.4
 *
 * ------------------------------------------------------------------------
 * RESUMEN DE ARQUITECTURA
 * ------------------------------------------------------------------------
 *
 * Este MU-plugin unifica dos estrategias hibridas que ya fueron probadas
 * por separado:
 *
 * 1) VitePOS
 *    - Frontend general: bloqueo radical desde option_active_plugins.
 *    - Admin general: no bloqueo total, para que el menu exista.
 *    - Admin general: hook-stripping de callbacks pesados.
 *    - Superficies legitimas: ruta dinamica real del POS, REST de vitepos,
 *      AJAX del POS, manifest PWA, admin del POS.
 *
 * 2) Vite Rewards
 *    - Frontend general: bloqueo radical desde option_active_plugins.
 *    - Admin general: no bloqueo total, para que el menu exista.
 *    - Admin general: hook-stripping de callbacks pesados.
 *    - Superficies legitimas: cart, checkout, pagina base de My Account, POS,
 *      AJAX propio de rewards, update_order_review de WC, REST de vitepos
 *      (porque Rewards se integra con la configuracion del POS), admin de Rewards.
 *
 * ------------------------------------------------------------------------
 * REGLA CRITICA
 * ------------------------------------------------------------------------
 *
 * VitePOS y Vite Rewards comparten parte del framework AppsBD.
 * Por eso:
 *
 * - Para VitePOS si usamos deteccion por appsbd en callbacks.
 * - Para Vite Rewards no usamos appsbd en callbacks.
 *
 * Si Rewards usara appsbd como criterio de hook-stripping, romperia estilos
 * y scripts de VitePOS, que fue un bug real ya detectado en pruebas.
 *
 * @package KOS\ViteSuiteOptimization
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ========================================================================
// HELPERS COMUNES
// ========================================================================

/**
 * Devuelve la REQUEST_URI actual.
 *
 * @return string
 */
function kos_vs_uri() {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw REQUEST_URI is only normalized for internal routing decisions.
	return isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
}

/**
 * Devuelve el path de la REQUEST_URI actual.
 *
 * @return string
 */
function kos_vs_path() {
	return (string) wp_parse_url( kos_vs_uri(), PHP_URL_PATH );
}

/**
 * Normaliza un path para comparaciones internas.
 *
 * @param string $path Path a normalizar.
 *
 * @return string
 */
function kos_vs_normalize_path( $path ) {
	$path = (string) $path;

	if ( '' === $path || '/' === $path ) {
		return $path;
	}

	return untrailingslashit( $path );
}

/**
 * Resuelve de forma segura el path de una pagina durante bootstrap temprano.
 *
 * @param int $page_id ID de la pagina.
 *
 * @return string
 */
function kos_vs_get_page_path_early( $page_id ) {
	$page_id = absint( $page_id );

	if ( $page_id <= 0 ) {
		return '';
	}

	$page_uri = get_page_uri( $page_id );

	if ( is_string( $page_uri ) && '' !== $page_uri ) {
		return kos_vs_normalize_path( '/' . ltrim( $page_uri, '/' ) );
	}

	$post = get_post( $page_id );

	if ( $post instanceof \WP_Post && ! empty( $post->post_name ) ) {
		return kos_vs_normalize_path( '/' . ltrim( (string) $post->post_name, '/' ) );
	}

	return '';
}

/**
 * Resuelve el path de una pagina guardada en una opcion.
 *
 * @param string $option_name Nombre de la opcion.
 *
 * @return string
 */
function kos_vs_get_option_page_path_early( $option_name ) {
	$page_id = absint( get_option( $option_name, 0 ) );

	if ( $page_id <= 0 ) {
		return '';
	}

	return kos_vs_get_page_path_early( $page_id );
}

/**
 * Lee una variable del request de forma segura para clasificacion interna.
 *
 * @param string $key Clave del request.
 *
 * @return string
 */
function kos_vs_request_key( $key ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only request classification helper.
	if ( ! isset( $_REQUEST[ $key ] ) ) {
		return '';
	}

	$value = sanitize_key( wp_unslash( $_REQUEST[ $key ] ) );
	// phpcs:enable

	return $value;
}

/**
 * Lee una variable GET de forma segura para clasificacion interna.
 *
 * @param string $key Clave del query string.
 *
 * @return string
 */
function kos_vs_query_key( $key ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin page classification helper.
	if ( ! isset( $_GET[ $key ] ) ) {
		return '';
	}

	$value = sanitize_key( wp_unslash( $_GET[ $key ] ) );
	// phpcs:enable

	return $value;
}

/**
 * Comprueba si el path contiene alguna de las rutas permitidas.
 *
 * @param string $path          Path actual.
 * @param array  $allowed_paths Rutas permitidas.
 *
 * @return bool
 */
function kos_vs_path_contains_any( $path, $allowed_paths ) {
	$path = kos_vs_normalize_path( $path );

	foreach ( $allowed_paths as $allowed_path ) {
		$allowed_path = kos_vs_normalize_path( $allowed_path );

		if ( false !== strpos( $path, $allowed_path ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Devuelve el path frontend real del POS configurado en VitePOS.
 *
 * @return string
 */
function kos_vs_get_vitepos_frontend_path() {
	static $path = null;

	if ( null !== $path ) {
		return $path;
	}

	$settings = get_option( 'apbd-vite-pos_o_pos_settings', array() );
	$path     = '';

	if ( ! is_array( $settings ) ) {
		return $path;
	}

	$pos_link_mode = '';

	if ( isset( $settings['POS_link'] ) ) {
		$pos_link_mode = strtolower( sanitize_key( (string) $settings['POS_link'] ) );
	}

	$pos_url = '';

	if ( '' === $pos_link_mode ) {
		$pos_url = site_url( 'vitepos' );
	} elseif ( 'page' === $pos_link_mode ) {
		$pos_page = isset( $settings['pos_page'] ) ? absint( $settings['pos_page'] ) : 0;

		if ( $pos_page > 0 ) {
			$path = kos_vs_get_page_path_early( $pos_page );
			return $path;
		}
	}

	if ( '' === $pos_url ) {
		return $path;
	}

	$resolved_path = wp_parse_url( $pos_url, PHP_URL_PATH );
	$path          = kos_vs_normalize_path( (string) $resolved_path );

	return $path;
}

/**
 * Rutas frontend permitidas para VitePOS.
 *
 * @return array
 */
function kos_vs_vitepos_allowed_paths() {
	$paths    = array();
	$pos_path = kos_vs_get_vitepos_frontend_path();

	if ( '' !== $pos_path ) {
		$paths[] = $pos_path;
	}

	return apply_filters( 'kos_vs_vitepos_allowed_paths', $paths );
}

/**
 * Rutas frontend permitidas para Vite Rewards.
 *
 * @return array
 */
function kos_vs_rewards_allowed_paths() {
	$paths = array();

	$cart_path = kos_vs_get_option_page_path_early( 'woocommerce_cart_page_id' );

	if ( '' !== $cart_path ) {
		$paths['cart'] = $cart_path;
	}

	$checkout_path = kos_vs_get_option_page_path_early( 'woocommerce_checkout_page_id' );

	if ( '' !== $checkout_path ) {
		$paths['checkout'] = $checkout_path;
	}

	$myaccount_path = kos_vs_get_option_page_path_early( 'woocommerce_myaccount_page_id' );

	if ( '' !== $myaccount_path ) {
		$paths['account'] = $myaccount_path;
	}

	$pos_path = kos_vs_get_vitepos_frontend_path();

	if ( '' !== $pos_path ) {
		$paths['pos'] = $pos_path;
	}

	return apply_filters( 'kos_vs_rewards_allowed_paths', $paths );
}

/**
 * Determina si el path actual pertenece a una superficie frontend legitima de Rewards.
 *
 * @param string $path Path actual.
 *
 * @return string
 */
function kos_vs_get_rewards_frontend_surface( $path ) {
	$path          = kos_vs_normalize_path( $path );
	$allowed_paths = kos_vs_rewards_allowed_paths();

	foreach ( $allowed_paths as $surface => $allowed_path ) {
		$allowed_path = kos_vs_normalize_path( $allowed_path );

		if ( '' !== $allowed_path && false !== strpos( $path, $allowed_path ) ) {
			return (string) $surface;
		}
	}

	return '';
}

/**
 * Detecta si un AJAX de Rewards proviene de cart o checkout.
 *
 * @return string
 */
function kos_vs_get_rewards_ajax_origin_surface() {
	$referer = '';

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only AJAX origin classification.
	if ( isset( $_REQUEST['_wp_http_referer'] ) && is_string( $_REQUEST['_wp_http_referer'] ) ) {
		$referer = esc_url_raw( wp_unslash( $_REQUEST['_wp_http_referer'] ) );
	} elseif ( isset( $_SERVER['HTTP_REFERER'] ) && is_string( $_SERVER['HTTP_REFERER'] ) ) {
		$referer = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
	}
	// phpcs:enable

	if ( '' === $referer ) {
		return '';
	}

	$referer_path = (string) wp_parse_url( $referer, PHP_URL_PATH );
	$surface      = kos_vs_get_rewards_frontend_surface( $referer_path );

	if ( 'cart' === $surface || 'checkout' === $surface ) {
		return $surface;
	}

	return '';
}

/**
 * Registra fallos de reflexion solo en entornos de debug.
 *
 * @param string               $context Contexto logico.
 * @param \ReflectionException $e       Excepcion capturada.
 *
 * @return void
 */
function kos_vs_maybe_log_reflection_exception( $context, \ReflectionException $e ) {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( 'KOS Vite Suite [' . $context . '] ReflectionException: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

/**
 * Comprueba si un texto contiene alguno de los tokens indicados.
 *
 * @param string $value  Texto a revisar.
 * @param array  $tokens Tokens a comparar.
 *
 * @return bool
 */
function kos_vs_string_matches_tokens( $value, $tokens ) {
	$value = strtolower( (string) $value );

	if ( '' === $value ) {
		return false;
	}

	foreach ( $tokens as $token ) {
		if ( false !== strpos( $value, strtolower( (string) $token ) ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Intenta obtener el archivo fuente de un callback para clasificacion.
 *
 * @param callable $callable_fn Callback interno.
 * @param string   $context     Contexto logico de logging.
 *
 * @return string
 */
function kos_vs_get_callback_source_file( $callable_fn, $context ) {
	try {
		if ( is_array( $callable_fn ) && isset( $callable_fn[0], $callable_fn[1] ) ) {
			$ref = new \ReflectionMethod( $callable_fn[0], (string) $callable_fn[1] );
			return strtolower( (string) $ref->getFileName() );
		}

		if ( is_string( $callable_fn ) || $callable_fn instanceof \Closure ) {
			$ref = new \ReflectionFunction( $callable_fn );
			return strtolower( (string) $ref->getFileName() );
		}
	} catch ( \ReflectionException $e ) {
		kos_vs_maybe_log_reflection_exception( $context, $e );
	}

	return '';
}

/**
 * Retira assets admin ya encolados o registrados segun tokens de handle/src.
 *
 * @param \WP_Dependencies|null $registry Registry de scripts o estilos.
 * @param array                 $tokens   Tokens de deteccion.
 *
 * @return int
 */
function kos_vs_strip_admin_registry_assets( $registry, $tokens ) {
	$removed = 0;

	if ( ! $registry instanceof \WP_Dependencies ) {
		return $removed;
	}

	$handles = array_unique(
		array_merge(
			array_keys( (array) $registry->registered ),
			(array) $registry->queue
		)
	);

	foreach ( $handles as $handle ) {
		$registered = isset( $registry->registered[ $handle ] ) ? $registry->registered[ $handle ] : null;
		$src        = $registered && isset( $registered->src ) ? (string) $registered->src : '';

		if ( ! kos_vs_string_matches_tokens( (string) $handle, $tokens ) && ! kos_vs_string_matches_tokens( $src, $tokens ) ) {
			continue;
		}

		if ( method_exists( $registry, 'dequeue' ) ) {
			$registry->dequeue( $handle );
		}

		if ( method_exists( $registry, 'remove' ) ) {
			$registry->remove( $handle );
		}

		++$removed;
	}

	return $removed;
}

/**
 * Indica si la telemetria por headers esta habilitada.
 *
 * @return bool
 */
function kos_vs_debug_headers_enabled() {
	return defined( 'KOS_VITE_SUITE_DEBUG_HEADERS' ) && KOS_VITE_SUITE_DEBUG_HEADERS;
}

/**
 * Registra headers de telemetria para depuracion funcional.
 *
 * @param string $suite  Suite logica.
 * @param string $state  Estado clasificado.
 * @param string $detail Detalle opcional.
 *
 * @return void
 */
function kos_vs_emit_debug_header( $suite, $state, $detail = '' ) {
	global $kos_vs_debug_headers;

	if ( ! kos_vs_debug_headers_enabled() ) {
		return;
	}

	if ( ! is_array( $kos_vs_debug_headers ) ) {
		$kos_vs_debug_headers = array();
	}

	$kos_vs_debug_headers['X-KOS-MU-Plugin']              = 'Vite-Suite-Unified';
	$kos_vs_debug_headers[ 'X-KOS-' . $suite . '-State' ] = $state;

	if ( '' !== $detail && ! isset( $kos_vs_debug_headers[ 'X-KOS-' . $suite . '-Detail' ] ) ) {
		$kos_vs_debug_headers[ 'X-KOS-' . $suite . '-Detail' ] = $detail;
	}
}

/**
 * Emite al final los headers de depuracion previamente registrados.
 *
 * @return void
 */
function kos_vs_send_debug_headers() {
	global $kos_vs_debug_headers;

	if ( ! kos_vs_debug_headers_enabled() || headers_sent() || empty( $kos_vs_debug_headers ) || ! is_array( $kos_vs_debug_headers ) ) {
		return;
	}

	foreach ( $kos_vs_debug_headers as $header_name => $header_value ) {
		header( $header_name . ': ' . $header_value );
	}

	$kos_vs_debug_headers = array();
}

add_action( 'send_headers', 'kos_vs_send_debug_headers', 999 );
add_action( 'admin_init', 'kos_vs_send_debug_headers', 999 );
add_action( 'admin_head', 'kos_vs_send_debug_headers', 1 );

/**
 * Comprueba si la request actual es admin o login.
 *
 * @return bool
 */
function kos_vs_is_admin_like_request() {
	$uri = kos_vs_uri();
	return false !== strpos( $uri, '/wp-admin/' ) || false !== strpos( $uri, '/wp-login.php' );
}

/**
 * Comprueba si estamos en CLI o Cron.
 *
 * @return bool
 */
function kos_vs_is_system_request() {
	return ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON );
}

/**
 * Determina si el array de plugins activos esta indexado asociativamente.
 *
 * @param array $plugins Lista de plugins.
 *
 * @return bool
 */
function kos_vs_is_assoc_plugins_array( $plugins ) {
	return ! empty( $plugins ) && 0 !== array_keys( $plugins )[0];
}

/**
 * Busca si alguno de los basenames objetivo esta presente en la lista de plugins.
 *
 * @param array $plugins Lista de plugins.
 * @param array $targets Basenames objetivo.
 *
 * @return bool
 */
function kos_vs_plugins_present( $plugins, $targets ) {
	$is_assoc = kos_vs_is_assoc_plugins_array( $plugins );

	if ( $is_assoc ) {
		foreach ( $plugins as $basename => $value ) {
			unset( $value );
			if ( in_array( (string) $basename, $targets, true ) ) {
				return true;
			}
		}

		return false;
	}

	foreach ( $plugins as $basename ) {
		if ( in_array( (string) $basename, $targets, true ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Elimina basenames objetivo del array de plugins activos.
 *
 * @param array  $plugins        Lista original.
 * @param array  $targets        Basenames a remover.
 * @param string $suite_slug     Slug logico de la suite.
 * @param string $zone           Zona de bloqueo.
 * @param bool   $is_cached_call Si es llamada desde cache.
 *
 * @return array
 */
function kos_vs_strip_plugins( $plugins, $targets, $suite_slug, $zone, $is_cached_call = false ) {
	$cleaned  = array();
	$removed  = array();
	$is_assoc = kos_vs_is_assoc_plugins_array( $plugins );

	foreach ( $plugins as $key => $value ) {
		$basename = $is_assoc ? $key : $value;

		if ( in_array( (string) $basename, $targets, true ) ) {
			$removed[] = (string) $basename;
		} elseif ( $is_assoc ) {
			$cleaned[ $key ] = $value;
		} else {
			$cleaned[] = $value;
		}
	}

	if ( ! empty( $removed ) && ! $is_cached_call ) {
		kos_vs_emit_debug_header( $suite_slug, 'Blocked-' . $zone, implode( ', ', $removed ) );
	}

	return $cleaned;
}

// ========================================================================
// VITEPOS - FASE 1: BLOQUEO RADICAL EN FRONTEND GENERAL
// ========================================================================

add_filter( 'option_active_plugins', 'kos_vs_vitepos_filter' );
add_filter( 'site_option_active_sitewide_plugins', 'kos_vs_vitepos_filter' );

/**
 * Filtra VitePOS del array de plugins activos solo cuando la request
 * no pertenece al ecosistema legitimo del POS.
 *
 * @param array $plugins Lista de plugins.
 *
 * @return array
 */
function kos_vs_vitepos_filter( $plugins ) {
	static $cached = null;

	if ( ! is_array( $plugins ) ) {
		return $plugins;
	}

	$targets = array(
		'vitepos-lite/vitepos-lite.php',
		'vitepos/vitepos.php',
	);

	if ( ! kos_vs_plugins_present( $plugins, $targets ) ) {
		return $plugins;
	}

	if ( null !== $cached ) {
		return 'block' === $cached
			? kos_vs_strip_plugins( $plugins, $targets, 'VitePOS', 'Cached', true )
			: $plugins;
	}

	if ( kos_vs_is_system_request() ) {
		$cached = 'allow';
		return $plugins;
	}

	$uri    = kos_vs_uri();
	$path   = kos_vs_path();
	$action = kos_vs_request_key( 'action' );

	if ( false !== strpos( $uri, 'admin-ajax.php' ) ) {
		if ( 0 === strpos( $action, 'apbd-vite-pos' ) || 0 === strpos( $action, 'vtp_' ) ) {
			kos_vs_emit_debug_header( 'VitePOS', 'Allowed-AJAX-VitePOS' );
			$cached = 'allow';
			return $plugins;
		}

		$cached = 'block';
		return kos_vs_strip_plugins( $plugins, $targets, 'VitePOS', 'AJAX', false );
	}

	if ( kos_vs_is_admin_like_request() ) {
		kos_vs_emit_debug_header( 'VitePOS', 'Allowed-Admin' );
		$cached = 'allow';
		return $plugins;
	}

	if ( false !== strpos( $uri, 'wp-json/vitepos/' ) || false !== strpos( $uri, 'rest_route=/vitepos/' ) ) {
		kos_vs_emit_debug_header( 'VitePOS', 'Allowed-REST-VitePOS' );
		$cached = 'allow';
		return $plugins;
	}

	if ( kos_vs_path_contains_any( $path, kos_vs_vitepos_allowed_paths() ) ) {
		kos_vs_emit_debug_header( 'VitePOS', 'Allowed-Frontend-POS' );
		$cached = 'allow';
		return $plugins;
	}

	if ( false !== strpos( $uri, 'apbd_vt_manifest' ) ) {
		kos_vs_emit_debug_header( 'VitePOS', 'Allowed-Manifest-VitePOS' );
		$cached = 'allow';
		return $plugins;
	}

	$cached = 'block';
	return kos_vs_strip_plugins( $plugins, $targets, 'VitePOS', 'Frontend', false );
}

// ========================================================================
// VITEPOS - FASE 2: HOOK-STRIPPING EN ADMIN GENERAL
// ========================================================================

/**
 * Determina si la request admin actual es una pantalla real del POS.
 *
 * @return bool
 */
function kos_vs_is_vitepos_admin_page() {
	if ( ! is_admin() || wp_doing_ajax() ) {
		return false;
	}

	if ( isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection.
		$page = kos_vs_query_key( 'page' );

		if ( 0 === strpos( $page, 'apbd-vite-pos' ) || false !== strpos( $page, 'vitepos' ) ) {
			return true;
		}
	}

	return false;
}

add_action( 'admin_enqueue_scripts', 'kos_vs_strip_vitepos_admin_assets', 9999 );
add_action( 'admin_print_scripts', 'kos_vs_strip_vitepos_admin_assets_late', 9999 );

/**
 * Quita callbacks de VitePOS en admin general, pero nunca en paginas reales del POS.
 *
 * @return void
 */
function kos_vs_strip_vitepos_admin_assets() {
	if ( kos_vs_is_vitepos_admin_page() ) {
		kos_vs_emit_debug_header( 'VitePOS', 'Allowed-Admin-Plugin-Page' );
		return;
	}

	if ( kos_vs_is_rewards_admin_page() ) {
		kos_vs_emit_debug_header( 'VitePOS', 'Allowed-Admin-Shared-Rewards-Page' );
		return;
	}

	global $wp_filter, $wp_scripts, $wp_styles;

	$removed_count = 0;

	if ( isset( $wp_filter['admin_enqueue_scripts'] ) && is_a( $wp_filter['admin_enqueue_scripts'], 'WP_Hook' ) ) {
		foreach ( $wp_filter['admin_enqueue_scripts']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $id => $callback ) {
				if ( kos_vs_is_vitepos_callback( $callback ) ) {
					unset( $wp_filter['admin_enqueue_scripts']->callbacks[ $priority ][ $id ] );
					++$removed_count;
				}
			}
		}
	}

	if ( isset( $wp_filter['admin_print_styles'] ) && is_a( $wp_filter['admin_print_styles'], 'WP_Hook' ) ) {
		foreach ( $wp_filter['admin_print_styles']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $id => $callback ) {
				if ( kos_vs_is_vitepos_callback( $callback ) ) {
					unset( $wp_filter['admin_print_styles']->callbacks[ $priority ][ $id ] );
					++$removed_count;
				}
			}
		}
	}

	$removed_count += kos_vs_strip_admin_registry_assets( $wp_scripts, array( 'vitepos', 'appsbd', 'apbd', 'dci' ) );
	$removed_count += kos_vs_strip_admin_registry_assets( $wp_styles, array( 'vitepos', 'appsbd', 'apbd', 'dci' ) );

	if ( $removed_count > 0 ) {
		kos_vs_emit_debug_header( 'VitePOS', 'Hook-Stripped-Admin', (string) $removed_count );
	} else {
		kos_vs_emit_debug_header( 'VitePOS', 'Allowed-Admin-General' );
	}
}

/**
 * Segunda pasada tardia para sacar scripts de VitePOS que entren despues.
 *
 * @return void
 */
function kos_vs_strip_vitepos_admin_assets_late() {
	if ( kos_vs_is_vitepos_admin_page() ) {
		return;
	}

	if ( kos_vs_is_rewards_admin_page() ) {
		return;
	}

	global $wp_filter, $wp_scripts;

	$removed_count = 0;

	if ( isset( $wp_filter['admin_print_scripts'] ) && is_a( $wp_filter['admin_print_scripts'], 'WP_Hook' ) ) {
		foreach ( $wp_filter['admin_print_scripts']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $id => $callback ) {
				if ( kos_vs_is_vitepos_callback( $callback ) ) {
					unset( $wp_filter['admin_print_scripts']->callbacks[ $priority ][ $id ] );
					++$removed_count;
				}
			}
		}
	}

	$removed_count += kos_vs_strip_admin_registry_assets( $wp_scripts, array( 'vitepos', 'appsbd', 'apbd', 'dci' ) );

	if ( $removed_count > 0 ) {
		kos_vs_emit_debug_header( 'VitePOS', 'Hook-Stripped-Admin-Late', (string) $removed_count );
	}
}

/**
 * Determina si un callback pertenece al ecosistema de VitePOS.
 *
 * @param array $callback Callback de WP_Hook.
 *
 * @return bool
 */
function kos_vs_is_vitepos_callback( $callback ) {
	if ( ! isset( $callback['function'] ) ) {
		return false;
	}

	$fn = $callback['function'];

	if ( is_string( $fn ) && kos_vs_string_matches_tokens( $fn, array( 'vitepos', 'appsbd', 'apbd' ) ) ) {
		return true;
	}

	if ( is_array( $fn ) && isset( $fn[0], $fn[1] ) ) {
		$class_name = is_object( $fn[0] ) ? get_class( $fn[0] ) : (string) $fn[0];
		$method     = (string) $fn[1];

		if ( kos_vs_string_matches_tokens( $class_name, array( 'vitepos', 'appsbd', 'apbd' ) ) || kos_vs_string_matches_tokens( $method, array( 'vitepos', 'appsbd', 'apbd' ) ) ) {
			return true;
		}
	}

	$file = kos_vs_get_callback_source_file( $fn, 'vitepos-callback' );

	if ( kos_vs_string_matches_tokens( $file, array( 'vitepos', 'appsbd', 'apbd' ) ) ) {
		return true;
	}

	return false;
}

// ========================================================================
// VITE REWARDS - FASE 1: BLOQUEO RADICAL EN FRONTEND GENERAL
// ========================================================================

add_filter( 'option_active_plugins', 'kos_vs_rewards_filter', 11 );
add_filter( 'site_option_active_sitewide_plugins', 'kos_vs_rewards_filter', 11 );

/**
 * Filtra Vite Rewards del array de plugins activos solo cuando la request
 * no pertenece a una superficie legitima del plugin.
 *
 * Importante:
 * - Admin nunca se bloquea por completo.
 * - Cart, checkout, pagina base de My Account y POS quedan permitidos.
 * - Se permiten requests auxiliares ya identificadas en pruebas reales.
 *
 * @param array $plugins Lista de plugins.
 *
 * @return array
 */
function kos_vs_rewards_filter( $plugins ) {
	static $cached = null;

	if ( ! is_array( $plugins ) ) {
		return $plugins;
	}

	$targets = array(
		'vite-rewards/vite-rewards.php',
		'vite-rewards-pro/vite-rewards-pro.php',
	);

	if ( ! kos_vs_plugins_present( $plugins, $targets ) ) {
		return $plugins;
	}

	if ( null !== $cached ) {
		return 'block' === $cached
			? kos_vs_strip_plugins( $plugins, $targets, 'ViteRewards', 'Cached', true )
			: $plugins;
	}

	if ( kos_vs_is_system_request() ) {
		$cached = 'allow';
		return $plugins;
	}

	$uri    = kos_vs_uri();
	$path   = kos_vs_path();
	$action = kos_vs_request_key( 'action' );

	if ( false !== strpos( $uri, 'admin-ajax.php' ) ) {
		if ( 0 === strpos( $action, 'apbd-rep' ) ) {
			kos_vs_emit_debug_header( 'ViteRewards', 'Allowed-AJAX-ViteRewards' );
			$cached = 'allow';
			return $plugins;
		}

		if ( 'remove_coupon' === $action ) {
			$ajax_origin_surface = kos_vs_get_rewards_ajax_origin_surface();

			if ( 'cart' === $ajax_origin_surface ) {
				kos_vs_emit_debug_header( 'ViteRewards', 'Allowed-AJAX-Remove-Coupon-Cart' );
				$cached = 'allow';
				return $plugins;
			}

			if ( 'checkout' === $ajax_origin_surface ) {
				kos_vs_emit_debug_header( 'ViteRewards', 'Allowed-AJAX-Remove-Coupon-Checkout' );
				$cached = 'allow';
				return $plugins;
			}
		}

		$cached = 'block';
		return kos_vs_strip_plugins( $plugins, $targets, 'ViteRewards', 'AJAX', false );
	}

	if ( kos_vs_is_admin_like_request() ) {
		kos_vs_emit_debug_header( 'ViteRewards', 'Allowed-Admin' );
		$cached = 'allow';
		return $plugins;
	}

	$frontend_surface = kos_vs_get_rewards_frontend_surface( $path );

	if ( '' !== $frontend_surface ) {
		if ( 'cart' === $frontend_surface ) {
			kos_vs_emit_debug_header( 'ViteRewards', 'Allowed-Frontend-Cart' );
		} elseif ( 'checkout' === $frontend_surface ) {
			kos_vs_emit_debug_header( 'ViteRewards', 'Allowed-Frontend-Checkout' );
		} elseif ( 'account' === $frontend_surface ) {
			kos_vs_emit_debug_header( 'ViteRewards', 'Allowed-Frontend-My-Account' );
		} else {
			kos_vs_emit_debug_header( 'ViteRewards', 'Allowed-Frontend-POS-Embedded-Rewards' );
		}
		$cached = 'allow';
		return $plugins;
	}

	if ( false !== strpos( $uri, 'wc-ajax=update_order_review' ) ) {
		kos_vs_emit_debug_header( 'ViteRewards', 'Allowed-WC-AJAX-Update-Order-Review' );
		$cached = 'allow';
		return $plugins;
	}

	if ( false !== strpos( $uri, '/wp-json/vitepos/' ) || false !== strpos( $uri, 'rest_route=/vitepos/' ) ) {
		kos_vs_emit_debug_header( 'ViteRewards', 'Allowed-REST-VitePOS' );
		$cached = 'allow';
		return $plugins;
	}

	if ( false !== strpos( $uri, '/wp-json/' ) || false !== strpos( $uri, 'rest_route=' ) ) {
		$cached = 'block';
		return kos_vs_strip_plugins( $plugins, $targets, 'ViteRewards', 'REST', false );
	}

	$cached = 'block';
	return kos_vs_strip_plugins( $plugins, $targets, 'ViteRewards', 'Frontend', false );
}

// ========================================================================
// VITE REWARDS - FASE 2: HOOK-STRIPPING EN ADMIN GENERAL
// ========================================================================

/**
 * Determina si la request admin actual es una pantalla real de Rewards.
 *
 * @return bool
 */
function kos_vs_is_rewards_admin_page() {
	if ( ! is_admin() || wp_doing_ajax() ) {
		return false;
	}

	if ( isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection.
		$page = kos_vs_query_key( 'page' );

		if ( 0 === strpos( $page, 'vite-rewards' ) ) {
			return true;
		}
	}

	return false;
}

add_action( 'admin_enqueue_scripts', 'kos_vs_strip_rewards_admin_assets', 10000 );

/**
 * Quita callbacks de Rewards en admin general, pero nunca en paginas reales de Rewards.
 *
 * @return void
 */
function kos_vs_strip_rewards_admin_assets() {
	if ( kos_vs_is_rewards_admin_page() ) {
		kos_vs_emit_debug_header( 'ViteRewards', 'Allowed-Admin-Plugin-Page' );
		return;
	}

	global $wp_filter, $wp_scripts, $wp_styles;

	$removed_count = 0;

	if ( isset( $wp_filter['admin_enqueue_scripts'] ) && is_a( $wp_filter['admin_enqueue_scripts'], 'WP_Hook' ) ) {
		foreach ( $wp_filter['admin_enqueue_scripts']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $id => $callback ) {
				if ( kos_vs_is_rewards_callback( $callback ) ) {
					unset( $wp_filter['admin_enqueue_scripts']->callbacks[ $priority ][ $id ] );
					++$removed_count;
				}
			}
		}
	}

	if ( isset( $wp_filter['admin_print_styles'] ) && is_a( $wp_filter['admin_print_styles'], 'WP_Hook' ) ) {
		foreach ( $wp_filter['admin_print_styles']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $id => $callback ) {
				if ( kos_vs_is_rewards_callback( $callback ) ) {
					unset( $wp_filter['admin_print_styles']->callbacks[ $priority ][ $id ] );
					++$removed_count;
				}
			}
		}
	}

	$removed_count += kos_vs_strip_admin_registry_assets( $wp_scripts, array( 'reward', 'vite_reward', 'vite-reward', 'vite_rewards' ) );
	$removed_count += kos_vs_strip_admin_registry_assets( $wp_styles, array( 'reward', 'vite_reward', 'vite-reward', 'vite_rewards' ) );

	if ( $removed_count > 0 ) {
		kos_vs_emit_debug_header( 'ViteRewards', 'Hook-Stripped-Admin', (string) $removed_count );
	} else {
		kos_vs_emit_debug_header( 'ViteRewards', 'Allowed-Admin-General' );
	}
}

/**
 * Determina si un callback pertenece al ecosistema de Vite Rewards.
 *
 * IMPORTANTE:
 * Aqui no usamos appsbd como criterio.
 *
 * @param array $callback Callback de WP_Hook.
 *
 * @return bool
 */
function kos_vs_is_rewards_callback( $callback ) {
	if ( ! isset( $callback['function'] ) ) {
		return false;
	}

	$fn = $callback['function'];

	if ( is_string( $fn ) && kos_vs_string_matches_tokens( $fn, array( 'reward', 'vite_reward', 'vite-reward', 'vite_rewards' ) ) ) {
		return true;
	}

	if ( is_array( $fn ) && isset( $fn[0], $fn[1] ) ) {
		$class_name = is_object( $fn[0] ) ? get_class( $fn[0] ) : (string) $fn[0];
		$method     = (string) $fn[1];

		if ( kos_vs_string_matches_tokens( $class_name, array( 'reward', 'vite_reward', 'vite-reward', 'vite_rewards' ) ) || kos_vs_string_matches_tokens( $method, array( 'reward', 'vite_reward', 'vite-reward', 'vite_rewards' ) ) ) {
			return true;
		}
	}

	$file = kos_vs_get_callback_source_file( $fn, 'rewards-callback' );

	if ( kos_vs_string_matches_tokens( $file, array( 'reward', 'vite_reward', 'vite-reward', 'vite_rewards' ) ) ) {
		return true;
	}

	return false;
}
