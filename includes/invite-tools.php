<?php
/**
 * 0.3.5: Einladungen nachvollziehbar machen.
 * - Versandstatus je Konto (letzte Einladung, Fehler von wp_mail, Passwort festgelegt).
 * - „Link kopieren“ / „Per WhatsApp senden“ als Ausweg, wenn die E-Mail nicht ankommt.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Fehlermeldung von wp_mail mitschneiden (nur während ais_send_invite). */
function ais_mail_error( $set = null ): string {
	static $err = '';
	if ( null !== $set ) {
		$err = (string) $set;
	}
	return $err;
}

add_action(
	'wp_mail_failed',
	static function ( $e ) {
		if ( is_wp_error( $e ) ) {
			ais_mail_error( $e->get_error_message() );
		}
	}
);

/** Passwort festgelegt bzw. angemeldet → Status „aktiv“. */
add_action(
	'after_password_reset',
	static function ( $user ) {
		update_user_meta( $user->ID, 'ais_pass_set', time() );
	}
);
add_action(
	'wp_login',
	static function ( $login, $user ) {
		update_user_meta( $user->ID, 'ais_pass_set', (int) get_user_meta( $user->ID, 'ais_pass_set', true ) ?: time() );
		update_user_meta( $user->ID, 'ais_last_login', time() );
	},
	10,
	2
);

/** Darf die angemeldete Person für dieses Konto einen Link erzeugen? Nur Lehrkräfte/Eltern/Schüler, keine Leitung/Admins. */
function ais_can_link_user( ?WP_User $u ): bool {
	return $u && ais_can_manage() && array_intersect( ais_roles(), (array) $u->roles ) && ! user_can( $u, 'ais_manage' ) && ! user_can( $u, 'manage_options' );
}

/** Statuszeile in der Liste „Zugänge“. */
function ais_invite_status( WP_User $u ): string {
	// Aktiv: hat sich angemeldet/Passwort gesetzt, oder es ist kein offener Einladungslink da (WP leert user_activation_key beim Setzen).
	$set  = (int) get_user_meta( $u->ID, 'ais_pass_set', true ) || '' === (string) $u->user_activation_key;
	$last = (int) get_user_meta( $u->ID, 'ais_invite_last', true );
	$ok   = get_user_meta( $u->ID, 'ais_invite_ok', true );
	$fmt  = static function ( int $ts ): string {
		return ais_date( wp_date( 'Y-m-d', $ts ) ) . ' ' . wp_date( 'H:i', $ts );
	};
	if ( $set ) {
		return '<span class="ais-st ais-st--ok">✓ ' . esc_html( ais_t( 'st_active' ) ) . '</span>';
	}
	$out = '<span class="ais-st ais-st--wait">' . esc_html( ais_t( 'st_waiting' ) ) . '</span>';
	if ( $last ) {
		if ( '0' === $ok ) {
			$err  = (string) get_user_meta( $u->ID, 'ais_invite_err', true );
			$out .= ' <span class="ais-st ais-st--bad" title="' . esc_attr( $err ) . '">✗ ' . esc_html( ais_t( 'st_failed', $fmt( $last ) ) ) . '</span>';
		} else {
			$out .= ' <span class="ais-muted">' . esc_html( ais_t( 'st_sent', $fmt( $last ) ) ) . '</span>';
		}
	}
	return $out;
}

add_action(
	'ais_action_user_link',
	static function () {
		$u = get_user_by( 'id', ais_post_int( 'user_id' ) );
		if ( ! ais_can_link_user( $u ? $u : null ) ) {
			ais_back( 'forbidden' );
		}
		$key = get_password_reset_key( $u );
		if ( is_wp_error( $key ) ) {
			ais_back( 'error', array( 'view' => 'users' ) );
		}
		$url = network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( $key ) . '&login=' . rawurlencode( $u->user_login ), 'login' );
		// Nur einmal anzeigen, nur für die Person, die ihn erzeugt hat, 10 Minuten.
		set_transient( 'ais_link_' . get_current_user_id(), array( (int) $u->ID, $url ), 10 * MINUTE_IN_SECONDS );
		update_user_meta( $u->ID, 'ais_invite_last', time() );
		update_user_meta( $u->ID, 'ais_invite_ok', 'link' );
		ais_back( 'link_ready', array( 'view' => 'users' ) );
	}
);

/** Kasten mit dem frisch erzeugten Link (einmalig). */
function ais_invite_link_box(): void {
	$k    = 'ais_link_' . get_current_user_id();
	$data = get_transient( $k );
	if ( ! $data ) {
		return;
	}
	delete_transient( $k );
	list( $uid, $url ) = $data;
	$u = get_user_by( 'id', (int) $uid );
	if ( ! $u ) {
		return;
	}
	$name = $u->display_name ? $u->display_name : $u->user_login;
	$msg  = ais_t( 'wa_text', $name, $url, ais_url() );
	echo '<section class="ais-card ais-linkbox" aria-labelledby="ais-linkbox-h"><h2 id="ais-linkbox-h">' . esc_html( ais_t( 'link_title', $name ) ) . '</h2>';
	echo '<p class="ais-muted">' . esc_html( ais_t( 'link_hint' ) ) . '</p>';
	echo '<div class="ais-linkbox__row"><input type="text" readonly dir="ltr" value="' . esc_attr( $url ) . '" data-copy-src aria-label="' . esc_attr( ais_t( 'link_title', $name ) ) . '">';
	echo '<button type="button" class="btn btn--petrol btn--sm" data-copy data-done="' . esc_attr( ais_t( 'link_copied' ) ) . '">' . esc_html( ais_t( 'link_copy' ) ) . '</button>';
	echo '<a class="btn btn--soft btn--sm" target="_blank" rel="noopener" href="' . esc_attr( 'https://wa.me/?text=' . rawurlencode( $msg ) ) . '">' . esc_html( ais_t( 'link_whatsapp' ) ) . '</a></div></section>';
}
