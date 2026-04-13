<?php
/**
 * Plugin Name: KOS VitePOS Optimization (Hybrid v6)
 * Plugin URI: https://kyodaionlineservices.com
 * Description: Bloqueo radical de VitePOS en frontend general + hook-stripping en admin general. El POS funciona completo en sus rutas reales.
 * Version: 6.0.1
 * Author: Kyodai Online Services
 * Author URI: https://kyodaionlineservices.com
 * Requires PHP: 7.4
 * License: GPLv2
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Update URI: https://kyodaionlineservices.com
 *
 * Tested with:
 * - Vitepos Pro - Point of sale (POS) for WooCommerce 3.4.3
 * - Vitepos - Point of Sale (POS) for WooCommerce 3.3.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Indica si la telemetría por headers está habilitada.
 *
 * @return bool
 */
function kos_hybrid_v6_debug_headers_enabled() {
	return defined( 'KOS_VITE_SUITE_DEBUG_HEADERS' ) && KOS_VITE_SUITE_DEBUG_HEADERS;
}

/**
 * Emite headers de telemetría para depuración funcional.
 *
 * @param string $state  Estado clasificado.
 * @param string $detail Detalle adicional opcional.
 *
 * @return void
 */
function kos_hybrid_v6_emit_debug_header( $state, $detail = '' ) {
	global $kos_hybrid_v6_debug_headers;

	if ( ! kos_hybrid_v6_debug_headers_enabled() ) {
		return;
	}

	if ( ! is_array( $kos_hybrid_v6_debug_headers ) ) {
		$kos_hybrid_v6_debug_headers = array();
	}

	$kos_hybrid_v6_debug_headers['X-KOS-MU-Plugin']     = 'Hybrid-v6';
	$kos_hybrid_v6_debug_headers['X-KOS-VitePOS-State'] = $state;

	if ( '' !== $detail && ! isset( $kos_hybrid_v6_debug_headers['X-KOS-VitePOS-Detail'] ) ) {
		$kos_hybrid_v6_debug_headers['X-KOS-VitePOS-Detail'] = $detail;
	}
}

/**
 * Emite al final los headers de depuración previamente registrados.
 *
 * @return void
 */
function kos_hybrid_v6_send_debug_headers() {
	global $kos_hybrid_v6_debug_headers;

	if ( ! kos_hybrid_v6_debug_headers_enabled() || headers_sent() || empty( $kos_hybrid_v6_debug_headers ) || ! is_array( $kos_hybrid_v6_debug_headers ) ) {
		return;
	}

	foreach ( $kos_hybrid_v6_debug_headers as $header_name => $header_value ) {
		header( $header_name . ': ' . $header_value );
	}

	$kos_hybrid_v6_debug_headers = array();
}

add_action( 'send_headers', 'kos_hybrid_v6_send_debug_headers', 999 );
add_action( 'admin_init', 'kos_hybrid_v6_send_debug_headers', 999 );

/**
 * Normaliza un path para comparaciones internas.
 *
 * @param string $path Path a normalizar.
 *
 * @return string
 */
function kos_hybrid_v6_normalize_path( $path ) {
	$path = (string) $path;

	if ( '' === $path || '/' === $path ) {
		return $path;
	}

	return untrailingslashit( $path );
}

/**
 * Resuelve de forma segura el path de una página durante bootstrap temprano.
 *
 * @param int $page_id ID de la página.
 *
 * @return string
 */
function kos_hybrid_v6_get_page_path_early( $page_id ) {
	$page_id = absint( $page_id );

	if ( $page_id <= 0 ) {
		return '';
	}

	$page_uri = get_page_uri( $page_id );

	if ( is_string( $page_uri ) && '' !== $page_uri ) {
		return kos_hybrid_v6_normalize_path( '/' . ltrim( $page_uri, '/' ) );
	}

	$post = get_post( $page_id );

	if ( $post instanceof \WP_Post && ! empty( $post->post_name ) ) {
		return kos_hybrid_v6_normalize_path( '/' . ltrim( (string) $post->post_name, '/' ) );
	}

	return '';
}

/**
 * Resuelve el path real del POS desde la configuración nativa de VitePOS.
 *
 * @return string
 */
function kos_hybrid_v6_get_vitepos_path() {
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
			$path = kos_hybrid_v6_get_page_path_early( $pos_page );
			return $path;
		}
	}

	if ( '' === $pos_url ) {
		return $path;
	}

	$resolved_path = wp_parse_url( $pos_url, PHP_URL_PATH );
	$path          = kos_hybrid_v6_normalize_path( (string) $resolved_path );

	return $path;
}

