<?php
/**
 * 0.9.0 Koran-Fortschritt: aktuelle Sure(n) je Schüler (mehrere möglich), Status offen / in Bearbeitung / abgeschlossen.
 * Wird im Unterricht direkt in der Wochenansicht geändert. Die Wochenaufgabe „Sure auswendig lernen“ ohne feste Sure
 * zeigt jedem Kind seine eigene Sure; bei der Bewertung entsteht der Hifz-Eintrag für diese Sure.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ais_surah_statuses(): array {
	return array( 'doing', 'open', 'done' );
}

/** Suren eines Schülers in einer Klasse; ohne $all nur offene und laufende. */
function ais_student_surahs( int $sid, int $cid, bool $all = false ): array {
	global $wpdb;
	$t   = ais_table( 'student_surahs' );
	$sql = $wpdb->prepare( "SELECT * FROM $t WHERE student_id = %d AND class_id = %d", $sid, $cid ); // phpcs:ignore WordPress.DB
	if ( ! $all ) {
		$sql .= " AND status <> 'done'";
	}
	return $wpdb->get_results( $sql . " ORDER BY CASE status WHEN 'doing' THEN 0 WHEN 'open' THEN 1 ELSE 2 END, updated DESC, id ASC" ); // phpcs:ignore WordPress.DB
}

/** Alle Suren einer Klasse: [student_id => Zeilen]; abgeschlossene nur die letzten 30 Tage. */
function ais_class_surahs( int $cid ): array {
	global $wpdb;
	$t    = ais_table( 'student_surahs' );
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE class_id = %d AND ( status <> 'done' OR updated >= %s ) ORDER BY CASE status WHEN 'doing' THEN 0 WHEN 'open' THEN 1 ELSE 2 END, id ASC", $cid, gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	$out  = array();
	foreach ( $rows as $r ) {
		$out[ (int) $r->student_id ][] = $r;
	}
	return $out;
}

/** Erste laufende Sure (für Bewertung → Hifz-Eintrag). */
function ais_student_current_surah( int $sid, int $cid ): int {
	foreach ( ais_student_surahs( $sid, $cid ) as $r ) {
		return (int) $r->surah;
	}
	return 0;
}

/** Sure setzen (neu = in Bearbeitung). Rückgabe: Zeilen-ID. */
function ais_surah_set( int $sid, int $cid, int $surah, string $status = 'doing' ): int {
	global $wpdb;
	$t   = ais_table( 'student_surahs' );
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE student_id = %d AND class_id = %d AND surah = %d", $sid, $cid, $surah ) ); // phpcs:ignore WordPress.DB
	$now = current_time( 'mysql' );
	if ( $row ) {
		if ( $row->status !== $status ) {
			$wpdb->update( $t, array( 'status' => $status, 'updated' => $now, 'by_user' => get_current_user_id() ), array( 'id' => (int) $row->id ) );
			ais_task_log( 0, $cid, 'surah', array( 'student' => $sid, 'surah' => $surah, 'status' => $row->status ), array( 'student' => $sid, 'surah' => $surah, 'status' => $status ) );
		}
		return (int) $row->id;
	}
	$wpdb->insert( $t, array( 'student_id' => $sid, 'class_id' => $cid, 'surah' => $surah, 'status' => $status, 'by_user' => get_current_user_id(), 'created' => $now, 'updated' => $now ) );
	ais_task_log( 0, $cid, 'surah', null, array( 'student' => $sid, 'surah' => $surah, 'status' => $status ) );
	return (int) $wpdb->insert_id;
}

/** Chip-Text: Name der Sure (in Arabisch immer arabisch, sonst Nummer + Umschrift). */
function ais_surah_chip_label( int $s ): string {
	return ais_surah_name( $s );
}

function ais_surah_status_label( string $st ): string {
	return ais_t( 'sur_st_' . ( in_array( $st, ais_surah_statuses(), true ) ? $st : 'doing' ) );
}

/* ---------- Aktionen ---------- */

function ais_surah_check_student( int $sid, int $cid ): void {
	if ( ! ais_can_access_class( $cid ) || ! in_array( $sid, array_map( 'intval', wp_list_pluck( ais_students( $cid ), 'id' ) ), true ) ) {
		ais_back( 'forbidden' );
	}
}

add_action(
	'ais_action_surah_add',
	static function ( $back ) {
		$cid   = ais_post_int( 'class_id' );
		$sid   = ais_post_int( 'student_id' );
		$surah = ais_post_int( 'surah' );
		ais_surah_check_student( $sid, $cid );
		if ( $surah < 1 || $surah > 114 ) {
			ais_back( 'error', $back );
		}
		ais_surah_set( $sid, $cid, $surah, 'doing' );
		ais_back( '', $back + array( 'f' => 'q' ) );
	}
);

/** Antippen: in Bearbeitung → abgeschlossen → offen → in Bearbeitung. */
add_action(
	'ais_action_surah_cycle',
	static function ( $back ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'student_surahs' ) . ' WHERE id = %d', ais_post_int( 'id' ) ) ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			ais_back( 'error', $back );
		}
		ais_surah_check_student( (int) $row->student_id, (int) $row->class_id );
		$next = array( 'doing' => 'done', 'done' => 'open', 'open' => 'doing' );
		ais_surah_set( (int) $row->student_id, (int) $row->class_id, (int) $row->surah, $next[ $row->status ] ?? 'doing' );
		ais_back( '', $back + array( 'f' => 'q' ) );
	}
);

