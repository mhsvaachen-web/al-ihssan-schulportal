<?php
/**
 * 0.8.0 Hausaufgaben der Woche: Kalenderwoche je Klasse, Schülergruppen, „Vorwoche übernehmen“,
 * Schnelländerungen (Seite −/+, Buchstabe dazu), Abweichungen für einzelne Schüler, Änderungsprotokoll.
 *
 * Wochenaufgaben sind normale Zeilen in ais_tasks (Spalten week, group_id, source_id, params),
 * damit Abhaken, Sprachaufnahme, Bewertung, Punkte und Elternansicht unverändert weiterlaufen.
 * Regeln: vergangene Wochen sind schreibgeschützt; Kopieren legt neue Zeilen an (source_id);
 * Empfänger werden immer als Schüler-IDs gespeichert, nie über Namen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Arabisches Alphabet in Lernreihenfolge. */
function ais_letters_all(): array {
	return array( 'أ', 'ب', 'ت', 'ث', 'ج', 'ح', 'خ', 'د', 'ذ', 'ر', 'ز', 'س', 'ش', 'ص', 'ض', 'ط', 'ظ', 'ع', 'غ', 'ف', 'ق', 'ك', 'ل', 'م', 'ن', 'ه', 'و', 'ي' );
}

/** Buchstaben aus Freitext: nur bekannte Buchstaben, Reihenfolge des Alphabets, keine Doppelten. */
function ais_letters_clean( string $raw ): array {
	$raw = str_replace( array( 'ا', 'إ', 'آ', 'ة', 'ى' ), array( 'أ', 'أ', 'أ', 'ه', 'ي' ), $raw );
	$out = array();
	foreach ( ais_letters_all() as $l ) {
		if ( false !== mb_strpos( $raw, $l ) ) {
			$out[] = $l;
		}
	}
	return $out;
}

/* ---------- Woche ---------- */

function ais_week_monday( string $d = '' ): string {
	$ts = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? strtotime( $d . ' 12:00:00 UTC' ) : strtotime( ais_today() . ' 12:00:00 UTC' );
	$n  = (int) gmdate( 'N', $ts );
	return gmdate( 'Y-m-d', $ts - ( $n - 1 ) * DAY_IN_SECONDS );
}

function ais_week_add( string $monday, int $weeks ): string {
	return gmdate( 'Y-m-d', strtotime( $monday . ' 12:00:00 UTC' ) + $weeks * 7 * DAY_IN_SECONDS );
}

function ais_week_sunday( string $monday ): string {
	return gmdate( 'Y-m-d', strtotime( $monday . ' 12:00:00 UTC' ) + 6 * DAY_IN_SECONDS );
}

function ais_week_key( string $monday ): string {
	return gmdate( 'o-\WW', strtotime( $monday . ' 12:00:00 UTC' ) );
}

/** Ist die Woche schon vorbei (vor der aktuellen Woche)? Dann nur ansehen. */
function ais_week_is_past( string $monday ): bool {
	return $monday < ais_week_monday();
}

/** „KW 51 · 14.–20.12.2026“ (Daten als LTR-Einheit isoliert). */
function ais_week_label( string $monday ): string {
	$ts  = strtotime( $monday . ' 12:00:00 UTC' );
	$sun = $ts + 6 * DAY_IN_SECONDS;
	$num = (int) gmdate( 'W', $ts );
	$rng = gmdate( 'd.m.', $ts ) . '–' . gmdate( 'd.m.Y', $sun );
	return ais_t( 'wk_label', $num ) . ' · ' . "\u{2066}" . $rng . "\u{2069}";
}

/** Woche einer Aufgabe: Spalte week, sonst aus dem Abgabedatum (ältere Aufgaben). */
function ais_task_week_monday( $t ): string {
	if ( ! empty( $t->week ) && preg_match( '/^(\d{4})-W(\d{2})$/', (string) $t->week, $m ) ) {
		$d = new DateTime( 'now', new DateTimeZone( 'UTC' ) );
		$d->setISODate( (int) $m[1], (int) $m[2], 1 );
		return $d->format( 'Y-m-d' );
	}
	$due = (string) $t->due;
	return ais_week_monday( '' !== $due ? $due : substr( (string) $t->created, 0, 10 ) );
}

function ais_task_editable( $t ): bool {
	return ! ais_week_is_past( ais_task_week_monday( $t ) );
}

/** Aufgaben einer Klasse in einer Woche (neue mit week, ältere über das Abgabedatum). */
function ais_week_tasks( int $cid, string $monday ): array {
	global $wpdb;
	$t = ais_table( 'tasks' );
	return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE class_id = %d AND ( week = %s OR ( week = '' AND due >= %s AND due <= %s ) ) ORDER BY group_id ASC, id ASC", $cid, ais_week_key( $monday ), $monday, ais_week_sunday( $monday ) ) ); // phpcs:ignore WordPress.DB
}

/** Letzte Woche vor $monday mit Aufgaben (bis 12 Wochen zurück, z. B. über Ferien). */
function ais_week_source( int $cid, string $monday ): array {
	for ( $i = 1; $i <= 12; $i++ ) {
		$m = ais_week_add( $monday, -$i );
		$r = ais_week_tasks( $cid, $m );
		if ( $r ) {
			return array( $m, $r );
		}
	}
	return array( '', array() );
}

/* ---------- Parameter (Seite, Buchstaben, Häufigkeit) ---------- */

function ais_task_params( $t ): array {
	$p = json_decode( (string) ( $t->params ?? '' ), true );
	$p = is_array( $p ) ? $p : array();
	return array(
		'page'     => max( 0, (int) ( $p['page'] ?? 0 ) ),
		'letters'  => is_array( $p['letters'] ?? null ) ? array_values( array_filter( array_map( 'strval', $p['letters'] ) ) ) : array(),
		'per_week' => min( 7, max( 0, (int) ( $p['per_week'] ?? 0 ) ) ),
		'split'    => empty( $p['split'] ) ? 0 : 1,
	);
}

function ais_task_params_json( array $p ): string {
	$p = array_filter(
		array(
			'page'     => (int) ( $p['page'] ?? 0 ),
			'letters'  => array_values( (array) ( $p['letters'] ?? array() ) ),
			'per_week' => (int) ( $p['per_week'] ?? 0 ),
			'split'    => empty( $p['split'] ) ? 0 : 1,
		)
	);
	return $p ? (string) wp_json_encode( $p, JSON_UNESCAPED_UNICODE ) : '';
}

/** Kurzzeile „Seite 59 · 5× pro Woche“ in der Sprache der Ansicht (ohne Buchstaben). */
function ais_task_params_line( $t ): string {
	$p   = ais_task_params( $t );
	$out = array();
	if ( $p['page'] ) {
		$out[] = ais_t( 'wk_page_n', $p['page'] );
	}
	if ( $p['per_week'] > 1 ) {
		$out[] = ais_t( 'wk_per_week_n', $p['per_week'] );
	} elseif ( 1 === $p['per_week'] ) {
		$out[] = ais_t( 'wk_once' );
	}
	return implode( ' · ', $out );
}

/** Buchstaben groß und von rechts nach links. */
function ais_task_letters_html( $t ): string {
	$l = ais_task_params( $t )['letters'];
	return $l ? '<p class="ais-letters" dir="rtl" lang="ar">' . esc_html( implode( ' ', $l ) ) . '</p>' : '';
}

