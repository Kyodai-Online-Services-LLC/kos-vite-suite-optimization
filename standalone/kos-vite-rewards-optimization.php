<?php
/**
 * Plugin Name: KOS Vite Rewards Optimization (Hybrid v1 Aggressive)
 * Plugin URI: https://kyodaionlineservices.com
 * Description: Bloqueo radical de Vite Rewards en frontend general + hook-stripping en admin general.
 * Version: 3.0.1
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
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Indica si la telemetría por headers está habilitada.
 *
 * @return bool
 */
function kos_rewards_debug_headers_enabled() {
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
function kos_rewards_emit_debug_header( $state, $detail = '' ) {
	global $kos_rewards_debug_headers;

	if ( ! kos_rewards_debug_headers_enabled() ) {
		return;
	}

	if ( ! is_array( $kos_rewards_debug_headers ) ) {
		$kos_rewards_debug_headers = array();
	}

	$kos_rewards_debug_headers['X-KOS-MU-Plugin']         = 'Rewards-Hybrid-v1';
	$kos_rewards_debug_headers['X-KOS-ViteRewards-State'] = $state;

	if ( '' !== $detail && ! isset( $kos_rewards_debug_headers['X-KOS-ViteRewards-Detail'] ) ) {
		$kos_rewards_debug_headers['X-KOS-ViteRewards-Detail'] = $detail;
	}
}

/**
 * Emite al final los headers de depuración previamente registrados.
 *
 * @return void
 */
function kos_rewards_send_debug_headers() {
	global $kos_rewards_debug_headers;

	if ( ! kos_rewards_debug_headers_enabled() || headers_sent() || empty( $kos_rewards_debug_headers ) || ! is_array( $kos_rewards_debug_headers ) ) {
		return;
	}

	foreach ( $kos_rewards_debug_headers as $header_name => $header_value ) {
		header( $header_name . ': ' . $header_value );
	}

	$kos_rewards_debug_headers = array();
}

add_action( 'send_headers', 'kos_rewards_send_debug_headers', 999 );
add_action( 'admin_init', 'kos_rewards_send_debug_headers', 999 );

/**
 * Normaliza un path para comparaciones internas.
 *
 * @param string $path Path a normalizar.
 *
 * @return string
 */
function kos_rewards_normalize_path( $path ) {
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
function kos_rewards_get_page_path_early( $page_id ) {
	$page_id = absint( $page_id );

	if ( $page_id <= 0 ) {
		return '';
	}

	$page_uri = get_page_uri( $page_id );

	if ( is_string( $page_uri ) && '' !== $page_uri ) {
		return kos_rewards_normalize_path( '/' . ltrim( $page_uri, '/' ) );
	}

	$post = get_post( $page_id );

	if ( $post instanceof \WP_Post && ! empty( $post->post_name ) ) {
		return kos_rewards_normalize_path( '/' . ltrim( (string) $post->post_name, '/' ) );
	}

	return '';
}

/**
 * Resuelve el path de una página guardada en una opción.
 *
 * @param string $option_name Nombre de la opción que guarda el page ID.
 *
 * @return string
 */
function kos_rewards_get_option_page_path_early( $option_name ) {
	$page_id = absint( get_option( $option_name, 0 ) );

	if ( $page_id <= 0 ) {
		return '';
	}

	return kos_rewards_get_page_path_early( $page_id );
}

/**
 * Detecta si un AJAX de Rewards proviene de cart o checkout.
 *
 * @return string
 */
function kos_rewards_get_ajax_origin_surface() {
	$referer = '';

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only AJAX origin classification.
	if ( isset( $_REQUEST['_wp_http_referer'] ) && is_string( $_REQUEST['_wp_http_referer'] ) ) {
		$referer = wp_unslash( $_REQUEST['_wp_http_referer'] );
	} elseif ( isset( $_SERVER['HTTP_REFERER'] ) && is_string( $_SERVER['HTTP_REFERER'] ) ) {
		$referer = wp_unslash( $_SERVER['HTTP_REFERER'] );
	}
	// phpcs:enable

	if ( '' === $referer ) {
		return '';
	}

	$referer_path = kos_rewards_normalize_path( (string) wp_parse_url( $referer, PHP_URL_PATH ) );
	$allow_paths  = array(
		'cart'     => kos_rewards_get_option_page_path_early( 'woocommerce_cart_page_id' ),
		'checkout' => kos_rewards_get_option_page_path_early( 'woocommerce_checkout_page_id' ),
	);

	foreach ( $allow_paths as $surface => $allowed_path ) {
		$allowed_path = kos_rewards_normalize_path( $allowed_path );

		if ( '' !== $allowed_path && false !== strpos( $referer_path, $allowed_path ) ) {
			return $surface;
		}
	}

	return '';
}

/**
 * Resuelve el path real del POS desde la configuración nativa de VitePOS.
 *
 * Rewards lo necesita porque se integra dentro de la superficie del POS.
 *
 * @return string
 */
function kos_rewards_get_vitepos_path() {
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
			$path = kos_rewards_get_page_path_early( $pos_page );
			return $path;
		}
	}

	if ( '' === $pos_url ) {
		return $path;
	}

	$resolved_path = wp_parse_url( $pos_url, PHP_URL_PATH );
	$path          = kos_rewards_normalize_path( (string) $resolved_path );

	return $path;
}

