<?php
/**
 * 0.4.0 Aufgaben: Lehrkraft gibt Aufgaben (ganze Klasse oder einzelne Schüler),
 * Eltern bzw. Schüler haken „Erledigt“ ab (optional mit Foto/Notiz), Lehrkraft bestätigt → Punkte.
 * Fotos liegen in uploads/ais-private/tasks/ mit Zufallsnamen, werden verkleinert (ohne GPS/EXIF),
 * nur über das Portal mit Rechteprüfung ausgeliefert und nach 60 Tagen automatisch gelöscht.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const AIS_TASK_POINTS      = 5;
const AIS_TASK_PHOTO_DAYS  = 60;
const AIS_TASK_PHOTO_BYTES = 12582912; // 12 MB (Handyfotos), wird danach verkleinert.
const AIS_TASK_AUDIO_BYTES = 26214400; // 25 MB (Sprachaufnahme, eine Handy-Aufnahme von 5 Min. hat meist 2–5 MB).
const AIS_TASK_AUDIO_TYPES = array(
	'webm' => 'audio/webm',
	'ogg'  => 'audio/ogg',
	'm4a'  => 'audio/mp4',
	'mp3'  => 'audio/mpeg',
	'aac'  => 'audio/aac',
	'wav'  => 'audio/wav',
);

/* ---------- Grunddaten ---------- */

function ais_task_types(): array {
	return array(
		'hifz'    => array( 'quran', 'Sure / Verse auswendig', 'حفظ سورة / آيات', 'Memorise surah / verses' ),
		'reading' => array( 'mic', 'Lesen / Rezitieren', 'القراءة والتلاوة', 'Reading / recitation' ),
		'letters' => array( 'pencil', 'Buchstaben schreiben', 'كتابة الحروف', 'Writing letters' ),
		'arabic'  => array( 'sheet', 'Arabisch-Übung', 'تمرين في العربية', 'Arabic exercise' ),
		'other'   => array( 'star', 'Sonstiges', 'أخرى', 'Other' ),
	);
}

function ais_task_type( string $t ): array {
	$all = ais_task_types();
	return $all[ $t ] ?? $all['other'];
}

function ais_task_type_label( string $t ): string {
	$x = ais_task_type( $t );
	return ais_pick( $x[1], $x[2], $x[3] );
}

function ais_task_badge( string $t ): string {
	return '<span class="ais-ttype ais-ttype--' . esc_attr( isset( ais_task_types()[ $t ] ) ? $t : 'other' ) . '" title="' . esc_attr( ais_task_type_label( $t ) ) . '">' . ais_icon( ais_task_type( $t )[0] ) . '</span>';
}

function ais_task( int $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'tasks' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
}

function ais_tasks_of_class( int $cid, int $limit = 60 ): array {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'tasks' ) . ' WHERE class_id = %d ORDER BY created DESC, id DESC LIMIT %d', $cid, $limit ) ); // phpcs:ignore WordPress.DB
}

/** Schüler-IDs, für die eine Aufgabe gilt. */
function ais_task_targets( $t ): array {
	if ( '' === (string) $t->student_ids ) {
		return array_map( 'intval', wp_list_pluck( ais_students( (int) $t->class_id ), 'id' ) );
	}
	return array_values( array_filter( array_map( 'intval', explode( ',', trim( $t->student_ids, ',' ) ) ) ) );
}

/** Status je Schüler einer Aufgabe: [student_id => Zeile]. */
function ais_task_status_map( int $tid ): array {
	global $wpdb;
	$out = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'task_status' ) . ' WHERE task_id = %d', $tid ) ) as $r ) { // phpcs:ignore WordPress.DB
		$out[ (int) $r->student_id ] = $r;
	}
	return $out;
}

/** Aufgaben eines Schülers (neueste zuerst), mit seinem Status. */
function ais_tasks_for_student( int $sid, int $limit = 40, int $days = 0 ): array {
	global $wpdb;
	$cids = ais_student_class_ids( $sid );
	if ( ! $cids ) {
		return array();
	}
	$t   = ais_table( 'tasks' );
	$st  = ais_table( 'task_status' );
	$sql = "SELECT t.*, s.status, s.note AS s_note, s.photo, s.audio, s.grade, s.reps, s.done_at, s.checked_at FROM $t t LEFT JOIN $st s ON s.task_id = t.id AND s.student_id = %d WHERE t.class_id IN (" . implode( ',', array_map( 'intval', $cids ) ) . ") AND (t.student_ids = '' OR t.student_ids LIKE %s)";
	$arg = array( $sid, '%,' . $sid . ',%' );
	if ( $days ) {
		$sql  .= ' AND t.created >= %s';
		$arg[] = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
	}
	$sql  .= ' ORDER BY t.created DESC, t.id DESC LIMIT %d';
	$arg[] = $limit;
	return $wpdb->get_results( $wpdb->prepare( $sql, $arg ) ); // phpcs:ignore WordPress.DB
}

/** Fällig = Fälligkeitsdatum erreicht oder schon bearbeitet. Nur fällige Aufgaben zählen für die Quote. */
function ais_task_counts_toward( ?string $status, string $due ): bool {
	return null !== $status && '' !== $status ? true : ( '' === $due || $due <= ais_today() );
}

function ais_task_is_done( ?string $status ): bool {
	return in_array( $status, array( 'done', 'ok' ), true );
}

/** Quote eines Schülers über die letzten 90 Tage. */
function ais_task_stats( int $sid ): array {
	$n = 0;
	$d = 0;
	foreach ( ais_tasks_for_student( $sid, 200, 90 ) as $t ) {
		if ( ais_task_counts_toward( $t->status, (string) $t->due ) ) {
			++$n;
			$d += ais_task_is_done( $t->status ) ? 1 : 0;
		}
	}
	return array( 'n' => $n, 'done' => $d, 'pct' => $n ? $d / $n : null );
}

function ais_task_state( ?string $status, string $due ): string {
	if ( 'ok' === $status || 'done' === $status || 'redo' === $status ) {
		return $status;
	}
	return ( '' !== $due && $due < ais_today() ) ? 'late' : 'open';
}

function ais_task_chip( ?string $status, string $due ): string {
	$s     = ais_task_state( $status, $due );
	$icons = array( 'ok' => 'check', 'done' => 'clock', 'redo' => 'redo', 'late' => 'bell', 'open' => 'tasks' );
	return '<span class="ais-tchip ais-tchip--' . esc_attr( $s ) . '">' . ais_icon( $icons[ $s ] ) . esc_html( ais_t( 'ts_' . $s ) ) . '</span>';
}

function ais_task_due_text( string $due ): string {
	if ( '' === $due ) {
		return '';
	}
	$diff = (int) round( ( strtotime( $due ) - strtotime( ais_today() ) ) / DAY_IN_SECONDS );
	if ( 0 === $diff ) {
		return ais_t( 'due_today' );
	}
	if ( 1 === $diff ) {
		return ais_t( 'due_tomorrow' );
	}
	return ais_t( 'due_on', ais_date( $due ) );
}

/* ---------- Rechte ---------- */

/** Darf die angemeldete Person (Elternteil oder der Schüler selbst) die Aufgabe für diesen Schüler abhaken? */
function ais_can_mark_for( int $sid ): bool {
	$uid = get_current_user_id();
	if ( in_array( $uid, ais_student_guardian_ids( $sid ), true ) ) {
		return true;
	}
	$me = ais_student_of_user( $uid );
	return $me && (int) $me->id === $sid;
}

/* ---------- Fotos ---------- */