/**
 * Kurznamen für Chips: Vorname; bei gleichem Vornamen in der Klasse der volle Name
 * (z. B. „إلياس“ und „إلياس سليم“), notfalls mit Nummer. Zuordnung immer über die ID.
 */
function ais_week_short_names( array $students ): array {
	$count = array();
	foreach ( $students as $s ) {
		$k           = trim( (string) $s->first_name );
		$count[ $k ] = ( $count[ $k ] ?? 0 ) + 1;
	}
	$out  = array();
	$seen = array();
	foreach ( $students as $s ) {
		$n = trim( (string) $s->first_name );
		if ( $count[ $n ] > 1 ) {
			$n = ais_student_name( $s );
		}
		if ( isset( $seen[ $n ] ) ) {
			$n .= ' (' . (int) $s->id . ')';
		}
		$seen[ $n ]             = true;
		$out[ (int) $s->id ] = $n;
	}
	return $out;
}

/* ---------- Gruppen ---------- */

function ais_groups( int $cid ): array {
	global $wpdb;
	$g    = ais_table( 'groups' );
	$gm   = ais_table( 'group_members' );
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $g WHERE class_id = %d ORDER BY sort_order ASC, id ASC", $cid ) ); // phpcs:ignore WordPress.DB
	$enr  = array_map( 'intval', wp_list_pluck( ais_students( $cid ), 'id' ) );
	foreach ( $rows as $r ) {
		$ids        = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT student_id FROM $gm WHERE group_id = %d", (int) $r->id ) ) ); // phpcs:ignore WordPress.DB
		$r->members = array_values( array_intersect( $enr, $ids ) ); // nur eingeschriebene, Reihenfolge der Klassenliste
	}
	return $rows;
}

function ais_group( int $gid ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'groups' ) . ' WHERE id = %d', $gid ) ); // phpcs:ignore WordPress.DB
}

function ais_group_members( int $gid, int $cid ): array {
	foreach ( ais_groups( $cid ) as $g ) {
		if ( (int) $g->id === $gid ) {
			return $g->members;
		}
	}
	return array();
}

function ais_ids_to_col( array $ids ): string {
	$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	return $ids ? ',' . implode( ',', $ids ) . ',' : '';
}

/* ---------- Protokoll ---------- */

function ais_task_log( int $tid, int $cid, string $action, $before = null, $after = null ): void {
	global $wpdb;
	$wpdb->insert(
		ais_table( 'task_log' ),
		array(
			'task_id' => $tid,
			'class_id' => $cid,
			'user_id' => get_current_user_id(),
			'action'  => substr( $action, 0, 20 ),
			'val_before' => null === $before ? '' : (string) wp_json_encode( $before, JSON_UNESCAPED_UNICODE ),
			'val_after' => null === $after ? '' : (string) wp_json_encode( $after, JSON_UNESCAPED_UNICODE ),
			'created' => current_time( 'mysql' ),
		)
	);
}

function ais_task_snapshot( $t ): array {
	return array(
		'week'        => (string) ( $t->week ?? '' ),
		'group_id'    => (int) ( $t->group_id ?? 0 ),
		'student_ids' => (string) $t->student_ids,
		'type'        => (string) $t->type,
		'title'       => (string) $t->title,
		'details'     => (string) $t->details,
		'params'      => (string) ( $t->params ?? '' ),
		'surah'       => (int) $t->surah,
		'due'         => (string) $t->due,
	);
}

/** Gibt es in dieser Woche schon dieselbe Aufgabe für dieselben Schüler? */
function ais_task_is_dup( int $cid, string $week, array $data, int $exclude = 0 ): bool {
	global $wpdb;
	$t = ais_table( 'tasks' );
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE class_id = %d AND week = %s AND id <> %d", $cid, $week, $exclude ) ); // phpcs:ignore WordPress.DB
	foreach ( $rows as $r ) {
		if ( (string) $r->type === (string) $data['type'] && trim( (string) $r->title ) === trim( (string) $data['title'] ) && (string) $r->student_ids === (string) $data['student_ids'] && (string) $r->params === (string) $data['params'] && (int) $r->surah === (int) $data['surah'] ) {
			return true;
		}
	}
	return false;
}

/* ---------- Vorlagen (fest, eigene Vorlagen folgen in 0.8.2) ---------- */

function ais_week_templates(): array {
	return array(
		'quran'   => array( 'hifz', 'wk_tpl_quran', 0, 0 ),
		'letters' => array( 'letters', 'wk_tpl_letters', 0, 5 ),
		'words'   => array( 'arabic', 'wk_tpl_words', 1, 1 ),
		'meaning' => array( 'arabic', 'wk_tpl_meaning', 1, 0 ),
		'reading' => array( 'reading', 'wk_tpl_reading', 1, 0 ),
		'other'   => array( 'other', '', 0, 0 ),
	);
}

/* ---------- Speichern ---------- */

/** Liest das Aufgabenformular. Rückgabe: Datenzeile für ais_tasks oder null bei Fehler. */
function ais_week_read_form( int $cid, string $monday ): ?array {
	$type = sanitize_key( ais_post( 'type' ) );
	$type = isset( ais_task_types()[ $type ] ) ? $type : 'other';
	$title = ais_post( 'ais_title' );
	$surah = 'hifz' === $type || 'reading' === $type ? min( 114, ais_post_int( 'surah' ) ) : 0;
	$from  = $surah ? max( 1, ais_post_int( 'ayah_from' ) ) : 0;
	$to    = $surah ? max( $from, min( ais_ayah_counts()[ $surah - 1 ], ais_post_int( 'ayah_to' ) ) ) : 0;
	if ( '' === $title && $surah ) {
		$title = ais_surah_name( $surah ) . ' ' . $from . '–' . $to;
	}
	if ( '' === $title ) {
		return null;
	}
	$gid     = ais_post_int( 'group_id' );
	$enr     = array_map( 'intval', wp_list_pluck( ais_students( $cid ), 'id' ) );
	$base    = $gid ? ais_group_members( $gid, $cid ) : $enr;
	if ( $gid && ! ais_group( $gid ) ) {
		$gid  = 0;
		$base = $enr;
	}
	$sel = isset( $_POST['students'] ) ? array_values( array_intersect( $enr, array_map( 'intval', (array) $_POST['students'] ) ) ) : array(); // phpcs:ignore WordPress.Security
	$sel = $sel ? $sel : $base;
	if ( ! $sel ) {
		return null;
	}
	$ids   = ( ! $gid && count( $sel ) === count( $enr ) ) ? '' : ais_ids_to_col( $sel );
	$split = $gid && ( array_diff( $base, $sel ) || array_diff( $sel, $base ) ); // Abweichung innerhalb der Gruppe
	$due = ais_post( 'due' );
	$due = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $due ) ? $due : ais_week_sunday( $monday );
	return array(
		'class_id'    => $cid,
		'student_ids' => $ids,
		'type'        => $type,
		'title'       => mb_substr( $title, 0, 190 ),
		'details'     => isset( $_POST['details'] ) ? sanitize_textarea_field( wp_unslash( $_POST['details'] ) ) : '', // phpcs:ignore WordPress.Security
		'surah'       => $surah,
		'ayah_from'   => $from,
		'ayah_to'     => $to,
		'due'         => $due,
		'week'        => ais_week_key( $monday ),
		'group_id'    => $gid,
		'params'      => ais_task_params_json(
			array(
				'page'     => ais_post_int( 'ais_page' ),
				'letters'  => 'letters' === $type ? ais_letters_clean( ais_post( 'letters' ) ) : array(),
				'per_week' => min( 7, ais_post_int( 'per_week' ) ),
				'split'    => $split ? 1 : 0,
			)
		),
	);
}

