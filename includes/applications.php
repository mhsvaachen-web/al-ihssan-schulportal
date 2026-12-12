<?php
/**
 * Online-Anmeldung → Schulportal.
 * Das Anmeldeformular des Themes (Seite /ikrae-anmeldung/) verschickt weiter seine E-Mail.
 * Zusätzlich landet jede gültige Anmeldung hier im Portal unter „Anmeldungen“.
 * Die Schulleitung nimmt sie mit einem Klick auf: Schüler werden angelegt, Klassen zugeordnet,
 * die Eltern bekommen ihren Zugang per Einladungsmail.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Läuft VOR dem Formular-Handler des Themes (Priorität 5) und prüft dieselben Regeln.
 * Nur wenn alles gültig ist, wird die Anmeldung gespeichert; danach arbeitet das Theme normal weiter.
 */
function ais_capture_ikrae(): void {
	if ( ! function_exists( 'ai_ik_clean' ) ) {
		return;
	}
	// phpcs:disable WordPress.Security
	if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'ai_ikrae' ) || ! empty( $_POST['website'] ) || empty( $_POST['consent'] ) ) {
		return;
	}
	if ( function_exists( 'ai_ik_token_age' ) ) {
		$age = ai_ik_token_age( isset( $_POST['ik_t'] ) ? sanitize_text_field( wp_unslash( $_POST['ik_t'] ) ) : '' );
		if ( $age < 5 || $age > DAY_IN_SECONDS ) {
			return;
		}
	}
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	if ( (int) get_transient( 'ai_ik_' . md5( $ip . wp_salt() ) ) >= 5 ) {
		return;
	}
	$p = array();
	foreach ( array( 'pfirst', 'plast', 'phone', 'phone2', 'street', 'zip', 'city' ) as $f ) {
		$p[ $f ] = ai_ik_clean( isset( $_POST[ $f ] ) ? $_POST[ $f ] : '', 80 );
	}
	$email    = sanitize_email( isset( $_POST['email'] ) ? wp_unslash( $_POST['email'] ) : '' );
	$relation = ai_ik_clean( isset( $_POST['relation'] ) ? $_POST['relation'] : '', 20 );
	$relation = in_array( $relation, array( 'mother', 'father', 'guardian' ), true ) ? $relation : '';
	$kids     = array();
	$raw      = isset( $_POST['kid'] ) && is_array( $_POST['kid'] ) ? array_slice( $_POST['kid'], 0, 4 ) : array();
	foreach ( $raw as $k ) {
		if ( ! is_array( $k ) ) {
			continue;
		}
		$kid = array(
			'first'  => ai_ik_clean( $k['first'] ?? '', 60 ),
			'last'   => ai_ik_clean( $k['last'] ?? '', 60 ),
			'birth'  => ai_ik_clean( $k['birth'] ?? '', 10 ),
			'gender' => ai_ik_clean( $k['gender'] ?? '', 1 ),
			'level'  => ai_ik_clean( $k['level'] ?? '', 10 ),
			'school' => ai_ik_clean( $k['school'] ?? '', 120 ),
			'notes'  => mb_substr( sanitize_textarea_field( isset( $k['notes'] ) ? wp_unslash( $k['notes'] ) : '' ), 0, 500 ),
		);
		if ( '' === $kid['first'] && '' === $kid['last'] ) {
			continue;
		}
		$d = DateTime::createFromFormat( '!Y-m-d', $kid['birth'] );
		if ( ! $d || $d->format( 'Y-m-d' ) !== $kid['birth'] ) {
			return;
		}
		$kid['gender'] = in_array( $kid['gender'], array( 'f', 'm' ), true ) ? $kid['gender'] : '';
		$kid['level']  = in_array( $kid['level'], array( 'none', 'basic', 'good' ), true ) ? $kid['level'] : 'none';
		$kids[]        = $kid;
	}
	if ( '' === $p['pfirst'] || '' === $p['plast'] || '' === $p['phone'] || ! is_email( $email ) || '' === $p['street'] || '' === $p['zip'] || '' === $p['city'] || ! $kids ) {
		return;
	}
	$lang = ( isset( $_POST['ai_lang'] ) && 'ar' === $_POST['ai_lang'] ) ? 'ar' : 'de';
	// phpcs:enable

	global $wpdb;
	// Doppelt abgeschickt? (gleiche E-Mail und gleiches erstes Kind in den letzten 24 Stunden)
	$since = wp_date( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT kids FROM ' . ais_table( 'applications' ) . ' WHERE email = %s AND created >= %s', $email, $since ) ) as $old ) { // phpcs:ignore WordPress.DB
		$ok = json_decode( $old->kids, true );
		if ( isset( $ok[0] ) && $ok[0]['first'] === $kids[0]['first'] && $ok[0]['birth'] === $kids[0]['birth'] ) {
			return;
		}
	}
	$wpdb->insert(
		ais_table( 'applications' ),
		array(
			'status'       => 'new',
			'lang'         => $lang,
			'parent_first' => $p['pfirst'],
			'parent_last'  => $p['plast'],
			'relation'     => $relation,
			'email'        => $email,
			'phone'        => $p['phone'],
			'phone2'       => $p['phone2'],
			'street'       => $p['street'],
			'zip'          => $p['zip'],
			'city'         => $p['city'],
			'kids'         => wp_json_encode( $kids, JSON_UNESCAPED_UNICODE ),
			'created'      => current_time( 'mysql' ),
		)
	);
}
add_action( 'admin_post_nopriv_ai_ikrae', 'ais_capture_ikrae', 5 );
add_action( 'admin_post_ai_ikrae', 'ais_capture_ikrae', 5 );

