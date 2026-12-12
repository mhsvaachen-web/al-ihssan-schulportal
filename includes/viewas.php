<?php
/**
 * 0.6.0 „Ansicht als …“: Die Schulleitung sieht das Portal genau so, wie es Eltern, Schüler oder eine Lehrkraft sehen.
 * Nur Ansicht: Im Vorschau-Modus wird jedes Absenden gesperrt. Gilt höchstens 60 Minuten und nur auf der Portalseite.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const AIS_VIEWAS_MINUTES = 60;

/** Darf die aktuelle (echte) Person diese Person ansehen? Nur Portal-Konten ohne Leitungs-/Admin-Rechte. */
function ais_can_view_as( ?WP_User $u ): bool {
	return $u && current_user_can( 'ais_manage' ) && $u->ID !== get_current_user_id() && array_intersect( ais_roles(), (array) $u->roles ) && ! user_can( $u, 'ais_manage' ) && ! user_can( $u, 'manage_options' ) && ! user_can( $u, 'edit_posts' );
}

function ais_viewas_url( int $uid ): string {
	return wp_nonce_url( add_query_arg( 'ais_viewas', $uid, ais_url() ), 'ais_viewas_' . $uid );
}

/** Echte Person während der Vorschau (0 = keine Vorschau aktiv). */
function ais_viewas_real(): int {
	return (int) ( $GLOBALS['ais_viewas_real'] ?? 0 );
}

function ais_viewas_link( ?WP_User $u, string $label = '', string $cls = 'ais-link' ): string {
	if ( ! ais_can_view_as( $u ) ) {
		return '';
	}
	return '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( ais_viewas_url( $u->ID ) ) . '">' . ais_icon( 'eye' ) . esc_html( '' !== $label ? $label : ais_t( 'viewas_btn' ) ) . '</a>';
}

add_action(
	'template_redirect',
	static function () {
		if ( ! ais_is_portal() || ! is_user_logged_in() ) {
			return;
		}
		$me = get_current_user_id();
		// Beenden.
		if ( isset( $_GET['ais_viewas_end'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'ais_viewas_end' ) ) { // phpcs:ignore WordPress.Security
			$was = (int) strtok( (string) get_user_meta( $me, 'ais_viewas', true ), '|' );
			delete_user_meta( $me, 'ais_viewas' );
			wp_safe_redirect( ais_url( array( 'view' => 'users' ) ) . ( $was ? '#u' . $was : '' ) );
			exit;
		}
		// Starten.
		if ( isset( $_GET['ais_viewas'], $_GET['_wpnonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$uid = absint( $_GET['ais_viewas'] );
			if ( ! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'ais_viewas_' . $uid ) || ! ais_can_view_as( get_user_by( 'id', $uid ) ?: null ) ) { // phpcs:ignore WordPress.Security
				wp_safe_redirect( ais_url( array( 'msg' => 'forbidden' ) ) );
				exit;
			}
			update_user_meta( $me, 'ais_viewas', $uid . '|' . ( time() + AIS_VIEWAS_MINUTES * MINUTE_IN_SECONDS ) );
			wp_safe_redirect( ais_url() );
			exit;
		}
		// Aktiv?
		$raw = (string) get_user_meta( $me, 'ais_viewas', true );
		if ( '' === $raw ) {
			return;
		}
		list( $uid, $until ) = array_map( 'intval', explode( '|', $raw . '|0' ) );
		$target              = get_user_by( 'id', $uid );
		if ( $until < time() || ! ais_can_view_as( $target ?: null ) ) {
			delete_user_meta( $me, 'ais_viewas' );
			return;
		}
		// „Abmelden“ in der Vorschau beendet nur die Vorschau.
		if ( isset( $_GET['ais_logout'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			delete_user_meta( $me, 'ais_viewas' );
			wp_safe_redirect( ais_url( array( 'view' => 'users' ) ) . '#u' . $uid );
			exit;
		}
		// Nur Ansicht: nichts absenden (auch nicht im Namen der angesehenen Person).
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security
			wp_safe_redirect( ais_url( array( 'msg' => 'viewas_readonly' ) ) );
			exit;
		}
		$GLOBALS['ais_viewas_real'] = $me;
		wp_set_current_user( $uid );
		// Admin-Leiste samt Abstand oben entfernen.
		remove_action( 'wp_head', '_admin_bar_bump_cb' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_admin_bar_bump_styles' );
		remove_action( 'wp_footer', 'wp_admin_bar_render', 1000 );
		add_filter(
			'body_class',
			static function ( $c ) {
				return array_diff( $c, array( 'admin-bar' ) );
			}
		);
	},
	0
);

/** Admin-Leiste in der Vorschau ausblenden (sie würde sonst den Namen der angesehenen Person tragen). */
add_filter(
	'show_admin_bar',
	static function ( $show ) {
		return ais_viewas_real() ? false : $show;
	},
	20
);

/** Hinweisband oben im Portal. */
add_action(
	'ais_render_top',
	static function () {
		$real = ais_viewas_real();
		if ( ! $real ) {
			return;
		}
		$u   = wp_get_current_user();
		// Nonce gehört zur echten Person: kurz zurückschalten, um ihn zu erzeugen.
		wp_set_current_user( $real );
		$end = wp_nonce_url( add_query_arg( 'ais_viewas_end', 1, ais_url() ), 'ais_viewas_end' );
		wp_set_current_user( $u->ID );
		echo '<div class="ais-viewas" role="status">' . ais_icon( 'eye' ) . '<div><strong>' . esc_html( ais_t( 'viewas_banner', $u->display_name, ais_user_role_label( $u ) ) ) . '</strong><small>' . esc_html( ais_t( 'viewas_hint' ) ) . '</small></div><a class="btn btn--sm" href="' . esc_url( $end ) . '">' . esc_html( ais_t( 'viewas_end' ) ) . '</a></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
);

/** Im Profil eines Schülers (Schulleitung): Knöpfe „Ansicht der Eltern“ / „Ansicht als Schüler“. */
function ais_viewas_student_links( $s ): void {
	if ( ais_viewas_real() || ! current_user_can( 'ais_manage' ) ) {
		return;
	}
	$out = array();
	foreach ( ais_student_guardian_ids( (int) $s->id ) as $gid ) {
		$g = get_user_by( 'id', $gid );
		if ( $g ) {
			$out[] = ais_viewas_link( $g, ais_t( 'viewas_parent', $g->display_name ), 'btn btn--soft btn--sm' );
		}
	}
	if ( ! empty( $s->user_id ) ) {
		$u     = get_user_by( 'id', (int) $s->user_id );
		$out[] = ais_viewas_link( $u ?: null, ais_t( 'viewas_student' ), 'btn btn--soft btn--sm' );
	}
	$out = array_filter( $out );
	echo '<div class="ais-viewas-links">';
	if ( $out ) {
		echo implode( '', $out ); // phpcs:ignore WordPress.Security.EscapeOutput
	} else {
		echo '<small class="ais-muted">' . esc_html( ais_t( 'viewas_none' ) ) . '</small>';
	}
	echo '</div>';
}