/** Rücksprung in die Wochenansicht. */
function ais_week_back( int $cid, string $monday, string $msg ): void {
	ais_back( $msg, array( 'view' => 'class', 'id' => (string) $cid, 'tab' => 'week', 'd' => $monday ) );
}

/** Aufgabe laden + prüfen, ob sie bearbeitet werden darf. */
function ais_week_task_or_die() {
	$t = ais_task( ais_post_int( 'task_id' ) );
	if ( ! $t || ! ais_can_access_class( (int) $t->class_id ) ) {
		ais_back( 'forbidden' );
	}
	if ( ! ais_task_editable( $t ) ) {
		ais_week_back( (int) $t->class_id, ais_task_week_monday( $t ), 'wk_past' );
	}
	return $t;
}

add_action(
	'ais_action_week_task_add',
	static function ( $back ) {
		global $wpdb;
		$cid    = ais_post_int( 'class_id' );
		$monday = ais_week_monday( ais_post( 'monday' ) );
		if ( ! ais_can_access_class( $cid ) ) {
			ais_back( 'forbidden' );
		}
		if ( ais_week_is_past( $monday ) ) {
			ais_week_back( $cid, $monday, 'wk_past' );
		}
		$data = ais_week_read_form( $cid, $monday );
		if ( ! $data ) {
			ais_week_back( $cid, $monday, 'error' );
		}
		if ( ais_task_is_dup( $cid, $data['week'], $data ) ) {
			ais_week_back( $cid, $monday, 'wk_dup' );
		}
		$wpdb->insert( ais_table( 'tasks' ), $data + array( 'teacher_id' => get_current_user_id(), 'created' => current_time( 'mysql' ) ) );
		$tid = (int) $wpdb->insert_id;
		ais_task_log( $tid, $cid, 'create', null, $data );
		ais_week_back( $cid, $monday, 'task_saved' );
	}
);

add_action(
	'ais_action_week_task_edit',
	static function ( $back ) {
		global $wpdb;
		$t      = ais_week_task_or_die();
		$cid    = (int) $t->class_id;
		$monday = ais_task_week_monday( $t );
		$mode   = ais_post( 'ais_mode' );
		if ( 'all' === $mode ) {
			$_POST['group_id'] = 0;
			unset( $_POST['students'] );
		}
		$data = ais_week_read_form( $cid, $monday );
		if ( ! $data ) {
			ais_week_back( $cid, $monday, 'error' );
		}
		$before = ais_task_snapshot( $t );
		if ( 'split' === $mode ) {
			// Abweichung: gewählte Schüler bekommen eine eigene Fassung, im Original werden sie entfernt.
			$moved = ais_task_targets( (object) array( 'student_ids' => $data['student_ids'], 'class_id' => $cid ) );
			$rest  = array_values( array_diff( ais_task_targets( $t ), $moved ) );
			if ( ! $rest ) {
				$mode = ''; // alle gewählt → normale Änderung
			} else {
				$data['group_id'] = (int) $t->group_id;
				$data['params']   = ais_task_params_json( array( 'split' => 1 ) + ais_task_params( (object) array( 'params' => $data['params'] ) ) );
				if ( ais_task_is_dup( $cid, $data['week'], $data ) ) {
					ais_week_back( $cid, $monday, 'wk_dup' );
				}
				$wpdb->insert( ais_table( 'tasks' ), $data + array( 'teacher_id' => get_current_user_id(), 'source_id' => (int) $t->id, 'created' => current_time( 'mysql' ) ) );
				$nid = (int) $wpdb->insert_id;
				ais_task_log( $nid, $cid, 'split', $before, $data );
				$op = ais_task_params( $t );
				$op['split'] = 1;
				$wpdb->update( ais_table( 'tasks' ), array( 'student_ids' => ais_ids_to_col( $rest ), 'week' => $data['week'], 'params' => ais_task_params_json( $op ) ), array( 'id' => (int) $t->id ) );
				ais_task_log( (int) $t->id, $cid, 'update', $before, ais_task_snapshot( ais_task( (int) $t->id ) ) );
				ais_week_back( $cid, $monday, 'saved' );
			}
		}
		if ( ais_task_is_dup( $cid, $data['week'], $data, (int) $t->id ) ) {
			ais_week_back( $cid, $monday, 'wk_dup' );
		}
		unset( $data['class_id'] );
		$wpdb->update( ais_table( 'tasks' ), $data, array( 'id' => (int) $t->id ) );
		ais_task_log( (int) $t->id, $cid, 'update', $before, ais_task_snapshot( ais_task( (int) $t->id ) ) );
		ais_week_back( $cid, $monday, 'saved' );
	}
);

/** Ein Tipp: Seite −1 / +1 oder nächster Buchstabe. */
add_action(
	'ais_action_week_quick',
	static function ( $back ) {
		global $wpdb;
		$t      = ais_week_task_or_die();
		$monday = ais_task_week_monday( $t );
		$p      = ais_task_params( $t );
		$what   = ais_post( 'what' );
		if ( 'page_up' === $what ) {
			$p['page'] = min( 999, $p['page'] + 1 );
		} elseif ( 'page_down' === $what ) {
			$p['page'] = max( 1, $p['page'] - 1 );
		} elseif ( 'letter' === $what ) {
			$all  = ais_letters_all();
			$add  = ais_letters_clean( ais_post( 'letter' ) );
			if ( ! $add ) {
				$last = $p['letters'] ? array_search( end( $p['letters'] ), $all, true ) : -1;
				$add  = isset( $all[ (int) $last + 1 ] ) ? array( $all[ (int) $last + 1 ] ) : array();
			}
			$p['letters'] = ais_letters_clean( implode( ' ', array_merge( $p['letters'], $add ) ) );
		}
		$before = ais_task_snapshot( $t );
		$wpdb->update( ais_table( 'tasks' ), array( 'params' => ais_task_params_json( $p ) ), array( 'id' => (int) $t->id ) );
		ais_task_log( (int) $t->id, (int) $t->class_id, 'update', $before, ais_task_snapshot( ais_task( (int) $t->id ) ) );
		ais_week_back( (int) $t->class_id, $monday, '' );
	}
);

add_action(
	'ais_action_week_task_delete',
	static function ( $back ) {
		$t      = ais_week_task_or_die();
		$monday = ais_task_week_monday( $t );
		ais_task_log( (int) $t->id, (int) $t->class_id, 'delete', ais_task_snapshot( $t ), null );
		ais_tasks_purge( array( 'task_id' => (int) $t->id ) );
		ais_week_back( (int) $t->class_id, $monday, 'deleted' );
	}
);