function ais_applications( string $status = '' ): array {
	global $wpdb;
	$sql = 'SELECT * FROM ' . ais_table( 'applications' );
	if ( $status ) {
		$sql .= $wpdb->prepare( ' WHERE status = %s', $status );
	} else {
		$sql .= " WHERE status <> 'new'";
	}
	return $wpdb->get_results( $sql . ' ORDER BY created DESC LIMIT 100' ); // phpcs:ignore WordPress.DB
}

function ais_age( string $birth ): int {
	return (int) ( new DateTime( $birth ) )->diff( new DateTime( 'today' ) )->y;
}

/* ---------- Ansicht ---------- */

add_filter(
	'ais_views',
	static function ( $m ) {
		$m['applications'] = 'ais_view_applications';
		return $m;
	}
);

add_filter(
	'ais_nav',
	static function ( $nav ) {
		if ( ais_can_manage() ) {
			$n                   = count( ais_applications( 'new' ) );
			$nav['applications'] = ais_t( 'nav_applications' ) . ( $n ? ' (' . $n . ')' : '' );
		}
		return $nav;
	},
	5
);

add_action(
	'ais_home_manager_top',
	static function () {
		$n = count( ais_applications( 'new' ) );
		if ( $n ) {
			echo '<a class="ais-card ais-notice" href="' . esc_url( ais_url( array( 'view' => 'applications' ) ) ) . '">' . ais_icon( 'bell' ) . '<span><strong>' . esc_html( ais_t( 'apps_new', (int) $n ) ) . '</strong><span class="ais-muted">' . esc_html( ais_t( 'apps_new_hint' ) ) . '</span></span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}
);

function ais_view_applications(): void {
	if ( ! ais_can_manage() ) {
		echo '<p>' . esc_html( ais_t( 'forbidden' ) ) . '</p>';
		return;
	}
	$new     = ais_applications( 'new' );
	$classes = ais_classes();
	$rel     = array(
		'mother'   => ais_t( 'rel_mother' ),
		'father'   => ais_t( 'rel_father' ),
		'guardian' => ais_t( 'rel_guardian' ),
	);
	$lv      = array(
		'none'  => ais_t( 'lv_none' ),
		'basic' => ais_t( 'lv_basic' ),
		'good'  => ais_t( 'lv_good' ),
	);
	echo '<div class="ais-titlebar"><div><h2 class="ais-h2">' . esc_html( ais_t( 'nav_applications' ) ) . '</h2><p class="ais-muted">' . esc_html( ais_t( 'apps_lead' ) ) . '</p></div>';
	echo '<a class="btn btn--soft btn--sm" href="' . esc_url( home_url( '/ikrae-anmeldung/' ) ) . '" target="_blank" rel="noopener">' . esc_html( ais_t( 'apps_form_link' ) ) . '</a></div>';
	if ( ! $new ) {
		echo '<div class="ais-card"><p class="ais-muted" style="margin:0">' . esc_html( ais_t( 'apps_none' ) ) . '</p></div>';
	}
	foreach ( $new as $a ) {
		$kids = json_decode( $a->kids, true ) ?: array();
		echo '<section class="ais-card ais-app">';
		echo '<div class="ais-app__head"><div><span class="ais-tag ais-tag--note">' . esc_html( ais_t( 'apps_status_new' ) ) . '</span> <span class="ais-muted">' . esc_html( ais_date( substr( $a->created, 0, 10 ) ) ) . '</span>';
		echo '<h2>' . esc_html( $a->parent_first . ' ' . $a->parent_last ) . ' <small class="ais-muted">' . esc_html( $rel[ $a->relation ] ?? '' ) . '</small></h2></div></div>';
		echo '<dl class="ais-app__contact"><div><dt>' . esc_html( ais_t( 'phone' ) ) . '</dt><dd dir="ltr"><a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $a->phone ) ) . '">' . esc_html( $a->phone ) . '</a>' . ( $a->phone2 ? ' · ' . esc_html( $a->phone2 ) : '' ) . '</dd></div>';
		echo '<div><dt>' . esc_html( ais_t( 'email' ) ) . '</dt><dd dir="ltr">' . esc_html( $a->email ) . '</dd></div>';
		echo '<div><dt>' . esc_html( ais_t( 'address' ) ) . '</dt><dd>' . esc_html( $a->street . ', ' . $a->zip . ' ' . $a->city ) . '</dd></div></dl>';
		ais_form( 'app_accept', array( 'view' => 'applications' ) );
		echo '<input type="hidden" name="app_id" value="' . (int) $a->id . '">';
		foreach ( $kids as $i => $k ) {
			$age = ais_age( $k['birth'] );
			echo '<div class="ais-app__kid"><label class="ais-check ais-app__take"><input type="checkbox" name="take[' . (int) $i . ']" value="1" checked> <strong>' . esc_html( $k['first'] . ' ' . $k['last'] ) . '</strong></label>';
			echo '<p class="ais-muted">' . esc_html( ( ais_is_ar() && ( $age > 10 || $age < 3 ) ? $age . ' سنة' : ais_t( 'age_years', $age ) ) . ' · ' . ais_date( $k['birth'] ) . ( $k['gender'] ? ' · ' . ( 'f' === $k['gender'] ? ais_t( 'g_f' ) : ais_t( 'g_m' ) ) : '' ) . ' · ' . ais_t( 'prior' ) . ': ' . ( $lv[ $k['level'] ] ?? '' ) . ( $k['school'] ? ' · ' . $k['school'] : '' ) ) . '</p>';
			if ( $k['notes'] ) {
				echo '<p class="ais-app__notes" dir="auto">' . esc_html( $k['notes'] ) . '</p>';
			}
			echo '<span class="ais-chips" role="group" aria-label="' . esc_attr( ais_t( 'classes_of' ) ) . '">';
			foreach ( $classes as $c ) {
				echo '<label class="ais-chip"><input type="checkbox" name="cls[' . (int) $i . '][]" value="' . (int) $c->id . '"><span>' . esc_html( $c->name ) . '</span></label>';
			}
			echo '</span></div>';
		}
		echo '<div class="ais-actions"><button class="btn btn--petrol">' . esc_html( ais_t( 'apps_accept' ) ) . '</button></div></form>';
		echo '<div class="ais-app__more">';
		ais_form( 'app_archive', array( 'view' => 'applications' ), 'ais-inline' );
		echo '<input type="hidden" name="app_id" value="' . (int) $a->id . '"><button class="ais-link">' . esc_html( ais_t( 'apps_archive' ) ) . '</button></form>';
		ais_form( 'app_delete', array( 'view' => 'applications' ), 'ais-inline' );
		echo '<input type="hidden" name="app_id" value="' . (int) $a->id . '"><button class="ais-link ais-link--danger" data-confirm>' . esc_html( ais_t( 'delete' ) ) . '</button></form>';
		echo '</div></section>';
	}
	$done = ais_applications();
	if ( $done ) {
		echo '<details class="ais-card"><summary><strong>' . esc_html( ais_t( 'apps_done', count( $done ) ) ) . '</strong></summary><ul class="ais-simple">';
		foreach ( $done as $a ) {
			$kids = json_decode( $a->kids, true ) ?: array();
			echo '<li><span>' . esc_html( implode( ', ', wp_list_pluck( $kids, 'first' ) ) . ' (' . $a->parent_first . ' ' . $a->parent_last . ')' ) . ' <small class="ais-muted">' . esc_html( ais_date( substr( $a->created, 0, 10 ) ) . ' · ' . ( 'accepted' === $a->status ? ais_t( 'apps_status_accepted' ) : ais_t( 'apps_status_archived' ) ) ) . '</small></span>';
			ais_form( 'app_delete', array( 'view' => 'applications' ), 'ais-inline' );
			echo '<input type="hidden" name="app_id" value="' . (int) $a->id . '"><button class="ais-link ais-link--danger" data-confirm>' . esc_html( ais_t( 'delete' ) ) . '</button></form></li>';
		}
		echo '</ul><p class="ais-muted ais-small">' . esc_html( ais_t( 'apps_delete_hint' ) ) . '</p></details>';
	}
}

/* ---------- Aktionen ---------- */

function ais_get_application( int $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'applications' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
}

add_action(
	'ais_action_app_accept',
	static function () {
		if ( ! ais_can_manage() ) {
			ais_back( 'forbidden' );
		}
		global $wpdb;
		$a = ais_get_application( ais_post_int( 'app_id' ) );
		if ( ! $a || 'new' !== $a->status ) {
			ais_back( 'error', array( 'view' => 'applications' ) );
		}
		$kids = json_decode( $a->kids, true ) ?: array();
		// Eltern-Zugang (Einladungsmail geht automatisch raus, wenn neu).
		list( $pid ) = ais_ensure_user( $a->email, trim( $a->parent_first . ' ' . $a->parent_last ), 'ais_eltern' );
		if ( $pid ) {
			update_user_meta( $pid, 'ais_phone', $a->phone . ( $a->phone2 ? ' / ' . $a->phone2 : '' ) );
		}
		$valid_classes = array_map( 'intval', wp_list_pluck( ais_classes(), 'id' ) );
		$made          = 0;
		foreach ( $kids as $i => $k ) {
			if ( empty( $_POST['take'][ $i ] ) ) { // phpcs:ignore WordPress.Security
				continue;
			}
			$sid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . ais_table( 'students' ) . ' WHERE first_name = %s AND last_name = %s AND birth = %s', $k['first'], $k['last'], $k['birth'] ) ); // phpcs:ignore WordPress.DB
			if ( ! $sid ) {
				$wpdb->insert( ais_table( 'students' ), array( 'first_name' => $k['first'], 'last_name' => $k['last'], 'birth' => $k['birth'], 'created' => current_time( 'mysql' ) ) );
				$sid = (int) $wpdb->insert_id;
			}
			foreach ( (array) ( $_POST['cls'][ $i ] ?? array() ) as $cid ) { // phpcs:ignore WordPress.Security
				$cid = absint( $cid );
				if ( in_array( $cid, $valid_classes, true ) ) {
					$wpdb->replace( ais_table( 'enrollments' ), array( 'class_id' => $cid, 'student_id' => $sid ) );
				}
			}
			if ( $pid ) {
				$wpdb->replace( ais_table( 'guardians' ), array( 'student_id' => $sid, 'user_id' => $pid ) );
			}
			++$made;
		}
		$wpdb->update( ais_table( 'applications' ), array( 'status' => 'accepted', 'handled_by' => get_current_user_id(), 'handled_at' => current_time( 'mysql' ) ), array( 'id' => $a->id ) );
		ais_back( $made ? 'app_accepted' : 'error', array( 'view' => $made ? 'students' : 'applications' ) );
	}
);

add_action(
	'ais_action_app_archive',
	static function () {
		if ( ! ais_can_manage() ) {
			ais_back( 'forbidden' );
		}
		global $wpdb;
		$wpdb->update( ais_table( 'applications' ), array( 'status' => 'archived', 'handled_by' => get_current_user_id(), 'handled_at' => current_time( 'mysql' ) ), array( 'id' => ais_post_int( 'app_id' ) ) );
		ais_back( 'saved', array( 'view' => 'applications' ) );
	}
);

add_action(
	'ais_action_app_delete',
	static function () {
		if ( ! ais_can_manage() ) {
			ais_back( 'forbidden' );
		}
		global $wpdb;
		$wpdb->delete( ais_table( 'applications' ), array( 'id' => ais_post_int( 'app_id' ) ) );
		ais_back( 'deleted', array( 'view' => 'applications' ) );
	}
);
