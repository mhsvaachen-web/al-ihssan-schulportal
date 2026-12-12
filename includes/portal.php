<?php
/**
 * Einbindung in WordPress: Seite /schulportal/, noindex, kein Cache, Zugriffsschutz für wp-admin.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ais_is_portal(): bool {
	$id = (int) get_option( 'ais_page_id' );
	return $id && is_page( $id );
}

/** Nur-Portal-Konten (Eltern, Schüler, Lehrkräfte ohne weitere Rechte) gehören nicht in wp-admin. */
function ais_is_portal_only_user(): bool {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	$u = wp_get_current_user();
	return (bool) array_intersect( ais_roles(), (array) $u->roles ) && ! current_user_can( 'edit_posts' );
}

add_action(
	'template_redirect',
	static function () {
		if ( ! ais_is_portal() ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		ais_handle_post();
		if ( ! ais_viewas_real() && isset( $_GET['ais_logout'] ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'ais_logout' ) ) { // phpcs:ignore WordPress.Security
			wp_logout();
			wp_safe_redirect( ais_url() );
			exit;
		}
	},
	1
);

add_filter(
	'wp_robots',
	static function ( $r ) {
		if ( ais_is_portal() ) {
			$r['noindex']  = true;
			$r['nofollow'] = true;
			unset( $r['index'], $r['follow'], $r['max-image-preview'] );
		}
		return $r;
	},
	1000
);

/** Portal nicht in der WordPress-Sitemap. */
add_filter(
	'wp_sitemaps_posts_query_args',
	static function ( $args, $post_type ) {
		if ( 'page' === $post_type ) {
			$args['post__not_in']   = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
			$args['post__not_in'][] = (int) get_option( 'ais_page_id' );
		}
		return $args;
	},
	10,
	2
);

add_filter(
	'template_include',
	static function ( $t ) {
		return ais_is_portal() ? AIS_DIR . '/includes/template.php' : $t;
	},
	99
);

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! ais_is_portal() ) {
			return;
		}
		wp_enqueue_style( 'ais-portal', AIS_URL . 'assets/portal.css', array(), AIS_VERSION );
		wp_enqueue_script( 'ais-portal', AIS_URL . 'assets/portal.js', array(), AIS_VERSION, true );
		wp_localize_script(
			'ais-portal',
			'AIS',
			array(
				'counts'  => ais_ayah_counts(),
				'confirm' => ais_t( 'confirm_delete' ),
				'sw'      => home_url( '/?ais_pwa=sw' ),
				'scope'   => ais_portal_path( ais_lang() ),
			)
		);
	}
);

/** Eltern/Schüler/Lehrkräfte: keine Admin-Leiste, kein wp-admin, nach dem Login ins Portal. */
add_filter(
	'show_admin_bar',
	static function ( $show ) {
		return ais_is_portal_only_user() ? false : $show;
	}
);

add_action(
	'admin_init',
	static function () {
		if ( wp_doing_ajax() || ! ais_is_portal_only_user() ) {
			return;
		}
		wp_safe_redirect( ais_url() );
		exit;
	}
);

add_filter(
	'login_redirect',
	static function ( $redirect, $requested, $user ) {
		if ( $user instanceof WP_User && array_intersect( ais_roles(), (array) $user->roles ) && ! user_can( $user, 'edit_posts' ) ) {
			return ais_url();
		}
		return $redirect;
	},
	10,
	3
);

/** Link im Menü „Plugins“ zum Portal. */
add_filter(
	'plugin_action_links_' . plugin_basename( AIS_FILE ),
	static function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( ais_url() ) . '">Schulportal öffnen</a>' );
		return $links;
	}
);