/** Vorwoche übernehmen: neue Zeilen, alte Woche bleibt unverändert. Doppelte werden übersprungen. */
add_action(
	'ais_action_week_copy',
	static function ( $back ) {
		global $wpdb;
		$cid    = ais_post_int( 'class_id' );
		$monday = ais_week_monday( ais_post( 'monday' ) );
		if ( ! ais_can_access_class( $cid ) ) {
			ais_back( 'forbidden' );
		}
		if ( ais_week_is_past( $monday ) ) {
			ais_week_back( $cid, $monday, 'wk_past' );
		}
		list( $src_monday, $src ) = ais_week_source( $cid, $monday );
		$page_up = ! empty( $_POST['page_up'] ); // phpcs:ignore WordPress.Security
		$week    = ais_week_key( $monday );
		$enr     = array_map( 'intval', wp_list_pluck( ais_students( $cid ), 'id' ) );
		$made    = 0;
		$already = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT source_id FROM ' . ais_table( 'tasks' ) . ' WHERE class_id = %d AND week = %s AND source_id > 0', $cid, $week ) ) ); // phpcs:ignore WordPress.DB
		foreach ( $src as $t ) {
			if ( in_array( (int) $t->id, $already, true ) ) {
				continue;
			}
			$gid = (int) ( $t->group_id ?? 0 );
			if ( $gid && ais_group( $gid ) && ! ais_week_is_split( $t ) ) {
				$ids = ais_ids_to_col( ais_group_members( $gid, $cid ) ); // Gruppe: aktuelle Mitglieder
			} elseif ( '' === (string) $t->student_ids ) {
				$ids = '';
			} else {
				$ids = ais_ids_to_col( array_intersect( ais_task_targets( $t ), $enr ) );
			}
			if ( '' !== (string) $t->student_ids && '' === $ids ) {
				continue; // niemand mehr in der Klasse
			}
			$p = ais_task_params( $t );
			if ( $page_up && $p['page'] ) {
				++$p['page'];
			}
			$off  = (int) round( ( strtotime( (string) ( '' !== $t->due ? $t->due : $src_monday ) . ' 12:00:00 UTC' ) - strtotime( $src_monday . ' 12:00:00 UTC' ) ) / DAY_IN_SECONDS );
			$off  = min( 13, max( 0, $off ) );
			$data = array(
				'class_id'    => $cid,
				'student_ids' => $ids,
				'teacher_id'  => get_current_user_id(),
				'type'        => (string) $t->type,
				'title'       => (string) $t->title,
				'details'     => (string) $t->details,
				'surah'       => (int) $t->surah,
				'ayah_from'   => (int) $t->ayah_from,
				'ayah_to'     => (int) $t->ayah_to,
				'due'         => gmdate( 'Y-m-d', strtotime( $monday . ' 12:00:00 UTC' ) + $off * DAY_IN_SECONDS ),
				'week'        => $week,
				'group_id'    => $gid,
				'source_id'   => (int) $t->id,
				'params'      => ais_task_params_json( $p ),
				'created'     => current_time( 'mysql' ),
			);
			if ( ais_task_is_dup( $cid, $week, $data ) ) {
				continue;
			}
			$wpdb->insert( ais_table( 'tasks' ), $data );
			ais_task_log( (int) $wpdb->insert_id, $cid, 'copy', array( 'from' => (int) $t->id ), $data );
			++$made;
		}
		ais_week_back( $cid, $monday, $made ? 'wk_copied' : 'wk_nothing' );
	}
);

/* ---------- Gruppen speichern ---------- */

add_action(
	'ais_action_group_save',
	static function ( $back ) {
		global $wpdb;
		$cid    = ais_post_int( 'class_id' );
		$monday = ais_week_monday( ais_post( 'monday' ) );
		if ( ! ais_can_access_class( $cid ) ) {
			ais_back( 'forbidden' );
		}
		$gid  = ais_post_int( 'group_id' );
		$name = mb_substr( ais_post( 'ais_name' ), 0, 80 );
		$g    = $gid ? ais_group( $gid ) : null;
		if ( $gid && ( ! $g || (int) $g->class_id !== $cid ) ) {
			ais_back( 'forbidden' );
		}
		if ( '' === $name ) {
			$name = ais_t( 'wk_group_n', count( ais_groups( $cid ) ) + ( $g ? 0 : 1 ) );
		}
		if ( $g ) {
			$wpdb->update( ais_table( 'groups' ), array( 'name' => $name ), array( 'id' => $gid ) );
		} else {
			$wpdb->insert( ais_table( 'groups' ), array( 'class_id' => $cid, 'name' => $name, 'sort_order' => count( ais_groups( $cid ) ), 'created' => current_time( 'mysql' ) ) );
			$gid = (int) $wpdb->insert_id;
		}
		$enr = array_map( 'intval', wp_list_pluck( ais_students( $cid ), 'id' ) );
		$sel = array_values( array_intersect( $enr, array_map( 'intval', (array) ( $_POST['students'] ?? array() ) ) ) ); // phpcs:ignore WordPress.Security
		$gm     = ais_table( 'group_members' );
		$old    = ais_group_members( $gid, $cid );
		$before = array();
		foreach ( ais_groups( $cid ) as $og ) {
			$before[ (int) $og->id ] = ais_ids_to_col( $og->members );
		}
		$wpdb->delete( $gm, array( 'group_id' => $gid ) );
		foreach ( $sel as $sid ) {
			// Ein Schüler ist je Klasse in höchstens einer Gruppe.
			$wpdb->query( $wpdb->prepare( "DELETE FROM $gm WHERE class_id = %d AND student_id = %d", $cid, $sid ) ); // phpcs:ignore WordPress.DB
			$wpdb->insert( $gm, array( 'group_id' => $gid, 'student_id' => $sid, 'class_id' => $cid ) );
		}
		ais_task_log( 0, $cid, 'group', array( 'group' => $gid, 'members' => $old ), array( 'group' => $gid, 'name' => $name, 'members' => $sel ) );
		ais_week_sync_groups( $cid, $before );
		ais_week_back( $cid, $monday, 'saved' );
	}
);

add_action(
	'ais_action_group_delete',
	static function ( $back ) {
		global $wpdb;
		$cid    = ais_post_int( 'class_id' );
		$monday = ais_week_monday( ais_post( 'monday' ) );
		$g      = ais_group( ais_post_int( 'group_id' ) );
		if ( ! $g || (int) $g->class_id !== $cid || ! ais_can_access_class( $cid ) ) {
			ais_back( 'forbidden' );
		}
		ais_task_log( 0, $cid, 'group_del', array( 'group' => (int) $g->id, 'name' => $g->name, 'members' => ais_group_members( (int) $g->id, $cid ) ), null );
		$wpdb->delete( ais_table( 'group_members' ), array( 'group_id' => (int) $g->id ) );
		$wpdb->delete( ais_table( 'groups' ), array( 'id' => (int) $g->id ) );
		// Aufgaben behalten ihre Schüler, gelten ab jetzt als „einzelne Schüler“.
		$wpdb->update( ais_table( 'tasks' ), array( 'group_id' => 0 ), array( 'group_id' => (int) $g->id ) );
		ais_week_back( $cid, $monday, 'deleted' );
	}
);

/**
 * Nach einer Gruppenänderung: Gruppenaufgaben der laufenden und künftigen Wochen bekommen die neuen Mitglieder.
 * Vergangene Wochen und Abweichungen (params.split) bleiben, wie sie waren.
 */
function ais_week_sync_groups( int $cid, array $before ): void {
	global $wpdb;
	$t   = ais_table( 'tasks' );
	$now = ais_week_key( ais_week_monday() );
	foreach ( ais_groups( $cid ) as $g ) {
		$ids = ais_ids_to_col( $g->members );
		if ( ( $before[ (int) $g->id ] ?? '' ) === $ids ) {
			continue;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE class_id = %d AND group_id = %d AND week >= %s", $cid, (int) $g->id, $now ) ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $r ) {
			$new = $ids;
			if ( ais_week_is_split( $r ) ) {
				// Abweichung: Schüler bleiben, nur wer die Gruppe verlassen hat, fällt heraus.
				$new = ais_ids_to_col( array_intersect( ais_task_targets( $r ), $g->members ) );
				if ( '' === $new ) {
					continue;
				}
			}
			if ( (string) $r->student_ids === $new ) {
				continue;
			}
			$before_r = ais_task_snapshot( $r );
			$wpdb->update( $t, array( 'student_ids' => $new ), array( 'id' => (int) $r->id ) );
			ais_task_log( (int) $r->id, $cid, 'update', $before_r, array( 'student_ids' => $new ) );
		}
	}
}