// =========================================================================
// FASE 1: Bloqueo radical vía option_active_plugins (solo frontend general)
// =========================================================================
add_filter( 'option_active_plugins', 'kos_hybrid_v6_filter' );
add_filter( 'site_option_active_sitewide_plugins', 'kos_hybrid_v6_filter' );

/**
 * Elimina VitePOS del array de plugins activos SOLO en requests de frontend
 * que no pertenecen al ecosistema POS. En admin NUNCA bloquea (el menú debe registrarse).
 *
 * @param array $plugins Lista de plugins activos.
 *
 * @return array Lista filtrada o intacta.
 */
function kos_hybrid_v6_filter( $plugins ) {
	static $cached = null;

	if ( ! is_array( $plugins ) ) {
		return $plugins;
	}

	// Verificar que VitePOS esté en el array.
	$has_vitepos = false;
	foreach ( $plugins as $p ) {
		$basename = is_string( $p ) ? $p : (string) $p;
		if ( false !== strpos( strtolower( $basename ), 'vitepos' ) ) {
			$has_vitepos = true;
			break;
		}
	}

	if ( ! $has_vitepos ) {
		return $plugins;
	}

	// Memoización intra-request.
	if ( null !== $cached ) {
		return 'block' === $cached
			? kos_hybrid_v6_strip( $plugins, 'Cached', true )
			: $plugins;
	}

	// Permisividad incondicional: CLI, Cron.
	if ( ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
		$cached = 'allow';
		return $plugins;
	}

	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );

	// --- AJAX: permitir las acciones del POS, bloquear el resto ---
	if ( false !== strpos( $uri, 'admin-ajax.php' ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request classification.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( 0 === strpos( $action, 'apbd-vite-pos' ) || 0 === strpos( $action, 'vtp_' ) ) {
			kos_hybrid_v6_emit_debug_header( 'Allowed-AJAX-VitePOS' );
			$cached = 'allow';
			return $plugins;
		}
		// AJAX que no es del POS: bloquear.
		$cached = 'block';
		return kos_hybrid_v6_strip( $plugins, 'AJAX', false );
	}

	// --- ADMIN: NUNCA bloquear (el plugin necesita cargar para registrar menú) ---
	if ( false !== strpos( $uri, '/wp-admin/' ) || false !== strpos( $uri, '/wp-login.php' ) ) {
		kos_hybrid_v6_emit_debug_header( 'Allowed-Admin' );
		$cached = 'allow';
		return $plugins;
	}

	// --- REST API del POS ---
	if ( false !== strpos( $uri, 'wp-json/vitepos/' ) || false !== strpos( $uri, 'rest_route=/vitepos/' ) ) {
		kos_hybrid_v6_emit_debug_header( 'Allowed-REST-VitePOS' );
		$cached = 'allow';
		return $plugins;
	}

	// --- Frontend POS ---
	$pos_path = kos_hybrid_v6_get_vitepos_path();
	if ( '' !== $pos_path && false !== strpos( kos_hybrid_v6_normalize_path( $path ), $pos_path ) ) {
		kos_hybrid_v6_emit_debug_header( 'Allowed-Frontend-POS' );
		$cached = 'allow';
		return $plugins;
	}

	// --- Manifest PWA ---
	if ( false !== strpos( $uri, 'apbd_vt_manifest' ) ) {
		kos_hybrid_v6_emit_debug_header( 'Allowed-Manifest-VitePOS' );
		$cached = 'allow';
		return $plugins;
	}

	// --- Frontend general: BLOQUEO RADICAL ---
	$cached = 'block';
	return kos_hybrid_v6_strip( $plugins, 'Frontend', false );
}

/**
 * Elimina los basenames de VitePOS del array de plugins.
 *
 * @param array  $plugins        Lista original.
 * @param string $zone           Zona de bloqueo para telemetría.
 * @param bool   $is_cached_call Si es llamada desde caché.
 *
 * @return array Lista limpia.
 */
