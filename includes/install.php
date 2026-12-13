<?php
/**
 * Installation: Tabellen, Rollen, Portal-Seite.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ais_table( string $name ): string {
	global $wpdb;
	return $wpdb->prefix . 'ais_' . $name;
}

function ais_roles(): array {
	return array( 'ais_leiter', 'ais_lehrer', 'ais_eltern', 'ais_schueler' );
}

function ais_activate(): void {
	ais_backup_before_7();
	$had_points = (bool) get_option( 'ais_points_backfilled' );
	ais_install_tables();
	if ( ! $had_points && function_exists( 'ais_backfill_points' ) ) {
		ais_backfill_points(); // Punkte für bereits vorhandene Hifz- und Anwesenheitseinträge nachtragen (einmalig).
		update_option( 'ais_points_backfilled', 1 );
	}
	ais_ensure_class_order();
	ais_install_roles();
	ais_install_page();
	update_option( 'ais_db_version', AIS_DB_VERSION );
}

/** Bei Plugin-Updates fehlende Tabellen nachziehen. */
add_action(
	'plugins_loaded',
	static function () {
		if ( get_option( 'ais_db_version' ) !== AIS_DB_VERSION ) {
			ais_activate();
		}
	}
);

function ais_install_tables(): void {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();

	dbDelta(
		'CREATE TABLE ' . ais_table( 'classes' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		name varchar(120) NOT NULL,
		type varchar(20) NOT NULL DEFAULT 'hifz',
		teacher_id bigint(20) unsigned NOT NULL DEFAULT 0,
		schedule varchar(120) NOT NULL DEFAULT '',
		program varchar(190) NOT NULL DEFAULT '',
		sort_order int(11) NOT NULL DEFAULT 0,
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY teacher_id (teacher_id)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ais_table( 'students' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		first_name varchar(80) NOT NULL,
		last_name varchar(80) NOT NULL DEFAULT '',
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		birth date DEFAULT NULL,
		honor_optout tinyint(1) unsigned NOT NULL DEFAULT 0,
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY user_id (user_id)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ais_table( 'enrollments' ) . " (
		class_id bigint(20) unsigned NOT NULL,
		student_id bigint(20) unsigned NOT NULL,
		PRIMARY KEY  (class_id,student_id),
		KEY student_id (student_id)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ais_table( 'guardians' ) . " (
		student_id bigint(20) unsigned NOT NULL,
		user_id bigint(20) unsigned NOT NULL,
		PRIMARY KEY  (student_id,user_id),
		KEY user_id (user_id)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ais_table( 'hifz' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		student_id bigint(20) unsigned NOT NULL,
		class_id bigint(20) unsigned NOT NULL DEFAULT 0,
		teacher_id bigint(20) unsigned NOT NULL DEFAULT 0,
		day date NOT NULL,
		kind varchar(10) NOT NULL DEFAULT 'new',
		surah smallint(5) unsigned NOT NULL,
		ayah_from smallint(5) unsigned NOT NULL,
		ayah_to smallint(5) unsigned NOT NULL,
		g_from smallint(5) unsigned NOT NULL,
		g_to smallint(5) unsigned NOT NULL,
		grade tinyint(3) unsigned NOT NULL DEFAULT 3,
		note varchar(255) NOT NULL DEFAULT '',
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY student_id (student_id),
		KEY day (day)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ais_table( 'attendance' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		class_id bigint(20) unsigned NOT NULL,
		student_id bigint(20) unsigned NOT NULL,
		day date NOT NULL,
		status char(1) NOT NULL DEFAULT 'p',
		by_user bigint(20) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY one_per_day (class_id,student_id,day),
		KEY student_id (student_id)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ais_table( 'lessons' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		class_id bigint(20) unsigned NOT NULL,
		teacher_id bigint(20) unsigned NOT NULL DEFAULT 0,
		day date NOT NULL,
		topic text NOT NULL,
		homework text NOT NULL,
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY class_id (class_id)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ais_table( 'news' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		class_id bigint(20) unsigned NOT NULL DEFAULT 0,
		author_id bigint(20) unsigned NOT NULL DEFAULT 0,
		title varchar(190) NOT NULL,
		body text NOT NULL,
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY class_id (class_id)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ais_table( 'absences' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		student_id bigint(20) unsigned NOT NULL,
		day_from date NOT NULL,
		day_to date NOT NULL,
		reason varchar(255) NOT NULL DEFAULT '',
		by_user bigint(20) unsigned NOT NULL DEFAULT 0,
		status varchar(10) NOT NULL DEFAULT 'open',
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY student_id (student_id)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ais_table( 'points' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		student_id bigint(20) unsigned NOT NULL,
		class_id bigint(20) unsigned NOT NULL DEFAULT 0,
		by_user bigint(20) unsigned NOT NULL DEFAULT 0,
		day date NOT NULL,
		points smallint(6) NOT NULL DEFAULT 0,
		kind varchar(10) NOT NULL DEFAULT 'bonus',
		ref varchar(40) NOT NULL DEFAULT '',
		note varchar(120) NOT NULL DEFAULT '',
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY student_id (student_id),
		KEY ref (ref),
		KEY day (day)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ais_table( 'applications' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		status varchar(10) NOT NULL DEFAULT 'new',
		lang varchar(2) NOT NULL DEFAULT 'de',
		parent_first varchar(80) NOT NULL DEFAULT '',
		parent_last varchar(80) NOT NULL DEFAULT '',
		relation varchar(20) NOT NULL DEFAULT '',
		email varchar(190) NOT NULL DEFAULT '',
		phone varchar(80) NOT NULL DEFAULT '',
		phone2 varchar(80) NOT NULL DEFAULT '',
		street varchar(120) NOT NULL DEFAULT '',
		zip varchar(20) NOT NULL DEFAULT '',
		city varchar(80) NOT NULL DEFAULT '',
		kids longtext NOT NULL,
		handled_by bigint(20) unsigned NOT NULL DEFAULT 0,
		handled_at datetime DEFAULT NULL,
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY status (status)
		) $c;"
	);
	// 0.4.0 Aufgaben (Hausaufgaben) und Erledigt-Status je Schüler.
	dbDelta(
		'CREATE TABLE ' . ais_table( 'tasks' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		class_id bigint(20) unsigned NOT NULL,
		student_ids varchar(255) NOT NULL DEFAULT '',
		teacher_id bigint(20) unsigned NOT NULL DEFAULT 0,
		type varchar(20) NOT NULL DEFAULT 'other',
		title varchar(190) NOT NULL,
		details text NOT NULL,
		surah smallint(5) unsigned NOT NULL DEFAULT 0,
		ayah_from smallint(5) unsigned NOT NULL DEFAULT 0,
		ayah_to smallint(5) unsigned NOT NULL DEFAULT 0,
		due varchar(10) NOT NULL DEFAULT '',
		lesson_id bigint(20) unsigned NOT NULL DEFAULT 0,
		week varchar(8) NOT NULL DEFAULT '',
		group_id bigint(20) unsigned NOT NULL DEFAULT 0,
		source_id bigint(20) unsigned NOT NULL DEFAULT 0,
		params varchar(500) NOT NULL DEFAULT '',
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY class_id (class_id),
		KEY lesson_id (lesson_id),
		KEY week (week)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ais_table( 'task_status' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		task_id bigint(20) unsigned NOT NULL,
		student_id bigint(20) unsigned NOT NULL,
		status varchar(10) NOT NULL DEFAULT 'done',
		note varchar(255) NOT NULL DEFAULT '',
		photo varchar(80) NOT NULL DEFAULT '',
		audio varchar(60) NOT NULL DEFAULT '',
		grade tinyint(3) unsigned NOT NULL DEFAULT 0,
		hifz_id bigint(20) unsigned NOT NULL DEFAULT 0,
		reps tinyint(3) unsigned NOT NULL DEFAULT 0,
		done_by bigint(20) unsigned NOT NULL DEFAULT 0,
		done_at datetime DEFAULT NULL,
		checked_by bigint(20) unsigned NOT NULL DEFAULT 0,
		checked_at datetime DEFAULT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY task_student (task_id,student_id),
		KEY student_id (student_id)
		) $c;"
	);
	// 0.9.0 Aktuelle Suren je Schüler (Koran-Fortschritt).
	dbDelta(
		'CREATE TABLE ' . ais_table( 'student_surahs' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		student_id bigint(20) unsigned NOT NULL,
		class_id bigint(20) unsigned NOT NULL DEFAULT 0,
		surah smallint(5) unsigned NOT NULL,
		status varchar(10) NOT NULL DEFAULT 'doing',
		by_user bigint(20) unsigned NOT NULL DEFAULT 0,
		created datetime NOT NULL,
		updated datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY student_class_surah (student_id,class_id,surah),
		KEY class_id (class_id)
		) $c;"
	);
	// 0.8.0 Schülergruppen je Klasse und Änderungsprotokoll der Aufgaben.
	dbDelta(
		'CREATE TABLE ' . ais_table( 'groups' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		class_id bigint(20) unsigned NOT NULL,
		name varchar(80) NOT NULL,
		sort_order int(11) NOT NULL DEFAULT 0,
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY class_id (class_id)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ais_table( 'group_members' ) . " (
		group_id bigint(20) unsigned NOT NULL,
		student_id bigint(20) unsigned NOT NULL,
		class_id bigint(20) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (group_id,student_id),
		KEY class_student (class_id,student_id)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ais_table( 'task_log' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		task_id bigint(20) unsigned NOT NULL DEFAULT 0,
		class_id bigint(20) unsigned NOT NULL DEFAULT 0,
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		action varchar(20) NOT NULL DEFAULT '',
		val_before longtext NOT NULL,
		val_after longtext NOT NULL,
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY task_id (task_id),
		KEY class_id (class_id)
		) $c;"
	);
}

/**
 * Vor der Umstellung auf DB-Version 7 (0.8.0): Sicherung der Aufgaben-Tabellen als JSON-Datei
 * in uploads/ais-private/ (Zufallsname, wie bei den Fotos). Danach folgen nur Ergänzungen, gelöscht wird nichts.
 */
function ais_backup_before_7(): void {
	global $wpdb;
	$old = (string) get_option( 'ais_db_version' );
	if ( '' === $old || (int) $old >= 7 || get_option( 'ais_backup_6_file' ) ) {
		return;
	}
	try {
		$data = array( 'db' => $old, 'time' => current_time( 'mysql' ) );
		foreach ( array( 'tasks', 'task_status' ) as $n ) {
			$data[ $n ] = $wpdb->get_results( 'SELECT * FROM ' . ais_table( $n ), ARRAY_A ); // phpcs:ignore WordPress.DB
		}
		$dir  = dirname( ais_task_photo_dir() );
		$file = 'backup-db6-' . wp_generate_password( 32, false ) . '.json';
		if ( false !== file_put_contents( $dir . '/' . $file, wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) ) ) { // phpcs:ignore
			update_option( 'ais_backup_6_file', $file, false );
		}
	} catch ( \Throwable $e ) {
		// Sicherung ist eine Vorsichtsmaßnahme; das Update läuft trotzdem (es ändert keine vorhandenen Daten).
		unset( $e );
	}
}

function ais_install_roles(): void {
	add_role( 'ais_leiter', 'Schulleitung (Schulportal)', array( 'read' => true, 'ais_manage' => true, 'ais_teach' => true ) );
	add_role( 'ais_lehrer', 'Lehrkraft (Schulportal)', array( 'read' => true, 'ais_teach' => true ) );
	add_role( 'ais_eltern', 'Eltern (Schulportal)', array( 'read' => true, 'ais_parent' => true ) );
	add_role( 'ais_schueler', 'Schüler (Schulportal)', array( 'read' => true, 'ais_student' => true ) );
	$admin = get_role( 'administrator' );
	if ( $admin ) {
		$admin->add_cap( 'ais_manage' );
		$admin->add_cap( 'ais_teach' );
	}
}

/** Legt die Seite /schulportal/ an (falls noch nicht vorhanden). */
function ais_install_page(): void {
	$page = get_page_by_path( AIS_SLUG );
	if ( $page ) {
		update_option( 'ais_page_id', $page->ID );
		if ( ! get_post_meta( $page->ID, '_ai_title_en', true ) ) {
			update_post_meta( $page->ID, '_ai_title_en', 'School portal' );
		}
		return;
	}
	$id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Schulportal',
			'post_name'    => AIS_SLUG,
			'post_content' => '<!-- Inhalt kommt vom Plugin „Al-Ihssan Schulportal“. -->',
			'meta_input'   => array( '_ai_title_ar' => 'بوابة المدرسة', '_ai_title_en' => 'School portal' ),
		)
	);
	if ( $id && ! is_wp_error( $id ) ) {
		update_option( 'ais_page_id', $id );
	}
}

/**
 * Spalte sort_order sicherstellen und einmalig sinnvoll vorbelegen:
 * التحضيري/التمهيدي = 0, الأول = 1, الثاني = 2 … ; Ziffern im Namen (z. B. „Stufe 2“) zählen ebenso.
 */
function ais_ensure_class_order(): void {
	global $wpdb;
	$t    = ais_table( 'classes' );
	$sup = $wpdb->suppress_errors( true );
	$wpdb->query( "SELECT sort_order FROM $t LIMIT 1" ); // phpcs:ignore WordPress.DB
	if ( $wpdb->last_error ) {
		$wpdb->query( "ALTER TABLE $t ADD COLUMN sort_order int(11) NOT NULL DEFAULT 0" ); // phpcs:ignore WordPress.DB
	}
	$wpdb->suppress_errors( $sup );
	if ( get_option( 'ais_class_order_set' ) ) {
		return;
	}
	$words = array(
		0  => array( 'تحضير', 'تمهيد', 'vorbereit', 'vorschul' ),
		1  => array( 'الأول', 'الاول', 'الأولى', 'الاولى' ),
		2  => array( 'الثاني', 'الثانية' ),
		3  => array( 'الثالث', 'الثالثة' ),
		4  => array( 'الرابع', 'الرابعة' ),
		5  => array( 'الخامس', 'الخامسة' ),
		6  => array( 'السادس', 'السادسة' ),
		7  => array( 'السابع', 'السابعة' ),
		8  => array( 'الثامن', 'الثامنة' ),
		9  => array( 'التاسع', 'التاسعة' ),
		10 => array( 'العاشر', 'العاشرة' ),
	);
	foreach ( (array) $wpdb->get_results( "SELECT id, name FROM $t" ) as $c ) { // phpcs:ignore WordPress.DB
		$n = 100;
		foreach ( $words as $i => $list ) {
			foreach ( $list as $w ) {
				if ( false !== mb_stripos( $c->name, $w ) ) {
					$n = $i;
					break 2;
				}
			}
		}
		if ( 100 === $n && preg_match( '/(\d+)/', $c->name, $m ) ) {
			$n = (int) $m[1];
		}
		$wpdb->update( $t, array( 'sort_order' => $n ), array( 'id' => (int) $c->id ) );
	}
	update_option( 'ais_class_order_set', 1 );
}