/** Abweichung für einzelne Schüler einer Gruppe? */
function ais_week_is_split( $r ): bool {
	return (bool) ais_task_params( $r )['split'];
}

/* ---------- Ansicht ---------- */

function ais_class_tab_week( $c, array $students, array $back ): void {
	$cid    = (int) $c->id;
	$monday = ais_week_monday( ais_get( 'd' ) );
	$past   = ais_week_is_past( $monday );
	$tasks  = ais_week_tasks( $cid, $monday );
	$groups = ais_groups( $cid );
	$names  = ais_week_short_names( $students );
	$back = array( 'view' => 'class', 'id' => (string) $cid, 'tab' => 'week', 'd' => $monday );
	$url  = static function ( string $m ) use ( $cid ): string {
		return ais_url( array( 'view' => 'class', 'id' => (string) $cid, 'tab' => 'week', 'd' => $m ) );
	};

	// Kopf: Woche blättern.
	echo '<section class="ais-card ais-wk-head"><a class="ais-wk-nav" href="' . esc_url( $url( ais_week_add( $monday, -1 ) ) ) . '" aria-label="' . esc_attr( ais_t( 'wk_prev' ) ) . '"><span aria-hidden="true">‹</span></a>';
	echo '<div class="ais-wk-head__mid"><h2>' . esc_html( ais_week_label( $monday ) ) . '</h2>';
	if ( ais_week_monday() !== $monday ) {
		echo '<a class="ais-link" href="' . esc_url( $url( ais_week_monday() ) ) . '">' . esc_html( ais_t( 'wk_goto_this' ) ) . '</a>';
	} else {
		echo '<span class="ais-muted">' . esc_html( ais_t( 'wk_this' ) ) . '</span>';
	}
	echo '</div><a class="ais-wk-nav" href="' . esc_url( $url( ais_week_add( $monday, 1 ) ) ) . '" aria-label="' . esc_attr( ais_t( 'wk_next' ) ) . '"><span aria-hidden="true">›</span></a></section>';

	if ( $past ) {
		echo '<p class="ais-note">' . esc_html( ais_t( 'wk_past_note' ) ) . '</p>';
	} else {
		// Vorwoche übernehmen.
		list( $src_monday, $src ) = ais_week_source( $cid, $monday );
		if ( $src ) {
			$have    = array_map(
				static function ( $t ) {
					return (int) ( $t->source_id ?? 0 );
				},
				$tasks
			);
			$missing = array_filter(
				$src,
				static function ( $t ) use ( $have ) {
					return ! in_array( (int) $t->id, $have, true );
				}
			);
			$copied  = count( $missing ) < count( $src );
			$open    = ! $tasks;
		}
		if ( $src && $missing ) {
			echo '<section class="ais-card ais-wk-copy' . ( $open ? ' is-big' : '' ) . '">';
			echo '<div><strong>' . esc_html( ais_t( $open ? 'wk_copy_title' : 'wk_copy_again' ) ) . '</strong><p class="ais-muted">' . esc_html( ais_t( 'wk_copy_from', ais_t( 'wk_label', (int) gmdate( 'W', strtotime( $src_monday . ' 12:00:00 UTC' ) ) ), count( $missing ) ) ) . '</p>';
			echo '<ul class="ais-wk-copy__list">';
			foreach ( $missing as $t ) {
				echo '<li>' . ais_task_badge( $t->type ) . '<span dir="auto">' . esc_html( $t->title ) . '</span>' . ( ais_task_params_line( $t ) ? '<small class="ais-muted">' . esc_html( ais_task_params_line( $t ) ) . '</small>' : '' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</ul></div>';
			ais_form( 'week_copy', $back, 'ais-wk-copy__form' );
			echo '<input type="hidden" name="class_id" value="' . (int) $cid . '"><input type="hidden" name="monday" value="' . esc_attr( $monday ) . '">';
			echo '<label class="ais-check"><input type="checkbox" name="page_up" value="1"> ' . esc_html( ais_t( 'wk_copy_page_up' ) ) . '</label>';
			echo '<button class="btn ' . ( $open ? 'btn--petrol' : 'btn--soft' ) . '">' . ais_icon( 'redo' ) . esc_html( ais_t( 'wk_copy_btn' ) ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
			if ( $copied && ! $open ) {
				echo '<p class="ais-muted ais-small">' . esc_html( ais_t( 'wk_copy_safe' ) ) . '</p>';
			}
			echo '</section>';
		}
	}

	if ( ! $past ) {
		ais_week_import_box( $c, $students, $monday, $back );
	}

	// Blöcke: je Gruppe, dann ganze Klasse, dann einzelne Schüler.
	$blocks = array();
	foreach ( $groups as $g ) {
		$blocks[ 'g' . $g->id ] = array( $g->name, (int) $g->id, $g->members, array() );
	}
	$blocks['all'] = array( ais_t( 'wk_whole_class' ), 0, array_keys( $names ), array() );
	$blocks['ind'] = array( ais_t( 'wk_individual' ), 0, array(), array() );
	foreach ( $tasks as $t ) {
		$gid = (int) ( $t->group_id ?? 0 );
		if ( $gid && isset( $blocks[ 'g' . $gid ] ) ) {
			$blocks[ 'g' . $gid ][3][] = $t;
		} elseif ( '' === (string) $t->student_ids ) {
			$blocks['all'][3][] = $t;
		} else {
			$blocks['ind'][3][] = $t;
		}
	}
	echo '<div class="ais-wk-blocks">';
	foreach ( $blocks as $key => $b ) {
		list( $label, $gid, $members, $list ) = $b;
		if ( 'ind' === $key && ! $list ) {
			continue;
		}
		if ( 'all' === $key && ! $list && ( $groups || $past ) ) {
			// Ohne Aufgaben nur ein kleiner Knopf „Aufgabe für die ganze Klasse“.
			if ( ! $past ) {
				echo '<section class="ais-card ais-wk-block ais-wk-block--mini">';
				ais_week_add_form( $c, $students, $groups, $monday, $back, 0, ais_t( 'wk_add_all' ) );
				echo '</section>';
			}
			continue;
		}
		echo '<section class="ais-card ais-wk-block"><div class="ais-wk-block__head"><h3>' . ais_icon( 'users' ) . esc_html( $label ) . ( $members ? ' <span class="ais-count">' . count( $members ) . '</span>' : '' ) . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $members && 'all' !== $key ) {
			echo '<p class="ais-wk-names" dir="auto">' . esc_html( implode( ais_is_ar() ? '، ' : ', ', array_map( static function ( $id ) use ( $names ) { return $names[ $id ] ?? '?'; }, $members ) ) ) . '</p>'; // phpcs:ignore Generic.Formatting
		}
		echo '</div>';
		if ( ! $list ) {
			echo '<p class="ais-muted">' . esc_html( ais_t( 'wk_no_tasks' ) ) . '</p>';
		} else {
			echo '<ul class="ais-wk-tasks">';
			foreach ( $list as $t ) {
				ais_week_task_card( $t, $c, $students, $groups, $names, $back, $past );
			}
			echo '</ul>';
		}
		if ( ! $past && 'ind' !== $key ) {
			ais_week_add_form( $c, $students, $groups, $monday, $back, $gid, ais_t( 'wk_add' ) );
		}
		echo '</section>';
	}
	echo '</div>';

	ais_week_quran_section( $c, $students, $back );
	ais_week_preview( $students, $tasks );
	ais_week_groups_editor( $c, $students, $groups, $monday, $back );
	echo '<p class="ais-muted ais-small">' . esc_html( ais_t( 'wk_footer_hint' ) ) . ' <a class="ais-link" href="' . esc_url( ais_url( array( 'view' => 'class', 'id' => (string) $cid, 'tab' => 'tasks' ) ) ) . '">' . esc_html( ais_t( 'wk_all_tasks' ) ) . '</a></p>';
}

/** Eine Aufgabenkarte mit Schnellknöpfen und aufklappbarem Bearbeiten. */
function ais_week_task_card( $t, $c, array $students, array $groups, array $names, array $back, bool $past ): void {
	$targets = ais_task_targets( $t );
	$map     = ais_task_status_map( (int) $t->id );
	$done    = 0;
	foreach ( $targets as $sid ) {
		$done += ais_task_is_done( $map[ $sid ]->status ?? null ) ? 1 : 0;
	}
	$p    = ais_task_params( $t );
	$edit = ! $past && ais_task_editable( $t );
	echo '<li class="ais-wk-task">';
	echo '<div class="ais-wk-task__top">' . ais_task_badge( $t->type ) . '<div class="ais-wk-task__body"><a class="ais-wk-task__title" href="' . esc_url( ais_url( array( 'view' => 'task', 'id' => (string) $t->id ) ) ) . '" dir="auto">' . esc_html( $t->title ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
	$meta = array_filter( array( ais_task_params_line( $t ), $t->surah ? ais_surah_name( (int) $t->surah ) : ( 'hifz' === $t->type ? ais_t( 'imp_surah_each' ) : '' ), ais_task_due_text( (string) $t->due ) ) );
	echo '<span class="ais-muted">' . esc_html( implode( ' · ', $meta ) ) . '</span>';
	if ( ( 0 === (int) ( $t->group_id ?? 0 ) && '' !== (string) $t->student_ids ) || ais_week_is_split( $t ) ) {
		echo '<span class="ais-wk-names" dir="auto">' . esc_html( ais_t( 'wk_for' ) . ' ' . implode( ais_is_ar() ? '، ' : ', ', array_map( static function ( $id ) use ( $names ) { return $names[ $id ] ?? '?'; }, $targets ) ) ) . '</span>'; // phpcs:ignore Generic.Formatting
	}
	echo '</div><span class="ais-wk-task__num" title="' . esc_attr( ais_t( 'wk_done_of' ) ) . '"><b>' . esc_html( $done . '/' . count( $targets ) ) . '</b></span></div>';
	echo ais_task_letters_html( $t ); // phpcs:ignore WordPress.Security.EscapeOutput
	if ( $t->details ) {
		echo '<p class="ais-wk-task__details" dir="auto">' . nl2br( esc_html( $t->details ) ) . '</p>';
	}
	if ( $edit ) {
		echo '<div class="ais-wk-quick">';
		if ( $p['page'] ) {
			foreach ( array( 'page_down' => '−', 'page_up' => '+' ) as $w => $sym ) {
				ais_form( 'week_quick', $back, 'ais-inline' );
				echo '<input type="hidden" name="task_id" value="' . (int) $t->id . '"><input type="hidden" name="what" value="' . esc_attr( $w ) . '"><button class="ais-qbtn" aria-label="' . esc_attr( ais_t( 'page_up' === $w ? 'wk_page_plus' : 'wk_page_minus' ) ) . '">' . esc_html( $sym ) . '</button></form>';
				if ( 'page_down' === $w ) {
					echo '<span class="ais-qval">' . esc_html( ais_t( 'wk_page_n', $p['page'] ) ) . '</span>';
				}
			}
		}
		if ( 'letters' === $t->type ) {
			$all  = ais_letters_all();
			$last = $p['letters'] ? array_search( end( $p['letters'] ), $all, true ) : -1;
			if ( isset( $all[ (int) $last + 1 ] ) ) {
				ais_form( 'week_quick', $back, 'ais-inline' );
				echo '<input type="hidden" name="task_id" value="' . (int) $t->id . '"><input type="hidden" name="what" value="letter"><button class="ais-qbtn ais-qbtn--wide">+ <span lang="ar">' . esc_html( $all[ (int) $last + 1 ] ) . '</span></button></form>';
			}
		}
		echo '<details class="ais-wk-edit"><summary class="ais-link">' . esc_html( ais_t( 'edit' ) ) . '</summary>';
		ais_form( 'week_task_edit', $back, 'ais-form ais-form--grid ais-wk-form' );
		echo '<input type="hidden" name="task_id" value="' . (int) $t->id . '">';
		ais_week_fields( $c, $students, $groups, $t );
		echo '<div class="ais-actions ais-span2"><button class="btn btn--petrol btn--sm">' . esc_html( ais_t( 'save' ) ) . '</button>';
		echo '<button class="btn btn--soft btn--sm" name="ais_mode" value="split" title="' . esc_attr( ais_t( 'wk_split_hint' ) ) . '">' . esc_html( ais_t( 'wk_split' ) ) . '</button>';
		if ( '' !== (string) $t->student_ids ) {
			echo '<button class="btn btn--soft btn--sm" name="ais_mode" value="all">' . esc_html( ais_t( 'wk_assign_all' ) ) . '</button>';
		}
		echo '</div><p class="ais-muted ais-small ais-span2">' . esc_html( ais_t( 'wk_split_hint' ) ) . '</p></form>';
		ais_form( 'week_task_delete', $back, 'ais-inline' );
		echo '<input type="hidden" name="task_id" value="' . (int) $t->id . '"><button type="submit" class="ais-link ais-link--danger" data-confirm>' . esc_html( ais_t( 'delete' ) ) . '</button></form>';
		echo '</details></div>';
	}
	echo '</li>';
}

/** „+ Aufgabe“ mit Vorlagen-Knöpfen. */
function ais_week_add_form( $c, array $students, array $groups, string $monday, array $back, int $gid, string $label ): void {
	echo '<details class="ais-wk-add"><summary class="btn btn--soft btn--sm">' . ais_icon( 'plus' ) . esc_html( $label ) . '</summary>'; // phpcs:ignore WordPress.Security.EscapeOutput
	ais_form( 'week_task_add', $back, 'ais-form ais-form--grid ais-wk-form' );
	echo '<input type="hidden" name="class_id" value="' . (int) $c->id . '"><input type="hidden" name="monday" value="' . esc_attr( $monday ) . '">';
	echo '<fieldset class="ais-field ais-span2"><legend>' . esc_html( ais_t( 'wk_template' ) ) . '</legend><span class="ais-chips ais-wk-tpls">';
	foreach ( ais_week_templates() as $k => $x ) {
		$title = $x[1] ? ais_t( $x[1] ) : '';
		echo '<button type="button" class="ais-chip ais-chip--btn" data-wk-tpl data-type="' . esc_attr( $x[0] ) . '" data-title="' . esc_attr( $title ) . '" data-page="' . (int) $x[2] . '" data-per="' . (int) $x[3] . '">' . ais_icon( ais_task_type( $x[0] )[0] ) . esc_html( 'other' === $k ? ais_t( 'wk_tpl_empty' ) : $title ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</span></fieldset>';
	$def = (object) array( 'id' => 0, 'type' => 'hifz' === $c->type ? 'hifz' : 'arabic', 'title' => '', 'details' => '', 'surah' => 0, 'ayah_from' => 1, 'ayah_to' => 1, 'due' => ais_week_sunday( $monday ), 'group_id' => $gid, 'student_ids' => '', 'params' => '' );
	ais_week_fields( $c, $students, $groups, $def );
	echo '<div class="ais-actions ais-span2"><button class="btn btn--petrol">' . ais_icon( 'tasks' ) . esc_html( ais_t( 'save' ) ) . '</button></div></form></details>'; // phpcs:ignore WordPress.Security.EscapeOutput
}

/** Gemeinsame Felder für Neu und Bearbeiten. */
function ais_week_fields( $c, array $students, array $groups, $t ): void {
	$p   = ais_task_params( $t );
	echo '<fieldset class="ais-field ais-span2"><legend>' . esc_html( ais_t( 'task_type' ) ) . '</legend><span class="ais-typechips">';
	foreach ( ais_task_types() as $k => $x ) {
		echo '<label class="ais-typechip ais-typechip--' . esc_attr( $k ) . '"><input type="radio" name="type" value="' . esc_attr( $k ) . '"' . checked( (string) $t->type, $k, false ) . ' data-task-type><span>' . ais_icon( $x[0] ) . esc_html( ais_task_type_label( $k ) ) . '</span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</span></fieldset>';
	echo '<label class="ais-field ais-span2"><span>' . esc_html( ais_t( 'task_title' ) ) . '</span><input name="ais_title" maxlength="190" required dir="auto" value="' . esc_attr( (string) $t->title ) . '" data-wk-title></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'wk_page' ) ) . ' <em>(' . esc_html( ais_t( 'optional' ) ) . ')</em></span><input type="number" name="ais_page" min="0" max="999" inputmode="numeric" value="' . ( $p['page'] ? (int) $p['page'] : '' ) . '" data-wk-page></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'wk_per_week' ) ) . '</span><select name="per_week" data-wk-per><option value="0">–</option>';
	for ( $i = 1; $i <= 7; $i++ ) {
		echo '<option value="' . (int) $i . '"' . selected( $p['per_week'], $i, false ) . '>' . esc_html( 1 === $i ? ais_t( 'wk_once' ) : ais_t( 'wk_per_week_n', $i ) ) . '</option>';
	}
	echo '</select></label>';
	// Buchstaben (nur bei „Buchstaben schreiben“).
	echo '<div class="ais-field ais-span2" data-wk-letters><span>' . esc_html( ais_t( 'wk_letters' ) ) . '</span><input name="letters" dir="rtl" lang="ar" class="ais-letters-input" value="' . esc_attr( implode( ' ', $p['letters'] ) ) . '" data-wk-letters-input>';
	echo '<span class="ais-letterpad" lang="ar">';
	foreach ( ais_letters_all() as $l ) {
		echo '<button type="button" class="ais-letterbtn' . ( in_array( $l, $p['letters'], true ) ? ' is-on' : '' ) . '" data-letter="' . esc_attr( $l ) . '">' . esc_html( $l ) . '</button>';
	}
	echo '</span><small class="ais-muted">' . esc_html( ais_t( 'wk_letters_hint' ) ) . '</small></div>';
	// Sure (optional, wie bisher; Sure je Schüler folgt in 0.8.1).
	echo '<div class="ais-span2 ais-form--grid ais-taskquran" data-task-quran><label class="ais-field ais-span2"><span>' . esc_html( ais_t( 'surah' ) ) . ' <em>(' . esc_html( ais_t( 'optional' ) ) . ')</em></span><select name="surah" data-surah><option value="0">–</option>';
	for ( $i = 114; $i >= 1; $i-- ) {
		echo '<option value="' . (int) $i . '"' . selected( (int) $t->surah, $i, false ) . '>' . esc_html( ais_surah_name( $i ) ) . '</option>';
	}
	echo '</select></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'ayah_from' ) ) . '</span><input type="number" name="ayah_from" min="1" value="' . (int) max( 1, (int) $t->ayah_from ) . '" inputmode="numeric" data-from></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'ayah_to' ) ) . '</span><input type="number" name="ayah_to" min="1" value="' . (int) max( 1, (int) $t->ayah_to ) . '" inputmode="numeric" data-to' . ( $t->surah ? ' data-keep' : '' ) . '></label></div>';
	echo '<label class="ais-field ais-span2"><span>' . esc_html( ais_t( 'task_details' ) ) . ' <em>(' . esc_html( ais_t( 'optional' ) ) . ')</em></span><textarea name="details" rows="2" dir="auto">' . esc_textarea( (string) $t->details ) . '</textarea></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'task_due' ) ) . '</span><input type="date" name="due" value="' . esc_attr( (string) $t->due ) . '"></label>';
	// Für wen.
	$gid = (int) ( $t->group_id ?? 0 );
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'task_for' ) ) . '</span><select name="group_id" data-wk-group>';
	echo '<option value="0"' . selected( $gid, 0, false ) . '>' . esc_html( ais_t( 'wk_whole_class' ) ) . '</option>';
	foreach ( $groups as $g ) {
		echo '<option value="' . (int) $g->id . '"' . selected( $gid, (int) $g->id, false ) . ' data-members="' . esc_attr( implode( ',', $g->members ) ) . '">' . esc_html( $g->name ) . '</option>';
	}
	echo '</select></label>';
	$sel   = (int) $t->id ? ( '' === (string) $t->student_ids ? array() : ais_task_targets( $t ) ) : array();
	$short = ais_week_short_names( $students );
	echo '<details class="ais-field ais-span2 ais-wk-who"' . ( $sel && ! $gid ? ' open' : '' ) . '><summary class="ais-link">' . esc_html( ais_t( 'wk_pick_students' ) ) . '</summary><span class="ais-chips">';
	foreach ( $students as $s ) {
		echo '<label class="ais-chip"><input type="checkbox" name="students[]" value="' . (int) $s->id . '"' . checked( in_array( (int) $s->id, $sel, true ), true, false ) . '><span dir="auto">' . esc_html( $short[ (int) $s->id ] ) . '</span></label>';
	}
	echo '</span><small class="ais-muted">' . esc_html( ais_t( 'wk_pick_hint' ) ) . '</small></details>';
}