function kos_hybrid_v6_strip( $plugins, $zone, $is_cached_call = false ) {
	$targets = array(
		'vitepos-lite/vitepos-lite.php',
		'vitepos/vitepos.php',
	);

	$cleaned  = array();
	$removed  = array();
	$is_assoc = ! empty( $plugins ) && 0 !== array_keys( $plugins )[0];

	foreach ( $plugins as $key => $value ) {
		$basename = $is_assoc ? $key : $value;

		if ( in_array( $basename, $targets, true ) ) {
			$removed[] = $basename;
		} elseif ( $is_assoc ) {
			$cleaned[ $key ] = $value;
		} else {
			$cleaned[] = $value;
		}
	}

	if ( ! empty( $removed ) && ! $is_cached_call && ! headers_sent() ) {
		kos_hybrid_v6_emit_debug_header( 'Blocked-' . $zone, implode( ', ', $removed ) );
	}

	return $cleaned;
}

// =========================================================================
// FASE 2: Hook-stripping en admin general (el plugin carga, pero no inyecta assets pesados)
// =========================================================================

/**
 * Determina si la request admin actual es una pantalla real del POS.
 *
 * @return bool
 */
function kos_is_vitepos_admin_page() {
	if ( ! is_admin() || wp_doing_ajax() ) {
		return false;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection.
	if ( isset( $_GET['page'] ) ) {
		$page = sanitize_key( wp_unslash( $_GET['page'] ) );
		if ( 0 === strpos( $page, 'apbd-vite-pos' ) || false !== strpos( $page, 'vitepos' ) ) {
			// phpcs:enable
			return true;
		}
	}
	// phpcs:enable
	return false;
}

add_action( 'admin_enqueue_scripts', 'kos_hybrid_v6_strip_admin_assets', 9999 );

/**
 * Remueve los callbacks de encolamiento de VitePOS en páginas admin que NO son del POS.
 */
function kos_hybrid_v6_strip_admin_assets() {
	if ( kos_is_vitepos_admin_page() ) {
		kos_hybrid_v6_emit_debug_header( 'Allowed-Admin-Plugin-Page' );
		return; // Página del POS: no tocar nada.
	}

	global $wp_filter;

	$removed_count = 0;

	// Barrer admin_enqueue_scripts (lite_admin_script y closures de enqueue registradas por VitePOS).
	if ( isset( $wp_filter['admin_enqueue_scripts'] ) && is_a( $wp_filter['admin_enqueue_scripts'], 'WP_Hook' ) ) {
		foreach ( $wp_filter['admin_enqueue_scripts']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $id => $callback ) {
				if ( kos_is_vitepos_callback( $callback ) ) {
					unset( $wp_filter['admin_enqueue_scripts']->callbacks[ $priority ][ $id ] );
					++$removed_count;
				}
			}
		}
	}

	// Barrer admin_print_styles (lite_admin_style).
	if ( isset( $wp_filter['admin_print_styles'] ) && is_a( $wp_filter['admin_print_styles'], 'WP_Hook' ) ) {
		foreach ( $wp_filter['admin_print_styles']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $id => $callback ) {
				if ( kos_is_vitepos_callback( $callback ) ) {
					unset( $wp_filter['admin_print_styles']->callbacks[ $priority ][ $id ] );
					++$removed_count;
				}
			}
		}
	}

	if ( $removed_count > 0 ) {
		kos_hybrid_v6_emit_debug_header( 'Hook-Stripped-Admin', (string) $removed_count );
	} else {
		kos_hybrid_v6_emit_debug_header( 'Allowed-Admin-General' );
	}
}

/**
 * Determina si un callback pertenece al ecosistema VitePOS/AppsBD.
 *
 * @param array $callback Estructura de callback de WP_Hook.
 *
 * @return bool
 */
function kos_is_vitepos_callback( $callback ) {
	$fn = $callback['function'];

	// Método de instancia: array( $objeto, 'método' ).
	if ( is_array( $fn ) && isset( $fn[0] ) && is_object( $fn[0] ) ) {
		$class = strtolower( get_class( $fn[0] ) );
		if ( false !== strpos( $class, 'vitepos' ) || false !== strpos( $class, 'appsbd' ) ) {
			return true;
		}
	}

	// Closure que referencia archivos del plugin (protección extra).
	if ( $fn instanceof \Closure ) {
		try {
			$ref  = new \ReflectionFunction( $fn );
			$file = strtolower( (string) $ref->getFileName() );
			if ( false !== strpos( $file, 'vitepos' ) || false !== strpos( $file, 'appsbd' ) ) {
				return true;
			}
		} catch ( \ReflectionException $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'KOS VitePOS [callback] ReflectionException: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
	}

	return false;
}