add_action(
	'ais_action_surah_remove',
	static function ( $back ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'student_surahs' ) . ' WHERE id = %d', ais_post_int( 'id' ) ) ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			ais_back( 'error', $back );
		}
		ais_surah_check_student( (int) $row->student_id, (int) $row->class_id );
		ais_task_log( 0, (int) $row->class_id, 'surah_del', array( 'student' => (int) $row->student_id, 'surah' => (int) $row->surah, 'status' => $row->status ), null );
		$wpdb->delete( ais_table( 'student_surahs' ), array( 'id' => (int) $row->id ) );
		ais_back( '', $back + array( 'f' => 'q' ) );
	}
);

/* ---------- Ansicht: Koran-Fortschritt in der Wochenansicht ---------- */

/** Auswahl der 114 Suren, kurze Suren (Dschuz 30) zuerst. */
function ais_sur_pick_select( string $name, int $selected = 0, string $extra = '' ): string {
	$o = '<select name="' . esc_attr( $name ) . '"' . $extra . '><option value="">' . esc_html( ais_t( 'sur_pick' ) ) . '</option><optgroup label="' . esc_attr( ais_t( 'sur_juz30' ) ) . '">';
	for ( $i = 114; $i >= 1; $i-- ) {
		if ( 77 === $i ) {
			$o .= '</optgroup><optgroup label="' . esc_attr( ais_t( 'sur_rest' ) ) . '">';
		}
		$o .= '<option value="' . (int) $i . '"' . selected( $selected, $i, false ) . '>' . esc_html( ais_surah_name( $i ) ) . '</option>';
	}
	return $o . '</optgroup></select>';
}

function ais_week_quran_section( $c, array $students, array $back ): void {
	if ( ! $students ) {
		return;
	}
	$cid   = (int) $c->id;
	$all   = ais_class_surahs( $cid );
	$names = ais_week_short_names( $students );
	$open  = 'q' === ais_get( 'f' );
	echo '<details class="ais-card ais-quran" id="koran"' . ( $open ? ' open' : '' ) . '><summary><h2>' . ais_icon( 'quran' ) . esc_html( ais_t( 'sur_title' ) ) . '</h2></summary>'; // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<p class="ais-muted">' . esc_html( ais_t( 'sur_lead' ) ) . '</p>';
	echo '<p class="ais-legend"><span><i class="ais-sdot ais-sdot--doing"></i>' . esc_html( ais_t( 'sur_st_doing' ) ) . '</span><span><i class="ais-sdot ais-sdot--open"></i>' . esc_html( ais_t( 'sur_st_open' ) ) . '</span><span><i class="ais-sdot ais-sdot--done"></i>' . esc_html( ais_t( 'sur_st_done' ) ) . '</span></p>';
	$b = $back;
	echo '<ul class="ais-qlist">';
	foreach ( $students as $s ) {
		$sid = (int) $s->id;
		echo '<li class="ais-qrow"><strong class="ais-qrow__name" dir="auto">' . esc_html( $names[ $sid ] ) . '</strong><span class="ais-qrow__chips">';
		foreach ( $all[ $sid ] ?? array() as $r ) {
			ais_form( 'surah_cycle', $b, 'ais-inline' );
			echo '<input type="hidden" name="id" value="' . (int) $r->id . '"><button class="ais-schip ais-schip--' . esc_attr( $r->status ) . '" title="' . esc_attr( ais_surah_status_label( $r->status ) . ' – ' . ais_t( 'sur_tap' ) ) . '" aria-label="' . esc_attr( ais_surah_names_ar()[ (int) $r->surah - 1 ] . ' – ' . ais_surah_status_label( $r->status ) . ' – ' . ais_t( 'sur_tap' ) ) . '"><i class="ais-sdot ais-sdot--' . esc_attr( $r->status ) . '"></i><span lang="ar">' . esc_html( ais_surah_names_ar()[ (int) $r->surah - 1 ] ) . '</span></button></form>';
			if ( 'done' === $r->status ) {
				ais_form( 'surah_remove', $b, 'ais-inline' );
				echo '<input type="hidden" name="id" value="' . (int) $r->id . '"><button class="ais-sx" aria-label="' . esc_attr( ais_t( 'delete' ) ) . '" data-confirm>×</button></form>';
			}
		}
		if ( empty( $all[ $sid ] ) ) {
			echo '<span class="ais-muted">' . esc_html( ais_t( 'sur_none' ) ) . '</span>';
		}
		echo '</span>';
		ais_form( 'surah_add', $b, 'ais-qadd' );
		echo '<input type="hidden" name="class_id" value="' . (int) $cid . '"><input type="hidden" name="student_id" value="' . (int) $sid . '">';
		echo ais_sur_pick_select( 'surah', 0, ' aria-label="' . esc_attr( ais_t( 'sur_add_for', $names[ $sid ] ) ) . '" data-autosubmit' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<button class="ais-qbtn" aria-label="' . esc_attr( ais_t( 'sur_add' ) ) . '">+</button></form></li>';
	}
	echo '</ul><p class="ais-muted ais-small">' . esc_html( ais_t( 'sur_hint' ) ) . '</p></details>';
}

/** „Deine Sure: …“ für Elternkarte und Vorschau. */
function ais_task_student_surah_text( $t, int $sid ): string {
	if ( 'hifz' !== (string) $t->type || (int) $t->surah > 0 ) {
		return '';
	}
	$list = array();
	foreach ( ais_student_surahs( $sid, (int) $t->class_id ) as $r ) {
		$list[] = ais_is_ar() ? ais_surah_name( (int) $r->surah ) : ais_surah_name( (int) $r->surah ) . " (\u{2067}" . ais_surah_names_ar()[ (int) $r->surah - 1 ] . "\u{2069})";
	}
	return $list ? implode( ' + ', $list ) : '';
}