/** Vorschau: was jedes Kind in dieser Woche sieht. */
function ais_week_preview( array $students, array $tasks ): void {
	if ( ! $students || ! $tasks ) {
		return;
	}
	echo '<details class="ais-card ais-wk-preview"><summary><h2>' . ais_icon( 'eye' ) . esc_html( ais_t( 'wk_preview' ) ) . '</h2></summary><p class="ais-muted">' . esc_html( ais_t( 'wk_preview_lead' ) ) . '</p><ul class="ais-wk-plist">'; // phpcs:ignore WordPress.Security.EscapeOutput
	foreach ( $students as $s ) {
		$mine = array();
		foreach ( $tasks as $t ) {
			if ( in_array( (int) $s->id, ais_task_targets( $t ), true ) ) {
				$mine[] = $t;
			}
		}
		echo '<li' . ( $mine ? '' : ' class="is-empty"' ) . '><strong dir="auto">' . esc_html( ais_student_name( $s ) ) . '</strong>';
		if ( ! $mine ) {
			echo '<span class="ais-muted">' . esc_html( ais_t( 'wk_preview_none' ) ) . '</span>';
		} else {
			echo '<ol>';
			foreach ( $mine as $t ) {
				$line = ais_task_params_line( $t );
				$l    = ais_task_params( $t )['letters'];
				$sur  = function_exists( 'ais_task_student_surah_text' ) ? ais_task_student_surah_text( $t, (int) $s->id ) : '';
				$line = implode( ' · ', array_filter( array( $line, $sur ) ) );
				echo '<li><span dir="auto">' . esc_html( $t->title ) . '</span>' . ( $line ? ' <small class="ais-muted">' . esc_html( $line ) . '</small>' : '' ) . ( $l ? ' <small lang="ar" dir="rtl">' . esc_html( implode( ' ', $l ) ) . '</small>' : '' ) . '</li>';
			}
			echo '</ol>';
		}
		echo '</li>';
	}
	echo '</ul></details>';
}