// =========================================================================
// FASE 1: Bloqueo radical vía option_active_plugins (solo frontend general)
// =========================================================================
add_filter( 'option_active_plugins', 'kos_rewards_hybrid_filter' );
add_filter( 'site_option_active_sitewide_plugins', 'kos_rewards_hybrid_filter' );

function kos_rewards_hybrid_filter( $plugins ) {
	static $cached = null;

	if ( ! is_array( $plugins ) ) {
		return $plugins;
	}

	$targets = array(
		'vite-rewards/vite-rewards.php',
		'vite-rewards-pro/vite-rewards-pro.php',
	);

	$has_rewards = false;
	foreach ( $plugins as $p ) {
		$basename = is_string( $p ) ? $p : (string) $p;
		if ( in_array( $basename, $targets, true ) ) {
			$has_rewards = true;
			break;
		}
	}

	if ( ! $has_rewards ) {
		return $plugins;
	}

	if ( null !== $cached ) {
		return 'block' === $cached
			? kos_rewards_hybrid_strip( $plugins, 'Cached', true )
			: $plugins;
	}

	// CLI / Cron: allow
	if ( ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
		$cached = 'allow';
		return $plugins;
	}

	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );

	// AJAX frontend: permitir solo acciones legítimas de Rewards
	if ( false !== strpos( $uri, 'admin-ajax.php' ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request classification.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';

		// Permitimos las acciones que contengan el prefijo apbd
		if ( 0 === strpos( $action, 'apbd-rep' ) ) {
			kos_rewards_emit_debug_header( 'Allowed-AJAX-ViteRewards' );
			$cached = 'allow';
			return $plugins;
		}

		if ( 'remove_coupon' === $action ) {
			$ajax_origin_surface = kos_rewards_get_ajax_origin_surface();

			if ( 'cart' === $ajax_origin_surface ) {
				kos_rewards_emit_debug_header( 'Allowed-AJAX-Remove-Coupon-Cart' );
				$cached = 'allow';
				return $plugins;
			}

			if ( 'checkout' === $ajax_origin_surface ) {
				kos_rewards_emit_debug_header( 'Allowed-AJAX-Remove-Coupon-Checkout' );
				$cached = 'allow';
				return $plugins;
			}
		}

		$cached = 'block';
		return kos_rewards_hybrid_strip( $plugins, 'AJAX', false );
	}

	// ADMIN: nunca bloquear completo, para que el menú y settings existan
	if ( false !== strpos( $uri, '/wp-admin/' ) || false !== strpos( $uri, '/wp-login.php' ) ) {
		kos_rewards_emit_debug_header( 'Allowed-Admin' );
		$cached = 'allow';
		return $plugins;
	}

	// Superficies legítimas confirmadas
	$allow_paths = array();

	$cart_path = kos_rewards_get_option_page_path_early( 'woocommerce_cart_page_id' );

	if ( '' !== $cart_path ) {
		$allow_paths['cart'] = $cart_path;
	}

	$checkout_path = kos_rewards_get_option_page_path_early( 'woocommerce_checkout_page_id' );

	if ( '' !== $checkout_path ) {
		$allow_paths['checkout'] = $checkout_path;
	}

	$myaccount_path = kos_rewards_get_option_page_path_early( 'woocommerce_myaccount_page_id' );

	if ( '' !== $myaccount_path ) {
		$allow_paths['account'] = $myaccount_path;
	}

	$pos_path = kos_rewards_get_vitepos_path();

	if ( '' !== $pos_path ) {
		$allow_paths['pos'] = $pos_path;
	}

	foreach ( $allow_paths as $surface => $allowed_path ) {
		if ( false !== strpos( kos_rewards_normalize_path( $path ), kos_rewards_normalize_path( $allowed_path ) ) ) {
			if ( 'cart' === $surface ) {
				kos_rewards_emit_debug_header( 'Allowed-Frontend-Cart' );
			} elseif ( 'checkout' === $surface ) {
				kos_rewards_emit_debug_header( 'Allowed-Frontend-Checkout' );
			} elseif ( 'account' === $surface ) {
				kos_rewards_emit_debug_header( 'Allowed-Frontend-My-Account' );
			} else {
				kos_rewards_emit_debug_header( 'Allowed-Frontend-POS-Embedded-Rewards' );
			}
			$cached = 'allow';
			return $plugins;
		}
	}

	// WooCommerce checkout refresh: permitir para que Rewards no se resetee a 0.00
	if ( false !== strpos( $uri, 'wc-ajax=update_order_review' ) ) {
		kos_rewards_emit_debug_header( 'Allowed-WC-AJAX-Update-Order-Review' );
		$cached = 'allow';
		return $plugins;
	}

	// REST del POS: permitir porque Rewards se integra en la configuración que devuelve VitePOS
	if ( false !== strpos( $uri, '/wp-json/vitepos/' ) || false !== strpos( $uri, 'rest_route=/vitepos/' ) ) {
		kos_rewards_emit_debug_header( 'Allowed-REST-VitePOS' );
		$cached = 'allow';
		return $plugins;
	}

	// REST frontend: bloquear por defecto en todo lo demás
	if ( false !== strpos( $uri, '/wp-json/' ) || false !== strpos( $uri, 'rest_route=' ) ) {
		$cached = 'block';
		return kos_rewards_hybrid_strip( $plugins, 'REST', false );
	}

	// Frontend general: bloqueo radical
	$cached = 'block';
	return kos_rewards_hybrid_strip( $plugins, 'Frontend', false );
}

