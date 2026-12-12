<?php
/**
 * Anzeigenamen: „Mein Profil“ für alle, „Bearbeiten“ für die Schulleitung (z. B. Spitzname „Abu Moadh“).
 * Der Anzeigename erscheint in der Begrüßung, bei Klassen, Einträgen und in der Einladungsmail.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'ais_views',
	static function ( $m ) {
		$m['profile']   = 'ais_view_profile';
		$m['user_edit'] = 'ais_view_user_edit';
		return $m;
	}
);

/** Formular für Name/Anzeigename eines Kontos. */
function ais_name_form( WP_User $u, string $action, array $back ): void {
	ais_form( $action, $back );
	echo '<input type="hidden" name="user_id" value="' . (int) $u->ID . '">';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'display_name' ) ) . '</span><input name="ais_name" required maxlength="80" value="' . esc_attr( $u->display_name ) . '" placeholder="' . esc_attr( ais_t( 'display_name_ph' ) ) . '"></label>';
	echo '<p class="ais-muted" style="margin:0">' . esc_html( ais_t( 'display_name_hint' ) ) . '</p>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'email' ) ) . '</span><input value="' . esc_attr( $u->user_email ) . '" disabled dir="ltr"></label>';
	echo '<div class="ais-actions"><button class="btn btn--petrol">' . esc_html( ais_t( 'save' ) ) . '</button><a class="btn btn--soft" href="' . esc_url( ais_url( 'profile_save' === $action ? array() : array( 'view' => 'users' ) ) ) . '">' . esc_html( ais_t( 'cancel' ) ) . '</a></div></form>';
}

function ais_view_profile(): void {
	$u = wp_get_current_user();
	echo '<section class="ais-card ais-narrow"><h2>' . esc_html( ais_t( 'my_profile' ) ) . '</h2>';
	ais_name_form( $u, 'profile_save', array( 'view' => 'profile' ) );
	echo '<hr class="ais-sep"><p class="ais-muted" style="margin:0">' . esc_html( ais_t( 'pass_change_hint' ) ) . ' <a href="' . esc_url( wp_lostpassword_url( ais_url() ) ) . '">' . esc_html( ais_t( 'lost_pass' ) ) . '</a></p></section>';
}

function ais_view_user_edit( int $id ): void {
	$u = $id ? get_user_by( 'id', $id ) : null;
	if ( ! ais_can_manage() || ! $u || ! array_intersect( ais_roles(), (array) $u->roles ) ) {
		echo '<p>' . esc_html( ais_t( 'forbidden' ) ) . '</p>';
		return;
	}
	echo '<section class="ais-card ais-narrow"><h2>' . esc_html( ais_t( 'user_edit' ) ) . '</h2><p class="ais-muted">' . esc_html( ais_user_role_label( $u ) ) . '</p>';
	ais_name_form( $u, 'user_rename', array( 'view' => 'users' ) );
	echo '</section>';
}

function ais_set_display_name( int $uid, string $name ): bool {
	$name = trim( $name );
	if ( '' === $name ) {
		return false;
	}
	$r = wp_update_user(
		array(
			'ID'           => $uid,
			'display_name' => $name,
			'nickname'     => $name,
		)
	);
	return ! is_wp_error( $r );
}

add_action(
	'ais_action_profile_save',
	static function () {
		ais_back( ais_set_display_name( get_current_user_id(), ais_post( 'ais_name' ) ) ? 'saved' : 'error', array( 'view' => 'profile' ) );
	}
);

add_action(
	'ais_action_user_rename',
	static function () {
		$u = get_user_by( 'id', ais_post_int( 'user_id' ) );
		// Schulleitung darf nur Portal-Konten umbenennen (keine WordPress-Administratoren anderer Personen).
		if ( ! ais_can_manage() || ! $u || ! array_intersect( ais_roles(), (array) $u->roles ) || ( user_can( $u, 'manage_options' ) && $u->ID !== get_current_user_id() ) ) {
			ais_back( 'forbidden' );
		}
		ais_back( ais_set_display_name( (int) $u->ID, ais_post( 'ais_name' ) ) ? 'saved' : 'error', array( 'view' => 'users' ) );
	}
);