function ais_task_photo_dir(): string {
	$up  = wp_upload_dir( null, false );
	$dir = trailingslashit( $up['basedir'] ) . 'ais-private/tasks';
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
		// Apache: Zugriff sperren. nginx: Dateinamen sind zufällig (32 Zeichen), Auslieferung nur über das Portal.
		@file_put_contents( dirname( $dir ) . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
		@file_put_contents( dirname( $dir ) . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore
		@file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore
	}
	return $dir;
}

/** Speichert ein hochgeladenes Foto verkleinert und ohne Metadaten. Rückgabe: Name, '' (kein Foto) oder false (Fehler). */
function ais_task_store_photo() {
	if ( empty( $_FILES['photo'] ) || ! isset( $_FILES['photo']['error'] ) || UPLOAD_ERR_NO_FILE === (int) $_FILES['photo']['error'] ) { // phpcs:ignore WordPress.Security
		return '';
	}
	$f = $_FILES['photo']; // phpcs:ignore WordPress.Security
	if ( UPLOAD_ERR_OK !== (int) $f['error'] || (int) $f['size'] > AIS_TASK_PHOTO_BYTES || ! is_uploaded_file( $f['tmp_name'] ) ) {
		return false;
	}
	$info = @getimagesize( $f['tmp_name'] ); // phpcs:ignore
	if ( ! $info || ! in_array( $info['mime'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
		return false;
	}
	$ed = wp_get_image_editor( $f['tmp_name'], array( 'mime_type' => $info['mime'] ) );
	if ( is_wp_error( $ed ) ) {
		return false;
	}
	if ( method_exists( $ed, 'maybe_exif_rotate' ) && 'image/jpeg' === $info['mime'] ) {
		$ed->maybe_exif_rotate();
	}
	$ed->resize( 1600, 1600, false );
	$ed->set_quality( 78 );
	$name  = strtolower( wp_generate_password( 32, false, false ) );
	$saved = $ed->save( ais_task_photo_dir() . '/' . $name . '.jpg', 'image/jpeg' );
	return is_wp_error( $saved ) ? false : $name;
}

function ais_task_photo_url( string $name ): string {
	return add_query_arg( 'ais_photo', rawurlencode( $name ), site_url( '/' ) );
}

function ais_task_delete_photo( string $name ): void {
	if ( preg_match( '/^[a-z0-9]{32}$/', $name ) ) {
		$p = ais_task_photo_dir() . '/' . $name . '.jpg';
		if ( file_exists( $p ) ) {
			wp_delete_file( $p );
		}
	}
}

/* ---------- 0.6.0 Sprachaufnahmen (Hifz/Lesen) ---------- */

/** Bei welchen Aufgaben kann eine Aufnahme hochgeladen werden? */
function ais_task_wants_audio( $t ): bool {
	return in_array( (string) $t->type, array( 'hifz', 'reading', 'letters' ), true );
}

/** Speichert eine Sprachaufnahme. Rückgabe: Dateiname (zufall.ext), '' (keine) oder false (Fehler). */
function ais_task_store_audio() {
	if ( empty( $_FILES['audio'] ) || ! isset( $_FILES['audio']['error'] ) || UPLOAD_ERR_NO_FILE === (int) $_FILES['audio']['error'] ) { // phpcs:ignore WordPress.Security
		return '';
	}
	$f = $_FILES['audio']; // phpcs:ignore WordPress.Security
	if ( UPLOAD_ERR_OK !== (int) $f['error'] || (int) $f['size'] < 500 || (int) $f['size'] > AIS_TASK_AUDIO_BYTES || ! is_uploaded_file( $f['tmp_name'] ) ) {
		return false;
	}
	$mime = function_exists( 'finfo_open' ) ? (string) finfo_file( finfo_open( FILEINFO_MIME_TYPE ), $f['tmp_name'] ) : '';
	$head = (string) file_get_contents( $f['tmp_name'], false, null, 0, 16 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$ext  = '';
	if ( "\x1a\x45\xdf\xa3" === substr( $head, 0, 4 ) ) {
		$ext = 'webm';
	} elseif ( 'OggS' === substr( $head, 0, 4 ) ) {
		$ext = 'ogg';
	} elseif ( 'ftyp' === substr( $head, 4, 4 ) ) {
		$ext = 'm4a';
	} elseif ( 'ID3' === substr( $head, 0, 3 ) || ( strlen( $head ) > 1 && "\xff" === $head[0] && ( ord( $head[1] ) & 0xE0 ) === 0xE0 ) ) {
		$ext = ( 'audio/aac' === $mime || 'audio/x-hx-aac-adts' === $mime ) ? 'aac' : 'mp3';
	} elseif ( 'RIFF' === substr( $head, 0, 4 ) && 'WAVE' === substr( $head, 8, 4 ) ) {
		$ext = 'wav';
	}
	if ( '' === $ext ) {
		return false;
	}
	$name = strtolower( wp_generate_password( 32, false, false ) ) . '.' . $ext;
	return move_uploaded_file( $f['tmp_name'], ais_task_photo_dir() . '/' . $name ) ? $name : false;
}

function ais_task_audio_ok( string $name ): bool {
	return (bool) preg_match( '/^[a-z0-9]{32}\.(webm|ogg|m4a|mp3|aac|wav)$/', $name );
}

function ais_task_audio_url( string $name ): string {
	return add_query_arg( 'ais_audio', rawurlencode( $name ), site_url( '/' ) );
}

function ais_task_delete_audio( string $name ): void {
	if ( ais_task_audio_ok( $name ) ) {
		$p = ais_task_photo_dir() . '/' . $name;
		if ( file_exists( $p ) ) {
			wp_delete_file( $p );
		}
	}
}

/** Foto und Aufnahme eines Status-Eintrags löschen. */
function ais_task_delete_files( $r ): void {
	ais_task_delete_photo( (string) ( $r->photo ?? '' ) );
	ais_task_delete_audio( (string) ( $r->audio ?? '' ) );
}

function ais_task_audio_player( string $name, string $label ): string {
	return '<audio class="ais-audio" controls preload="metadata" src="' . esc_url( ais_task_audio_url( $name ) ) . '" aria-label="' . esc_attr( $label ) . '"></audio>';
}

/** Aufnahme nur für Berechtigte ausliefern, mit Range-Anfragen (Safari/iPhone braucht sie zum Abspielen). */
add_action(
	'init',
	static function () {
		if ( ! isset( $_GET['ais_audio'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		global $wpdb;
		$name = strtolower( sanitize_file_name( wp_unslash( $_GET['ais_audio'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$row  = ais_task_audio_ok( $name ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT s.student_id, t.class_id FROM ' . ais_table( 'task_status' ) . ' s JOIN ' . ais_table( 'tasks' ) . ' t ON t.id = s.task_id WHERE s.audio = %s', $name ) ) : null; // phpcs:ignore WordPress.DB
		$file = ais_task_photo_dir() . '/' . $name;
		if ( ! $row || ! is_user_logged_in() || ! ( ais_can_access_class( (int) $row->class_id ) || ais_can_view_student( (int) $row->student_id ) ) || ! file_exists( $file ) ) {
			status_header( 404 );
			exit;
		}
		$size  = filesize( $file );
		$start = 0;
		$end   = $size - 1;
		$ext   = pathinfo( $name, PATHINFO_EXTENSION );
		header( 'Content-Type: ' . ( AIS_TASK_AUDIO_TYPES[ $ext ] ?? 'application/octet-stream' ) );
		header( 'Accept-Ranges: bytes' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: private, max-age=0' );
		header( 'X-Content-Type-Options: nosniff' );
		if ( isset( $_SERVER['HTTP_RANGE'] ) && preg_match( '/bytes=(\d*)-(\d*)/', (string) $_SERVER['HTTP_RANGE'], $m ) ) { // phpcs:ignore WordPress.Security
			if ( '' === $m[1] ) {
				$start = max( 0, $size - (int) $m[2] );
			} else {
				$start = (int) $m[1];
				$end   = '' === $m[2] ? $end : min( $end, (int) $m[2] );
			}
			if ( $start > $end || $start >= $size ) {
				status_header( 416 );
				header( 'Content-Range: bytes */' . $size );
				exit;
			}
			status_header( 206 );
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
		}
		header( 'Content-Length: ' . ( $end - $start + 1 ) );
		$fh = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fseek( $fh, $start );
		$left = $end - $start + 1;
		while ( $left > 0 && ! feof( $fh ) ) {
			$chunk = fread( $fh, (int) min( 65536, $left ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput
			$left -= strlen( $chunk );
			flush();
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	},
	2
);

/** Foto nur für berechtigte Personen ausliefern. */
add_action(
	'init',
	static function () {
		if ( ! isset( $_GET['ais_photo'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		global $wpdb;
		$name = strtolower( sanitize_key( wp_unslash( $_GET['ais_photo'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$row  = preg_match( '/^[a-z0-9]{32}$/', $name ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT s.student_id, t.class_id FROM ' . ais_table( 'task_status' ) . ' s JOIN ' . ais_table( 'tasks' ) . ' t ON t.id = s.task_id WHERE s.photo = %s', $name ) ) : null; // phpcs:ignore WordPress.DB
		$file = ais_task_photo_dir() . '/' . $name . '.jpg';
		if ( ! $row || ! is_user_logged_in() || ! ( ais_can_access_class( (int) $row->class_id ) || ais_can_view_student( (int) $row->student_id ) ) || ! file_exists( $file ) ) {
			status_header( 404 );
			exit;
		}
		nocache_headers();
		header( 'Content-Type: image/jpeg' );
		header( 'Content-Length: ' . filesize( $file ) );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: private, no-store' );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	},
	2
);

/** Täglich: Fotos älter als 60 Tage löschen (Datenschutz). */
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'ais_tasks_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ais_tasks_cleanup' );
		}
	}
);
add_action(
	'ais_tasks_cleanup',
	static function () {
		global $wpdb;
		$st   = ais_table( 'task_status' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, photo, audio FROM $st WHERE (photo <> '' OR audio <> '') AND done_at < %s", gmdate( 'Y-m-d H:i:s', time() - AIS_TASK_PHOTO_DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		foreach ( (array) $rows as $r ) {
			ais_task_delete_files( $r );
			$wpdb->update( $st, array( 'photo' => '', 'audio' => '' ), array( 'id' => (int) $r->id ) );
		}
	}
);

/** Aufgaben/Status samt Fotos löschen: ['class_id' => n] oder ['student_id' => n] oder ['task_id' => n]. */
function ais_tasks_purge( array $where ): void {
	global $wpdb;
	$t  = ais_table( 'tasks' );
	$st = ais_table( 'task_status' );
	if ( isset( $where['student_id'] ) ) {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, photo, audio FROM $st WHERE student_id = %d", (int) $where['student_id'] ) ); // phpcs:ignore WordPress.DB
	} else {
		$tids = isset( $where['task_id'] ) ? array( (int) $where['task_id'] ) : array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE class_id = %d", (int) $where['class_id'] ) ) ); // phpcs:ignore WordPress.DB
		$rows = $tids ? $wpdb->get_results( "SELECT id, photo, audio FROM $st WHERE task_id IN (" . implode( ',', $tids ) . ')' ) : array(); // phpcs:ignore WordPress.DB
	}
	foreach ( (array) $rows as $r ) {
		ais_task_delete_files( $r );
		$wpdb->delete( $st, array( 'id' => (int) $r->id ) );
	}
	if ( isset( $where['task_id'] ) ) {
		$wpdb->delete( $t, array( 'id' => (int) $where['task_id'] ) );
	} elseif ( isset( $where['class_id'] ) ) {
		$wpdb->delete( $t, array( 'class_id' => (int) $where['class_id'] ) );
	}
}

/* ---------- Hausaufgabe aus dem Unterrichtstagebuch → Aufgabe ---------- */

add_action(
	'ais_lesson_saved',
	static function ( int $lid, int $cid ) {
		global $wpdb;
		$l = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'lessons' ) . ' WHERE id = %d', $lid ) ); // phpcs:ignore WordPress.DB
		$c = ais_class( $cid );
		if ( ! $l || ! $c || '' === trim( (string) $l->homework ) ) {
			return;
		}
		$map  = array( 'hifz' => 'hifz', 'tajwid' => 'reading', 'arabic' => 'arabic', 'islam' => 'other' );
		$line = trim( strtok( (string) $l->homework, "\n" ) );
		$wpdb->insert(
			ais_table( 'tasks' ),
			array(
				'class_id'    => $cid,
				'student_ids' => '',
				'teacher_id'  => get_current_user_id(),
				'type'        => $map[ $c->type ] ?? 'other',
				'title'       => mb_substr( $line, 0, 120 ),
				'details'     => $line === trim( (string) $l->homework ) ? '' : (string) $l->homework,
				'due'         => gmdate( 'Y-m-d', strtotime( $l->day . ' +7 days' ) ),
				'lesson_id'   => $lid,
				'created'     => current_time( 'mysql' ),
			)
		);
	},
	10,
	2
);

function ais_lesson_has_task( int $lid ): bool {
	global $wpdb;
	static $cache = array();
	if ( ! isset( $cache[ $lid ] ) ) {
		$cache[ $lid ] = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . ais_table( 'tasks' ) . ' WHERE lesson_id = %d LIMIT 1', $lid ) ); // phpcs:ignore WordPress.DB
	}
	return $cache[ $lid ];
}

/* ---------- Aktionen ---------- */

add_action(
	'ais_action_task_save',
	static function ( array $back ) {
		global $wpdb;
		$cid = ais_post_int( 'class_id' );
		if ( ! ais_can_access_class( $cid ) ) {
			ais_back( 'forbidden' );
		}
		$type  = sanitize_key( ais_post( 'type' ) );
		$type  = isset( ais_task_types()[ $type ] ) ? $type : 'other';
		$surah = in_array( $type, array( 'hifz', 'reading' ), true ) ? min( 114, ais_post_int( 'surah' ) ) : 0;
		$from  = $surah ? max( 1, ais_post_int( 'ayah_from' ) ) : 0;
		$to    = $surah ? max( $from, min( ais_ayah_counts()[ $surah - 1 ], ais_post_int( 'ayah_to' ) ) ) : 0;
		$title = ais_post( 'ais_title' );
		if ( '' === $title && $surah ) {
			$title = ais_surah_name( $surah ) . ' ' . $from . '–' . $to;
		}
		if ( '' === $title ) {
			ais_back( 'error', $back );
		}
		$valid = array_map( 'intval', wp_list_pluck( ais_students( $cid ), 'id' ) );
		$sel   = array_values( array_intersect( $valid, array_map( 'intval', (array) ( $_POST['students'] ?? array() ) ) ) ); // phpcs:ignore WordPress.Security
		$due   = ais_post( 'due' );
		$wpdb->insert(
			ais_table( 'tasks' ),
			array(
				'class_id'    => $cid,
				'student_ids' => ( $sel && count( $sel ) < count( $valid ) ) ? ',' . implode( ',', $sel ) . ',' : '',
				'teacher_id'  => get_current_user_id(),
				'type'        => $type,
				'title'       => mb_substr( $title, 0, 190 ),
				'details'     => isset( $_POST['details'] ) ? sanitize_textarea_field( wp_unslash( $_POST['details'] ) ) : '', // phpcs:ignore WordPress.Security
				'surah'       => $surah,
				'ayah_from'   => $from,
				'ayah_to'     => $to,
				'due'         => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $due ) ? $due : '',
				'created'     => current_time( 'mysql' ),
			)
		);
		$tid = (int) $wpdb->insert_id;
		if ( $tid && ! empty( $_POST['mail'] ) ) { // phpcs:ignore WordPress.Security
			ais_task_mail_parents( ais_task( $tid ) );
		}
		ais_back( 'task_saved', $back );
	}
);

/** Eltern der betroffenen Schüler kurz informieren (einzeln, DE + AR). */
function ais_task_mail_parents( $t ): void {
	if ( ! $t ) {
		return;
	}
	$s   = ais_strings();
	$to  = array();
	foreach ( ais_task_targets( $t ) as $sid ) {
		foreach ( ais_student_guardian_ids( $sid ) as $gid ) {
			$g = get_user_by( 'id', $gid );
			if ( $g && $g->user_email ) {
				$to[ $g->user_email ] = true;
			}
		}
	}
	$due  = '' !== $t->due ? wp_date( 'd.m.Y', strtotime( $t->due ) ) : '';
	$body = sprintf( $s['mail_task_body'][0], $t->title, $t->details, $due ) . "\n\n" . ais_portal_url_lang( 'de' ) . "\n\n— — —\n\n" . sprintf( $s['mail_task_body'][1], $t->title, $t->details, $due ) . "\n\n" . ais_portal_url_lang( 'ar' );
	foreach ( array_keys( $to ) as $addr ) {
		wp_mail( $addr, sprintf( $s['mail_task_subj'][0], $t->title ), $body );
	}
}

add_action(
	'ais_action_task_delete',
	static function ( array $back ) {
		$t = ais_task( ais_post_int( 'id' ) );
		if ( ! $t || ! ais_can_access_class( (int) $t->class_id ) ) {
			ais_back( 'forbidden' );
		}
		ais_tasks_purge( array( 'task_id' => (int) $t->id ) );
		ais_back( 'deleted', array( 'view' => 'class', 'id' => (string) $t->class_id, 'tab' => 'tasks' ) );
	}
);

/** Eltern/Schüler: erledigt (mit optionalem Foto und Notiz). */
add_action(
	'ais_action_task_done',
	static function ( array $back ) {
		global $wpdb;
		$t   = ais_task( ais_post_int( 'task_id' ) );
		$sid = ais_post_int( 'student_id' );
		if ( ! $t || ! ais_can_mark_for( $sid ) || ! in_array( $sid, ais_task_targets( $t ), true ) ) {
			ais_back( 'forbidden' );
		}
		$old = ais_task_status_map( (int) $t->id )[ $sid ] ?? null;
		if ( $old && 'ok' === $old->status ) {
			ais_back( 'saved', $back );
		}
		$photo = ais_task_store_photo();
		if ( false === $photo ) {
			ais_back( 'photo_bad', $back );
		}
		$audio = ais_task_wants_audio( $t ) ? ais_task_store_audio() : '';
		if ( false === $audio ) {
			ais_task_delete_photo( (string) $photo );
			ais_back( 'audio_bad', $back );
		}
		$data = array(
			'status'  => 'done',
			'note'    => mb_substr( ais_post( 'note' ), 0, 255 ),
			'done_by' => get_current_user_id(),
			'done_at' => current_time( 'mysql' ),
		);
		if ( '' !== $photo ) {
			if ( $old && $old->photo ) {
				ais_task_delete_photo( (string) $old->photo );
			}
			$data['photo'] = $photo;
		}
		if ( '' !== $audio ) {
			if ( $old && $old->audio ) {
				ais_task_delete_audio( (string) $old->audio );
			}
			$data['audio'] = $audio;
		}
		if ( $old ) {
			$wpdb->update( ais_table( 'task_status' ), $data, array( 'id' => (int) $old->id ) );
		} else {
			$wpdb->insert( ais_table( 'task_status' ), $data + array( 'task_id' => (int) $t->id, 'student_id' => $sid ) );
		}
		ais_back( 'task_done', $back );
	}
);

/** Eltern/Schüler: „erledigt“ zurücknehmen, solange die Lehrkraft noch nicht geprüft hat. */
add_action(
	'ais_action_task_undo',
	static function ( array $back ) {
		global $wpdb;
		$t   = ais_task( ais_post_int( 'task_id' ) );
		$sid = ais_post_int( 'student_id' );
		if ( ! $t || ! ais_can_mark_for( $sid ) ) {
			ais_back( 'forbidden' );
		}
		$old = ais_task_status_map( (int) $t->id )[ $sid ] ?? null;
		if ( $old && 'done' === $old->status ) {
			ais_task_delete_files( $old );
			$wpdb->delete( ais_table( 'task_status' ), array( 'id' => (int) $old->id ) );
		}
		ais_back( 'saved', $back );
	}
);

/** Lehrkraft: bestätigen oder „nochmal üben“. */
/** Kann die Lehrkraft diese Aufgabe mit den 4 Hifz-Noten bewerten? (Ins Hifz-Heft nur, wenn Sure/Verse angegeben sind.) */
function ais_task_gradable( $t ): bool {
	return in_array( (string) $t->type, array( 'hifz', 'reading' ), true );
}

/**
 * Bewertung ins Hifz-Heft übernehmen (einmal je Aufgabe und Schüler; bei neuer Note wird der Eintrag angepasst).
 * Hifz-Aufgabe = neuer Abschnitt, Lese-Aufgabe = Wiederholung.
 */
function ais_task_sync_hifz( $t, int $sid, int $grade, $old ): int {
	global $wpdb;
	$h   = ais_table( 'hifz' );
	$hid = $old ? (int) $old->hifz_id : 0;
	if ( $hid && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $h WHERE id = %d", $hid ) ) ) { // phpcs:ignore WordPress.DB
		$wpdb->update( $h, array( 'grade' => $grade ), array( 'id' => $hid ) );
		// Punkte an die neue Note anpassen.
		$wpdb->delete( ais_table( 'points' ), array( 'kind' => 'hifz', 'ref' => 'hifz-' . $hid ) );
		do_action( 'ais_hifz_saved', $hid, $sid, (int) $t->class_id );
		return $hid;
	}
	$surah = max( 1, min( 114, (int) $t->surah ) );
	$max   = ais_ayah_counts()[ $surah - 1 ];
	$from  = max( 1, min( $max, (int) $t->ayah_from ) );
	$to    = max( $from, min( $max, (int) $t->ayah_to ? (int) $t->ayah_to : $max ) );
	$wpdb->insert(
		$h,
		array(
			'student_id' => $sid,
			'class_id'   => (int) $t->class_id,
			'teacher_id' => get_current_user_id(),
			'day'        => current_time( 'Y-m-d' ),
			'kind'       => 'hifz' === $t->type ? 'new' : 'review',
			'surah'      => $surah,
			'ayah_from'  => $from,
			'ayah_to'    => $to,
			'g_from'     => ais_global_ayah( $surah, $from ),
			'g_to'       => ais_global_ayah( $surah, $to ),
			'grade'      => $grade,
			'note'       => mb_substr( ais_t( 'hifz_from_task' ), 0, 255 ),
			'created'    => current_time( 'mysql' ),
		)
	);
	$hid = (int) $wpdb->insert_id;
	do_action( 'ais_hifz_saved', $hid, $sid, (int) $t->class_id );
	return $hid;
}

function ais_task_set_check( $t, int $sid, string $verdict, int $grade = 0 ): void {
	global $wpdb;
	$old = ais_task_status_map( (int) $t->id )[ $sid ] ?? null;
	if ( $grade ) {
		$grade   = max( 1, min( 4, $grade ) );
		$verdict = 1 === $grade ? 'redo' : 'ok';
	}
	$data = array(
		'status'     => 'ok' === $verdict ? 'ok' : 'redo',
		'grade'      => $grade,
		'checked_by' => get_current_user_id(),
		'checked_at' => current_time( 'mysql' ),
	);
	if ( $grade && ais_task_gradable( $t ) && (int) $t->surah > 0 ) {
		$data['hifz_id'] = ais_task_sync_hifz( $t, $sid, $grade, $old );
	} elseif ( $grade && 'hifz' === (string) $t->type && function_exists( 'ais_student_current_surah' ) && ais_student_current_surah( $sid, (int) $t->class_id ) ) {
		// 0.9.0: Aufgabe „Sure“ ohne feste Sure → Hifz-Eintrag für die aktuelle Sure des Kindes (ganze Sure).
		$tt            = clone $t;
		$tt->surah     = ais_student_current_surah( $sid, (int) $t->class_id );
		$tt->ayah_from = 1;
		$tt->ayah_to   = 0;
		$data['hifz_id'] = ais_task_sync_hifz( $tt, $sid, $grade, $old );
	}
	if ( $old ) {
		$wpdb->update( ais_table( 'task_status' ), $data, array( 'id' => (int) $old->id ) );
	} else {
		$wpdb->insert( ais_table( 'task_status' ), $data + array( 'task_id' => (int) $t->id, 'student_id' => $sid, 'done_by' => get_current_user_id(), 'done_at' => current_time( 'mysql' ) ) );
	}
	if ( 'ok' === $verdict ) {
		$has = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ais_table( 'points' ) . " WHERE student_id = %d AND kind = 'task' AND ref = %s", $sid, (string) $t->id ) ); // phpcs:ignore WordPress.DB
		if ( ! $has ) {
			ais_add_points( $sid, (int) $t->class_id, AIS_TASK_POINTS, 'task', (string) $t->id, mb_substr( $t->title, 0, 60 ) );
		}
	}
}

add_action(
	'ais_action_task_check',
	static function ( array $back ) {
		$t   = ais_task( ais_post_int( 'task_id' ) );
		$sid = ais_post_int( 'student_id' );
		if ( ! $t || ! ais_can_access_class( (int) $t->class_id ) || ! in_array( $sid, ais_task_targets( $t ), true ) ) {
			ais_back( 'forbidden' );
		}
		ais_task_set_check( $t, $sid, 'ok' === ais_post( 'verdict' ) ? 'ok' : 'redo', ais_task_gradable( $t ) ? ais_post_int( 'grade' ) : 0 );
		ais_back( 'saved', $back );
	}
);

add_action(
	'ais_action_task_check_all',
	static function ( array $back ) {
		$t = ais_task( ais_post_int( 'task_id' ) );
		if ( ! $t || ! ais_can_access_class( (int) $t->class_id ) ) {
			ais_back( 'forbidden' );
		}
		foreach ( ais_task_status_map( (int) $t->id ) as $sid => $r ) {
			if ( 'done' === $r->status ) {
				ais_task_set_check( $t, (int) $sid, 'ok' );
			}
		}
		ais_back( 'saved', $back );
	}
);

/* ---------- Ansichten: Lehrkraft ---------- */

add_filter(
	'ais_views',
	static function ( array $m ): array {
		$m['task'] = 'ais_view_task';
		return $m;
	}
);

/** Wie viele erledigte Aufgaben warten in diesen Klassen auf Prüfung? */
function ais_tasks_to_review( array $cids ): int {
	global $wpdb;
	if ( ! $cids ) {
		return 0;
	}
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . ais_table( 'task_status' ) . ' s JOIN ' . ais_table( 'tasks' ) . " t ON t.id = s.task_id WHERE s.status = 'done' AND t.class_id IN (" . implode( ',', array_map( 'intval', $cids ) ) . ')' ); // phpcs:ignore WordPress.DB
}

function ais_review_notice( array $classes ): void {
	foreach ( $classes as $c ) {
		$n = ais_tasks_to_review( array( (int) $c->id ) );
		if ( $n ) {
			echo '<a class="ais-card ais-notice ais-notice--tasks" href="' . esc_url( ais_url( array( 'view' => 'class', 'id' => (string) $c->id, 'tab' => 'tasks' ) ) ) . '">' . ais_icon( 'tasks' ) . '<span><strong>' . esc_html( ais_t( 'review_n', $n, $c->name ) ) . '</strong><span class="ais-muted">' . esc_html( ais_t( 'review_hint' ) ) . '</span></span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}
}

/* 0.7.0: Hinweise „warten auf Prüfung“ stehen auf der Übersicht jetzt im Kasten „Wartet auf Dich“ (includes/dashboard.php). */

function ais_class_tab_tasks( $c, array $students, array $back ): void {
	$tasks = ais_tasks_of_class( (int) $c->id );
	ais_review_notice( array( $c ) );
	// Neue Aufgabe (zugeklappt, sobald es Aufgaben gibt).
	$def = array( 'hifz' => 'hifz', 'tajwid' => 'reading', 'arabic' => 'arabic', 'islam' => 'other' );
	echo '<details class="ais-card ais-newtask"' . ( $tasks ? '' : ' open' ) . '><summary class="btn btn--petrol btn--sm">' . ais_icon( 'plus' ) . esc_html( ais_t( 'task_new' ) ) . '</summary>'; // phpcs:ignore WordPress.Security.EscapeOutput
	ais_form( 'task_save', $back, 'ais-form ais-form--grid' );
	echo '<input type="hidden" name="class_id" value="' . (int) $c->id . '">';
	echo '<fieldset class="ais-field ais-span2"><legend>' . esc_html( ais_t( 'task_type' ) ) . '</legend><span class="ais-typechips">';
	foreach ( ais_task_types() as $k => $x ) {
		echo '<label class="ais-typechip ais-typechip--' . esc_attr( $k ) . '"><input type="radio" name="type" value="' . esc_attr( $k ) . '"' . checked( $def[ $c->type ] ?? 'other', $k, false ) . ' data-task-type><span>' . ais_icon( $x[0] ) . esc_html( ais_task_type_label( $k ) ) . '</span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</span></fieldset>';
	echo '<div class="ais-span2 ais-form--grid ais-taskquran" data-task-quran><label class="ais-field ais-span2"><span>' . esc_html( ais_t( 'surah' ) ) . ' <em>(' . esc_html( ais_t( 'optional' ) ) . ')</em></span><select name="surah" data-surah><option value="0">–</option>';
	for ( $i = 114; $i >= 1; $i-- ) {
		echo '<option value="' . (int) $i . '">' . esc_html( ais_surah_name( $i ) ) . '</option>';
	}
	echo '</select></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'ayah_from' ) ) . '</span><input type="number" name="ayah_from" min="1" value="1" inputmode="numeric" data-from></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'ayah_to' ) ) . '</span><input type="number" name="ayah_to" min="1" value="1" inputmode="numeric" data-to></label></div>';
	echo '<label class="ais-field ais-span2"><span>' . esc_html( ais_t( 'task_title' ) ) . '</span><input name="ais_title" maxlength="190" placeholder="' . esc_attr( ais_t( 'task_title_ph' ) ) . '" dir="auto"><small class="ais-muted">' . esc_html( ais_t( 'task_title_hint' ) ) . '</small></label>';
	echo '<label class="ais-field ais-span2"><span>' . esc_html( ais_t( 'task_details' ) ) . ' <em>(' . esc_html( ais_t( 'optional' ) ) . ')</em></span><textarea name="details" rows="3" dir="auto" placeholder="' . esc_attr( ais_t( 'task_details_ph' ) ) . '"></textarea></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'task_due' ) ) . '</span><input type="date" name="due" value="' . esc_attr( gmdate( 'Y-m-d', strtotime( ais_today() . ' +7 days' ) ) ) . '"></label>';
	if ( $students ) {
		echo '<fieldset class="ais-field ais-span2"><legend>' . esc_html( ais_t( 'task_for' ) ) . '</legend><span class="ais-chips">';
		foreach ( $students as $s ) {
			echo '<label class="ais-chip"><input type="checkbox" name="students[]" value="' . (int) $s->id . '"><span>' . esc_html( $s->first_name ) . '</span></label>';
		}
		echo '</span><small class="ais-muted">' . esc_html( ais_t( 'task_for_hint' ) ) . '</small></fieldset>';
	}
	echo '<label class="ais-check ais-span2"><input type="checkbox" name="mail" value="1"> ' . esc_html( ais_t( 'task_mail' ) ) . '</label>';
	echo '<div class="ais-actions ais-span2"><button class="btn btn--petrol">' . ais_icon( 'tasks' ) . esc_html( ais_t( 'task_give' ) ) . '</button></div></form></details>'; // phpcs:ignore WordPress.Security.EscapeOutput

	if ( ! $tasks ) {
		echo '<p class="ais-muted">' . esc_html( ais_t( 'tasks_none' ) ) . '</p>';
		return;
	}
	ais_task_matrix( $c, $students, array_slice( $tasks, 0, 8 ) );
	echo '<section class="ais-card"><h2>' . esc_html( ais_t( 'tasks_list' ) ) . '</h2><ul class="ais-tasklist">';
	foreach ( $tasks as $t ) {
		$targets = ais_task_targets( $t );
		$map     = ais_task_status_map( (int) $t->id );
		$done    = 0;
		$wait    = 0;
		foreach ( $targets as $sid ) {
			$st    = $map[ $sid ]->status ?? null;
			$done += ais_task_is_done( $st ) ? 1 : 0;
			$wait += 'done' === $st ? 1 : 0;
		}
		$pct = $targets ? round( $done / count( $targets ) * 100 ) : 0;
		echo '<li><a class="ais-taskrow" href="' . esc_url( ais_url( array( 'view' => 'task', 'id' => (string) $t->id ) ) ) . '">' . ais_task_badge( $t->type ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<span class="ais-taskrow__body"><strong dir="auto">' . esc_html( $t->title ) . '</strong><span class="ais-muted">' . esc_html( implode( ' · ', array_filter( array( function_exists( 'ais_task_params_line' ) ? ais_task_params_line( $t ) : '', ais_task_due_text( (string) $t->due ), '' === $t->student_ids ? ais_t( 'task_whole_class' ) : ais_t( 'task_n_students', count( $targets ) ) ) ) ) ) . '</span>';
		echo '<span class="ais-bar-mini" style="--w:' . esc_attr( (string) max( 1, $pct ) ) . '%"><i></i></span></span>';
		echo '<span class="ais-taskrow__num"><b>' . esc_html( $done . '/' . count( $targets ) ) . '</b>' . ( $wait ? '<small class="ais-tchip ais-tchip--done">' . esc_html( ais_t( 'to_review', $wait ) ) . '</small>' : '' ) . '</span></a></li>';
	}
	echo '</ul></section>';
}

/** Übersicht Schüler × Aufgaben mit Quote. */
function ais_task_matrix( $c, array $students, array $tasks ): void {
	if ( ! $students || ! $tasks ) {
		return;
	}
	$tasks = array_reverse( $tasks ); // alt → neu
	$maps  = array();
	foreach ( $tasks as $t ) {
		$maps[ $t->id ] = array( ais_task_targets( $t ), ais_task_status_map( (int) $t->id ) );
	}
	$sym = array( 'ok' => ais_icon( 'check' ), 'done' => ais_icon( 'clock' ), 'redo' => ais_icon( 'redo' ), 'late' => '!', 'open' => '' );
	echo '<section class="ais-card"><h2>' . ais_icon( 'chart' ) . esc_html( ais_t( 'tasks_matrix' ) ) . '</h2><div class="ais-matrix-wrap"><table class="ais-matrix"><thead><tr><th scope="col">' . esc_html( ais_t( 'student' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput
	foreach ( $tasks as $t ) {
		echo '<th scope="col"><a href="' . esc_url( ais_url( array( 'view' => 'task', 'id' => (string) $t->id ) ) ) . '" title="' . esc_attr( $t->title ) . '">' . ais_task_badge( $t->type ) . '<small><bdi dir="ltr">' . esc_html( '' !== $t->due ? wp_date( 'd.m.', strtotime( $t->due ) ) : '' ) . '</bdi></small></a></th>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '<th scope="col">' . esc_html( ais_t( 'quota' ) ) . '</th></tr></thead><tbody>';
	foreach ( $students as $s ) {
		$sid = (int) $s->id;
		echo '<tr><th scope="row"><a href="' . esc_url( ais_url( array( 'view' => 'student', 'id' => (string) $sid ) ) ) . '">' . esc_html( ais_student_name( $s ) ) . '</a></th>';
		foreach ( $tasks as $t ) {
			list( $targets, $map ) = $maps[ $t->id ];
			if ( ! in_array( $sid, $targets, true ) ) {
				echo '<td class="is-na"></td>';
				continue;
			}
			$state = ais_task_state( $map[ $sid ]->status ?? null, (string) $t->due );
			echo '<td><span class="ais-tdot ais-tdot--' . esc_attr( $state ) . '" title="' . esc_attr( ais_t( 'ts_' . $state ) ) . '" role="img" aria-label="' . esc_attr( ais_t( 'ts_' . $state ) ) . '">' . $sym[ $state ] . '</span></td>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		$st = ais_task_stats( $sid );
		echo '<td class="ais-matrix__pct">' . esc_html( ais_pct( $st['pct'] ) ) . '</td></tr>';
	}
	echo '</tbody></table></div><p class="ais-legend">';
	foreach ( $sym as $k => $v ) {
		echo '<span><span class="ais-tdot ais-tdot--' . esc_attr( $k ) . '" aria-hidden="true">' . $v . '</span>' . esc_html( ais_t( 'ts_' . $k ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</p></section>';
}

function ais_view_task( int $id ): void {
	$t = ais_task( $id );
	if ( ! $t || ! ais_can_access_class( (int) $t->class_id ) ) {
		echo '<p>' . esc_html( ais_t( 'forbidden' ) ) . '</p>';
		return;
	}
	$c    = ais_class( (int) $t->class_id );
	$back = array( 'view' => 'task', 'id' => (string) $t->id );
	$map  = ais_task_status_map( (int) $t->id );
	$wk_back = ! empty( $t->week ) && function_exists( 'ais_task_week_monday' ) ? array( 'tab' => 'week', 'd' => ais_task_week_monday( $t ) ) : array( 'tab' => 'tasks' );
	echo '<p><a class="ais-link" href="' . esc_url( ais_url( array( 'view' => 'class', 'id' => (string) $t->class_id ) + $wk_back ) ) . '">← ' . esc_html( $c ? $c->name : ais_t( 'back' ) ) . '</a></p>';
	echo '<section class="ais-card ais-taskhead">' . ais_task_badge( $t->type ) . '<div><span class="ais-muted">' . esc_html( ais_task_type_label( $t->type ) ) . '</span><h2 dir="auto">' . esc_html( $t->title ) . '</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput
	if ( $t->surah ) {
		echo '<p class="ais-meta">' . ais_icon( 'quran' ) . esc_html( ais_surah_name( (int) $t->surah ) ) . ' <bdi dir="ltr">' . (int) $t->ayah_from . '–' . (int) $t->ayah_to . '</bdi></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	if ( function_exists( 'ais_task_params_line' ) && ais_task_params_line( $t ) ) {
		echo '<p class="ais-meta">' . esc_html( ais_task_params_line( $t ) ) . '</p>' . ais_task_letters_html( $t ); // phpcs:ignore WordPress.Security.EscapeOutput
	} elseif ( function_exists( 'ais_task_letters_html' ) ) {
		echo ais_task_letters_html( $t ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	if ( $t->details ) {
		echo '<p dir="auto">' . nl2br( esc_html( $t->details ) ) . '</p>';
	}
	if ( '' !== $t->due ) {
		echo '<p class="ais-meta">' . ais_icon( 'calendar' ) . esc_html( ais_task_due_text( (string) $t->due ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</div></section>';
	$wait = count(
		array_filter(
			$map,
			static function ( $r ) {
				return 'done' === $r->status;
			}
		)
	);
	echo '<section class="ais-card"><div class="ais-titlebar"><h2>' . esc_html( ais_t( 'task_students' ) ) . '</h2>';
	if ( $wait > 1 ) {
		ais_form( 'task_check_all', $back, 'ais-inline' );
		echo '<input type="hidden" name="task_id" value="' . (int) $t->id . '"><button class="btn btn--petrol btn--sm">' . ais_icon( 'check' ) . esc_html( ais_t( 'check_all', $wait ) ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</div><ul class="ais-checklist">';
	foreach ( ais_task_targets( $t ) as $sid ) {
		$s = ais_student( $sid );
		if ( ! $s ) {
			continue;
		}
		$r = $map[ $sid ] ?? null;
		echo '<li class="ais-checkrow"><div class="ais-checkrow__who"><strong>' . esc_html( ais_student_name( $s ) ) . '</strong>' . ais_task_chip( $r->status ?? null, (string) $t->due ); // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $r && ! empty( $r->reps ) && function_exists( 'ais_task_params' ) && ais_task_params( $t )['per_week'] > 1 ) {
			echo '<small class="ais-muted">' . esc_html( ais_t( 'wk_reps', (int) $r->reps, ais_task_params( $t )['per_week'] ) ) . '</small>';
		}
		if ( $r && $r->done_at && 'done' === $r->status ) {
			$by = get_user_by( 'id', (int) $r->done_by );
			echo '<small class="ais-muted">' . esc_html( ais_t( 'done_by', $by ? $by->display_name : '–', ais_date( substr( $r->done_at, 0, 10 ) ) ) ) . '</small>';
		}
		if ( $r && $r->note ) {
			echo '<p class="ais-checkrow__note" dir="auto">„' . esc_html( $r->note ) . '“</p>';
		}
		echo '</div>';
		if ( $r && $r->photo ) {
			echo '<a class="ais-thumb" href="' . esc_url( ais_task_photo_url( $r->photo ) ) . '" target="_blank" rel="noopener"><img src="' . esc_url( ais_task_photo_url( $r->photo ) ) . '" alt="' . esc_attr( ais_t( 'photo_of', ais_student_name( $s ) ) ) . '" loading="lazy" width="72" height="72"></a>';
		}
		if ( $r && $r->audio ) {
			echo '<div class="ais-checkrow__audio">' . ais_icon( 'mic' ) . ais_task_audio_player( (string) $r->audio, ais_t( 'audio_of', ais_student_name( $s ) ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<div class="ais-checkrow__btns">';
		if ( ais_task_gradable( $t ) ) {
			if ( ! $r ) {
				echo '<details class="ais-gradefold"><summary class="ais-link">' . esc_html( ais_t( 'grade_now' ) ) . '</summary>';
			}
			echo '<div class="ais-grades" role="group" aria-label="' . esc_attr( ais_t( 'grade' ) ) . '">';
			foreach ( array( 4, 3, 2, 1 ) as $g ) {
				$on = $r && (int) $r->grade === $g;
				ais_form( 'task_check', $back, 'ais-inline' );
				echo '<input type="hidden" name="task_id" value="' . (int) $t->id . '"><input type="hidden" name="student_id" value="' . (int) $sid . '"><input type="hidden" name="grade" value="' . (int) $g . '"><input type="hidden" name="verdict" value="' . ( 1 === $g ? 'redo' : 'ok' ) . '"><button class="ais-gbtn ais-gbtn--' . (int) $g . ( $on ? ' is-on' : '' ) . '"' . ( $on ? ' aria-pressed="true"' : '' ) . ' title="' . esc_attr( ais_grade_label( $g ) ) . '">' . esc_html( 1 === $g ? ais_t( 'grade_1_short' ) : ais_grade_label( $g ) ) . '</button></form>';
			}
			echo '</div>';
			if ( ! $r ) {
				echo '</details>';
			}
		} else {
			foreach ( array( 'ok' => array( 'check', 'btn--ok', 'verdict_ok' ), 'redo' => array( 'redo', 'btn--soft', 'verdict_redo' ) ) as $v => $x ) {
				if ( $r && $r->status === $v ) {
					continue;
				}
				ais_form( 'task_check', $back, 'ais-inline' );
				echo '<input type="hidden" name="task_id" value="' . (int) $t->id . '"><input type="hidden" name="student_id" value="' . (int) $sid . '"><input type="hidden" name="verdict" value="' . esc_attr( $v ) . '"><button class="btn btn--sm ' . esc_attr( $x[1] ) . '">' . ais_icon( $x[0] ) . esc_html( ais_t( $x[2] ) ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
		}
		echo '</div></li>';
	}
	echo '</ul><p class="ais-muted ais-small">' . esc_html( ais_t( 'task_points_hint', AIS_TASK_POINTS ) ) . ( ais_task_gradable( $t ) ? ' ' . esc_html( ais_t( (int) $t->surah > 0 ? 'grade_hifz_hint' : 'grade_task_hint' ) ) : '' ) . '</p></section>';
	echo '<p>';
	ais_delete_button( 'task_delete', (int) $t->id, array( 'view' => 'class', 'id' => (string) $t->class_id, 'tab' => 'tasks' ) );
	echo '</p>';
}

/* ---------- Ansichten: Eltern und Schüler ---------- */

/** Eine Aufgabe als Karte für Familie/Schüler, mit Erledigt-Formular. */
function ais_task_family_card( $t, int $sid, bool $can_mark, array $back ): void {
	$state = ais_task_state( $t->status, (string) $t->due );
	echo '<li class="ais-ftask ais-ftask--' . esc_attr( $state ) . '"><div class="ais-ftask__head">' . ais_task_badge( $t->type ) . '<div><strong dir="auto">' . esc_html( $t->title ) . '</strong>'; // phpcs:ignore WordPress.Security.EscapeOutput
	$meta = array_filter( array( ais_task_type_label( $t->type ), function_exists( 'ais_task_params_line' ) ? ais_task_params_line( $t ) : '', ais_task_due_text( (string) $t->due ) ) );
	echo '<span class="ais-muted">' . esc_html( implode( ' · ', $meta ) ) . '</span><span>' . ais_task_chip( $t->status, (string) $t->due ) . '</span></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	if ( function_exists( 'ais_task_letters_html' ) ) {
		echo ais_task_letters_html( $t ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo ais_task_reps_html( $t, $sid, $can_mark && in_array( $state, array( 'open', 'late' ), true ), $back ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	if ( $t->surah && 0 !== strpos( $t->title, ais_surah_name( (int) $t->surah ) ) ) {
		echo '<p class="ais-meta">' . ais_icon( 'quran' ) . esc_html( ais_surah_name( (int) $t->surah ) ) . ' <bdi dir="ltr">' . (int) $t->ayah_from . '–' . (int) $t->ayah_to . '</bdi></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	} elseif ( function_exists( 'ais_task_student_surah_text' ) && ais_task_student_surah_text( $t, $sid ) ) {
		echo '<p class="ais-meta ais-mysurah">' . ais_icon( 'quran' ) . esc_html( ais_t( 'sur_yours', ais_task_student_surah_text( $t, $sid ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	if ( $t->details ) {
		echo '<p class="ais-ftask__details" dir="auto">' . nl2br( esc_html( $t->details ) ) . '</p>';
	}
	if ( 'redo' === $state ) {
		echo '<p class="ais-ftask__msg ais-ftask__msg--redo">' . esc_html( ais_t( 'redo_msg' ) ) . '</p>';
		if ( ! empty( $t->audio ) ) {
			echo '<div class="ais-ftask__audio">' . ais_icon( 'mic' ) . '<span>' . esc_html( ais_t( 'audio_last' ) ) . '</span>' . ais_task_audio_player( (string) $t->audio, ais_t( 'audio_last' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}
	if ( $can_mark && in_array( $state, array( 'open', 'late', 'redo' ), true ) ) {
		echo '<form method="post" action="' . esc_url( ais_url( $back ) ) . '" enctype="multipart/form-data" class="ais-ftask__form">';
		echo '<input type="hidden" name="ais_action" value="task_done">';
		wp_nonce_field( 'ais_task_done', '_ais', false );
		foreach ( $back as $k => $v ) {
			echo '<input type="hidden" name="back_' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		echo '<input type="hidden" name="task_id" value="' . (int) $t->id . '"><input type="hidden" name="student_id" value="' . (int) $sid . '">';
		if ( ais_task_wants_audio( $t ) ) {
			ais_task_recorder();
		}
		echo '<details class="ais-ftask__more"><summary>' . ais_icon( 'camera' ) . esc_html( ais_t( 'add_photo_note' ) ) . '</summary>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<label class="ais-field"><span>' . esc_html( ais_t( 'photo' ) ) . ' <em>(' . esc_html( ais_t( 'optional' ) ) . ')</em></span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" capture="environment"><small class="ais-muted">' . esc_html( ais_t( 'photo_hint', AIS_TASK_PHOTO_DAYS ) ) . '</small></label>';
		echo '<label class="ais-field"><span>' . esc_html( ais_t( 'note' ) ) . ' <em>(' . esc_html( ais_t( 'optional' ) ) . ')</em></span><input name="note" maxlength="255" dir="auto" placeholder="' . esc_attr( ais_t( 'done_note_ph' ) ) . '"></label></details>';
		echo '<button class="btn btn--ok ais-btn-full">' . ais_icon( 'check' ) . esc_html( ais_t( 'mark_done' ) ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
	} elseif ( 'done' === $state ) {
		echo '<p class="ais-ftask__msg">' . esc_html( ais_t( 'wait_check' ) ) . '</p>';
		if ( ! empty( $t->audio ) ) {
			echo '<div class="ais-ftask__audio">' . ais_icon( 'mic' ) . '<span>' . esc_html( ais_t( 'audio_sent' ) ) . '</span>' . ais_task_audio_player( (string) $t->audio, ais_t( 'audio_sent' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		if ( $can_mark ) {
			ais_form( 'task_undo', $back, 'ais-inline' );
			echo '<input type="hidden" name="task_id" value="' . (int) $t->id . '"><input type="hidden" name="student_id" value="' . (int) $sid . '"><button class="ais-link">' . esc_html( ais_t( 'undo' ) ) . '</button></form>';
		}
	} elseif ( 'ok' === $state ) {
		echo '<p class="ais-ftask__msg ais-ftask__msg--ok">' . esc_html( ais_t( 'ok_msg', AIS_TASK_POINTS ) ) . ( ! empty( $t->grade ) ? ' ' . esc_html( ais_t( 'grade_was', ais_grade_label( (int) $t->grade ) ) ) : '' ) . '</p>';
	}
	echo '</li>';
}

/** Aufgaben eines Kindes: offene oben, erledigte zugeklappt. */
function ais_child_tasks( $s, bool $can_mark, array $back, bool $heading ): void {
	$all  = ais_tasks_for_student( (int) $s->id, 40, 60 );
	$open = array();
	$rest = array();
	foreach ( $all as $t ) {
		if ( in_array( ais_task_state( $t->status, (string) $t->due ), array( 'open', 'late', 'redo', 'done' ), true ) ) {
			$open[] = $t;
		} else {
			$rest[] = $t;
		}
	}
	$st = ais_task_stats( (int) $s->id );
	if ( $heading ) {
		echo '<div class="ais-ftasks__kid"><h3>' . esc_html( $s->first_name ) . '</h3>';
		if ( null !== $st['pct'] ) {
			echo '<span class="ais-quota" title="' . esc_attr( ais_t( 'quota_hint' ) ) . '">' . ais_icon( 'chart' ) . esc_html( ais_t( 'quota_line', $st['done'], $st['n'] ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div>';
	}
	if ( ! $open ) {
		echo '<p class="ais-muted ais-ftasks__empty">' . esc_html( $all ? ais_t( 'tasks_all_done' ) : ais_t( 'tasks_none_kid' ) ) . '</p>';
	} else {
		echo '<ul class="ais-ftasks">';
		foreach ( $open as $t ) {
			ais_task_family_card( $t, (int) $s->id, $can_mark, $back );
		}
		echo '</ul>';
	}
	if ( $rest ) {
		echo '<details class="ais-ftasks__done"><summary>' . esc_html( ais_t( 'tasks_done_n', count( $rest ) ) ) . '</summary><ul class="ais-ftasks">';
		foreach ( $rest as $t ) {
			ais_task_family_card( $t, (int) $s->id, false, $back );
		}
		echo '</ul></details>';
	}
}

/** Elternübersicht: Aufgaben aller Kinder. */
function ais_family_tasks( array $kids ): void {
	if ( ! $kids ) {
		return;
	}
	echo '<section class="ais-card ais-ftasks-card"><h2>' . ais_icon( 'tasks' ) . esc_html( ais_t( 'tasks_family' ) ) . '</h2><p class="ais-muted">' . esc_html( ais_t( 'tasks_family_lead' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	foreach ( $kids as $k ) {
		ais_child_tasks( $k, true, array(), count( $kids ) > 1 || true );
	}
	echo '</section>';
}

/** Schülerprofil: Aufgaben + Quote (für Lehrkraft/Leitung nur ansehen; Eltern/Schüler können abhaken). */
function ais_student_tasks_card( $s ): void {
	$can  = ais_can_mark_for( (int) $s->id );
	$back = array( 'view' => 'student', 'id' => (string) $s->id );
	if ( ais_is_student_user() && ! ais_can_teach() && ( ais_get( 'view', 'home' ) === 'home' ) ) {
		$back = array();
	}
	echo '<section class="ais-card ais-ftasks-card"><h2>' . ais_icon( 'tasks' ) . esc_html( ais_t( 'tab_tasks' ) ) . '</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput
	ais_child_tasks( $s, $can, $back, true );
	echo '</section>';
}

/* ---------- Leitung: Aufgaben je Klasse ---------- */

add_action(
	'ais_home_manager_bottom',
	static function () {
		$rows = array();
		foreach ( ais_classes() as $c ) {
			$n    = 0;
			$d    = 0;
			$cnt  = 0;
			foreach ( ais_tasks_of_class( (int) $c->id, 100 ) as $t ) {
				if ( strtotime( $t->created ) < time() - 30 * DAY_IN_SECONDS ) {
					continue;
				}
				++$cnt;
				$map = ais_task_status_map( (int) $t->id );
				foreach ( ais_task_targets( $t ) as $sid ) {
					$st = $map[ $sid ]->status ?? null;
					if ( ais_task_counts_toward( $st, (string) $t->due ) ) {
						++$n;
						$d += ais_task_is_done( $st ) ? 1 : 0;
					}
				}
			}
			$rows[] = array( $c, $cnt, $n ? $d / $n : null );
		}
		echo '<section class="ais-card"><h2>' . ais_icon( 'tasks' ) . esc_html( ais_t( 'tasks_by_class' ) ) . '</h2><table class="ais-table ais-table--compact"><thead><tr><th>' . esc_html( ais_t( 'class' ) ) . '</th><th>' . esc_html( ais_t( 'tasks_30' ) ) . '</th><th>' . esc_html( ais_t( 'quota' ) ) . '</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $rows as $r ) {
			echo '<tr><td><a href="' . esc_url( ais_url( array( 'view' => 'class', 'id' => (string) $r[0]->id, 'tab' => 'tasks' ) ) ) . '">' . esc_html( $r[0]->name ) . '</a></td><td>' . esc_html( ais_num( $r[1] ) ) . '</td><td>' . ( null === $r[2] ? '–' : '<span class="ais-bar-mini ais-bar-mini--inline" style="--w:' . esc_attr( (string) max( 1, round( $r[2] * 100 ) ) ) . '%"><i></i></span> ' . esc_html( ais_pct( $r[2] ) ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table></section>';
	}
);

/** Aufnahme-Feld: Knopf „Aufnehmen“ (Mikrofon im Browser) und als Ausweg eine Datei (Sprachmemo) wählen. */
function ais_task_recorder(): void {
	echo '<div class="ais-rec" data-rec data-max="300" data-l-rec="' . esc_attr( ais_t( 'rec_start' ) ) . '" data-l-stop="' . esc_attr( ais_t( 'rec_stop' ) ) . '" data-l-again="' . esc_attr( ais_t( 'rec_again' ) ) . '" data-l-denied="' . esc_attr( ais_t( 'rec_denied' ) ) . '">';
	echo '<div class="ais-rec__head">' . ais_icon( 'mic' ) . '<div><strong>' . esc_html( ais_t( 'rec_title' ) ) . '</strong> <em>(' . esc_html( ais_t( 'optional' ) ) . ')</em><small class="ais-muted">' . esc_html( ais_t( 'rec_hint' ) ) . '</small></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<div class="ais-rec__bar" hidden><button type="button" class="btn btn--petrol ais-rec__btn" data-rec-btn>' . ais_icon( 'mic' ) . '<span>' . esc_html( ais_t( 'rec_start' ) ) . '</span></button><span class="ais-rec__time" data-rec-time aria-live="polite"></span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<audio class="ais-audio" controls hidden data-rec-play></audio>';
	echo '<label class="ais-rec__file"><span>' . esc_html( ais_t( 'rec_file' ) ) . '</span><input type="file" name="audio" accept="audio/*,.m4a,.mp3,.aac,.wav,.ogg,.webm" data-rec-input></label>';
	echo '</div>';
}