/** Gruppen anlegen und bearbeiten. */
function ais_week_groups_editor( $c, array $students, array $groups, string $monday, array $back ): void {
	$cid     = (int) $c->id;
	$in      = array();
	foreach ( $groups as $g ) {
		foreach ( $g->members as $sid ) {
			$in[ $sid ] = $g->name;
		}
	}
	$short   = ais_week_short_names( $students );
	$without = array();
	foreach ( $students as $s ) {
		if ( ! isset( $in[ (int) $s->id ] ) ) {
			$without[] = $short[ (int) $s->id ];
		}
	}
	echo '<details class="ais-card ais-wk-groups"' . ( $groups ? '' : ' open' ) . '><summary><h2>' . ais_icon( 'users' ) . esc_html( ais_t( 'wk_groups' ) ) . ( $groups ? ' <span class="ais-count">' . count( $groups ) . '</span>' : '' ) . '</h2></summary>'; // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<p class="ais-muted">' . esc_html( ais_t( 'wk_groups_lead' ) ) . '</p>';
	if ( $groups && $without ) {
		echo '<p class="ais-note" dir="auto">' . esc_html( ais_t( 'wk_without_group' ) . ' ' . implode( ais_is_ar() ? '، ' : ', ', $without ) ) . '</p>';
	}
	foreach ( array_merge( $groups, array( null ) ) as $g ) {
		$gid = $g ? (int) $g->id : 0;
		echo '<div class="ais-wk-group">';
		ais_form( 'group_save', $back, 'ais-form' );
		echo '<input type="hidden" name="class_id" value="' . (int) $cid . '"><input type="hidden" name="monday" value="' . esc_attr( $monday ) . '"><input type="hidden" name="group_id" value="' . (int) $gid . '">';
		echo '<label class="ais-field"><span>' . esc_html( $g ? ais_t( 'wk_group_name' ) : ais_t( 'wk_group_new' ) ) . '</span><input name="ais_name" maxlength="80" dir="auto" value="' . esc_attr( $g ? $g->name : ais_t( 'wk_group_n', count( $groups ) + 1 ) ) . '"></label>';
		echo '<span class="ais-chips">';
		foreach ( $students as $s ) {
			$sid   = (int) $s->id;
			$mine  = $g && in_array( $sid, $g->members, true );
			$other = ! $mine && isset( $in[ $sid ] ) ? $in[ $sid ] : '';
			echo '<label class="ais-chip' . ( $other ? ' is-other' : '' ) . '"><input type="checkbox" name="students[]" value="' . (int) $sid . '"' . checked( $mine, true, false ) . '><span dir="auto">' . esc_html( $short[ $sid ] ) . ( $other ? ' <small>(' . esc_html( $other ) . ')</small>' : '' ) . '</span></label>';
		}
		echo '</span><div class="ais-actions"><button class="btn btn--sm ' . ( $g ? 'btn--soft' : 'btn--petrol' ) . '">' . esc_html( $g ? ais_t( 'save' ) : ais_t( 'wk_group_create' ) ) . '</button></div></form>';
		if ( $g ) {
			ais_form( 'group_delete', $back, 'ais-inline' );
			echo '<input type="hidden" name="class_id" value="' . (int) $cid . '"><input type="hidden" name="monday" value="' . esc_attr( $monday ) . '"><input type="hidden" name="group_id" value="' . (int) $gid . '"><button type="submit" class="ais-link ais-link--danger" data-confirm>' . esc_html( ais_t( 'wk_group_delete' ) ) . '</button></form>';
		}
		echo '</div>';
	}
	echo '<p class="ais-muted ais-small">' . esc_html( ais_t( 'wk_groups_hint' ) ) . '</p></details>';
}