function kos_rewards_hybrid_strip( $plugins, $zone, $is_cached_call = false ) {
	$targets = array(
		'vite-rewards/vite-rewards.php',
		'vite-rewards-pro/vite-rewards-pro.php',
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
		kos_rewards_emit_debug_header( 'Blocked-' . $zone, implode( ', ', $removed ) );
	}

	return $cleaned;
}

// =========================================================================
// FASE 2: Hook-stripping en admin general
// =========================================================================

function kos_is_rewards_admin_page() {
	if ( ! is_admin() || wp_doing_ajax() ) {
		return false;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection.
	if ( isset( $_GET['page'] ) ) {
		$page = sanitize_key( wp_unslash( $_GET['page'] ) );

		// Lite + Pro comparten ecosistema
		if ( 0 === strpos( $page, 'vite-rewards' ) ) {
			// phpcs:enable
			return true;
		}
	}
	// phpcs:enable

	return false;
}

add_action( 'admin_enqueue_scripts', 'kos_rewards_strip_admin_assets', 9999 );

function kos_rewards_strip_admin_assets() {
	if ( kos_is_rewards_admin_page() ) {
		kos_rewards_emit_debug_header( 'Allowed-Admin-Plugin-Page' );
		return;
	}

	global $wp_filter;

	$removed_count = 0;

	// Quitar scripts globales
	if ( isset( $wp_filter['admin_enqueue_scripts'] ) && is_a( $wp_filter['admin_enqueue_scripts'], 'WP_Hook' ) ) {
		foreach ( $wp_filter['admin_enqueue_scripts']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $id => $callback ) {
				if ( kos_is_rewards_callback( $callback ) ) {
					unset( $wp_filter['admin_enqueue_scripts']->callbacks[ $priority ][ $id ] );
					++$removed_count;
				}
			}
		}
	}

	// Quitar estilos globales
	if ( isset( $wp_filter['admin_print_styles'] ) && is_a( $wp_filter['admin_print_styles'], 'WP_Hook' ) ) {
		foreach ( $wp_filter['admin_print_styles']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $id => $callback ) {
				if ( kos_is_rewards_callback( $callback ) ) {
					unset( $wp_filter['admin_print_styles']->callbacks[ $priority ][ $id ] );
					++$removed_count;
				}
			}
		}
	}

	if ( $removed_count > 0 ) {
		kos_rewards_emit_debug_header( 'Hook-Stripped-Admin', (string) $removed_count );
	} else {
		kos_rewards_emit_debug_header( 'Allowed-Admin-General' );
	}
}

function kos_is_rewards_callback( $callback ) {
	$fn = $callback['function'];

	// Método de instancia
	if ( is_array( $fn ) && isset( $fn[0] ) && is_object( $fn[0] ) ) {
		$class = strtolower( get_class( $fn[0] ) );

		if (
			false !== strpos( $class, 'reward' ) ||
			false !== strpos( $class, 'vite_reward' )
		) {
			return true;
		}
	}

	// Closures ubicadas dentro del plugin rewards
	if ( $fn instanceof \Closure ) {
		try {
			$ref  = new \ReflectionFunction( $fn );
			$file = strtolower( (string) $ref->getFileName() );

			if (
				false !== strpos( $file, 'vite-rewards' ) ||
				false !== strpos( $file, 'vite_rewards' )
			) {
				return true;
			}
		} catch ( \ReflectionException $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'KOS Vite Rewards [callback] ReflectionException: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
	}

	return false;
}