/* ---------- Eltern: „Heute geübt“ bei Aufgaben mit Häufigkeit ---------- */

add_action(
	'ais_action_task_rep',
	static function ( $back ) {
		global $wpdb;
		$t   = ais_task( ais_post_int( 'task_id' ) );
		$sid = ais_post_int( 'student_id' );
		if ( ! $t || ! ais_can_mark_for( $sid ) || ! in_array( $sid, ais_task_targets( $t ), true ) ) {
			ais_back( 'forbidden' );
		}
		$per = ais_task_params( $t )['per_week'];
		$old = ais_task_status_map( (int) $t->id )[ $sid ] ?? null;
		if ( $per < 2 || ( $old && in_array( $old->status, array( 'done', 'ok' ), true ) ) ) {
			ais_back( 'saved', $back );
		}
		$reps = min( $per, (int) ( $old->reps ?? 0 ) + 1 );
		$data = array( 'reps' => $reps, 'status' => $reps >= $per ? 'done' : '', 'done_by' => get_current_user_id(), 'done_at' => current_time( 'mysql' ) );
		if ( $old ) {
			$wpdb->update( ais_table( 'task_status' ), $data, array( 'id' => (int) $old->id ) );
		} else {
			$wpdb->insert( ais_table( 'task_status' ), $data + array( 'task_id' => (int) $t->id, 'student_id' => $sid ) );
		}
		ais_back( $reps >= $per ? 'task_done' : 'saved', $back );
	}
);

/** Zähler „2 von 5 geübt“ für die Elternkarte. */
function ais_task_reps_html( $t, int $sid, bool $can_mark, array $back ): string {
	$per = ais_task_params( $t )['per_week'];
	if ( $per < 2 ) {
		return '';
	}
	$reps = (int) ( $t->reps ?? 0 );
	$out  = '<div class="ais-reps"><span class="ais-reps__dots" role="img" aria-label="' . esc_attr( ais_t( 'wk_reps', $reps, $per ) ) . '">';
	for ( $i = 1; $i <= $per; $i++ ) {
		$out .= '<i class="' . ( $i <= $reps ? 'is-on' : '' ) . '"></i>';
	}
	$out .= '</span><span class="ais-muted">' . esc_html( ais_t( 'wk_reps', $reps, $per ) ) . '</span>';
	if ( $can_mark && $reps < $per && ! in_array( (string) $t->status, array( 'done', 'ok' ), true ) ) {
		ob_start();
		ais_form( 'task_rep', $back, 'ais-inline' );
		echo '<input type="hidden" name="task_id" value="' . (int) $t->id . '"><input type="hidden" name="student_id" value="' . (int) $sid . '"><button class="btn btn--soft btn--sm">' . ais_icon( 'check' ) . esc_html( ais_t( 'wk_rep_btn' ) ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
		$out .= ob_get_clean();
	}
	return $out . '</div>';
}
