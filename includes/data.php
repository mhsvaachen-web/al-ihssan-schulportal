<?php
/**
 * Datenzugriff und Berechtigungen.
 * Grundsatz: Lehrkräfte sehen nur ihre Klassen, Eltern nur ihre Kinder, Schüler nur sich selbst.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ais_can_manage(): bool {
	return current_user_can( 'ais_manage' );
}

function ais_can_teach(): bool {
	return current_user_can( 'ais_teach' );
}

function ais_is_parent(): bool {
	return current_user_can( 'ais_parent' );
}

function ais_is_student_user(): bool {
	return current_user_can( 'ais_student' );
}

function ais_has_portal_role(): bool {
	return ais_can_manage() || ais_can_teach() || ais_is_parent() || ais_is_student_user();
}

/** Adresse des Portals in der aktuellen Sprache, mit Parametern. */
function ais_url( array $args = array() ): string {
	$id  = (int) get_option( 'ais_page_id' );
	$url = $id ? get_permalink( $id ) : home_url( '/' . AIS_SLUG . '/' );
	$lang = ais_lang();
	if ( function_exists( 'ai_url_for_lang' ) && 'de' !== $lang ) {
		$url = ai_url_for_lang( $url, $lang );
	} elseif ( 'de' !== $lang ) {
		$args['lang'] = $lang;
	}
	return $args ? add_query_arg( array_map( 'rawurlencode', $args ), $url ) : $url;
}

function ais_today(): string {
	return wp_date( 'Y-m-d' );
}

/* ---------- Klassen ---------- */

function ais_classes( ?int $teacher_id = null ): array {
	global $wpdb;
	$t = ais_table( 'classes' );
	$e = ais_table( 'enrollments' );
	$sql = "SELECT c.*, (SELECT COUNT(*) FROM $e e WHERE e.class_id = c.id) AS n FROM $t c";
	if ( null !== $teacher_id ) {
		$sql .= $wpdb->prepare( ' WHERE c.teacher_id = %d', $teacher_id );
	}
	return $wpdb->get_results( $sql . ' ORDER BY c.sort_order, c.name' ); // phpcs:ignore WordPress.DB
}

function ais_class( int $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'classes' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
}

function ais_next_class_order(): int {
	global $wpdb;
	$max = $wpdb->get_var( 'SELECT MAX(sort_order) FROM ' . ais_table( 'classes' ) ); // phpcs:ignore WordPress.DB
	return null === $max ? 0 : (int) $max + 1;
}

/** Klassen, die die angemeldete Person unterrichten/verwalten darf. */
function ais_my_classes(): array {
	if ( ais_can_manage() ) {
		return ais_classes();
	}
	if ( ais_can_teach() ) {
		return ais_classes( get_current_user_id() );
	}
	return array();
}

function ais_can_access_class( int $class_id ): bool {
	if ( ais_can_manage() ) {
		return true;
	}
	if ( ! ais_can_teach() ) {
		return false;
	}
	$c = ais_class( $class_id );
	return $c && (int) $c->teacher_id === get_current_user_id();
}

function ais_type_label( string $type ): string {
	return ais_t( 'type_' . ( in_array( $type, array( 'hifz', 'arabic', 'tajwid', 'islam' ), true ) ? $type : 'hifz' ) );
}

/* ---------- Schüler ---------- */

function ais_students( int $class_id = 0, string $search = '' ): array {
	global $wpdb;
	$s   = ais_table( 'students' );
	$e   = ais_table( 'enrollments' );
	$sql = "SELECT DISTINCT s.* FROM $s s";
	$w   = array();
	if ( $class_id ) {
		$sql .= " JOIN $e e ON e.student_id = s.id";
		$w[]  = $wpdb->prepare( 'e.class_id = %d', $class_id );
	}
	if ( '' !== $search ) {
		$like = '%' . $wpdb->esc_like( $search ) . '%';
		$w[]  = $wpdb->prepare( '(s.first_name LIKE %s OR s.last_name LIKE %s)', $like, $like );
	}
	if ( $w ) {
		$sql .= ' WHERE ' . implode( ' AND ', $w );
	}
	return $wpdb->get_results( $sql . ' ORDER BY s.first_name, s.last_name' ); // phpcs:ignore WordPress.DB
}

function ais_student( int $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'students' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
}

function ais_student_name( $s ): string {
	return $s ? trim( $s->first_name . ' ' . $s->last_name ) : '';
}

function ais_student_class_ids( int $sid ): array {
	global $wpdb;
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT class_id FROM ' . ais_table( 'enrollments' ) . ' WHERE student_id = %d', $sid ) ) ); // phpcs:ignore WordPress.DB
}

function ais_student_guardian_ids( int $sid ): array {
	global $wpdb;
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT user_id FROM ' . ais_table( 'guardians' ) . ' WHERE student_id = %d', $sid ) ) ); // phpcs:ignore WordPress.DB
}

function ais_children_of( int $uid ): array {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT s.* FROM ' . ais_table( 'students' ) . ' s JOIN ' . ais_table( 'guardians' ) . ' g ON g.student_id = s.id WHERE g.user_id = %d ORDER BY s.first_name', $uid ) ); // phpcs:ignore WordPress.DB
}

function ais_student_of_user( int $uid ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'students' ) . ' WHERE user_id = %d', $uid ) ); // phpcs:ignore WordPress.DB
}

function ais_can_view_student( int $sid ): bool {
	if ( ais_can_manage() ) {
		return true;
	}
	$uid = get_current_user_id();
	if ( ais_can_teach() ) {
		foreach ( ais_student_class_ids( $sid ) as $cid ) {
			$c = ais_class( $cid );
			if ( $c && (int) $c->teacher_id === $uid ) {
				return true;
			}
		}
	}
	if ( in_array( $uid, ais_student_guardian_ids( $sid ), true ) ) {
		return true;
	}
	$own = ais_student_of_user( $uid );
	return $own && (int) $own->id === $sid;
}

/* ---------- Hifz ---------- */

function ais_hifz_entries( int $sid, int $limit = 20 ): array {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'hifz' ) . ' WHERE student_id = %d ORDER BY day DESC, id DESC LIMIT %d', $sid, $limit ) ); // phpcs:ignore WordPress.DB
}

/** Fortschritt: auswendig gelernte Verse (neue Abschnitte mit Bewertung ab „Gut“). */
function ais_progress( int $sid ): array {
	global $wpdb;
	$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT g_from, g_to FROM ' . ais_table( 'hifz' ) . " WHERE student_id = %d AND kind = 'new' AND grade >= 2", $sid ) ); // phpcs:ignore WordPress.DB
	$ranges = array();
	foreach ( $rows as $r ) {
		$ranges[] = array( (int) $r->g_from, (int) $r->g_to );
	}
	$merged = ais_merge_ranges( $ranges );
	$total  = ais_count_in( $merged, 1, ais_total_ayat() );
	$juz    = array();
	foreach ( ais_juz_ranges() as $n => $jr ) {
		$juz[ $n ] = ais_count_in( $merged, $jr[0], $jr[1] ) / ( $jr[1] - $jr[0] + 1 );
	}
	$surahs = 0;
	foreach ( ais_ayah_counts() as $i => $cnt ) {
		$a = ais_global_ayah( $i + 1, 1 );
		if ( ais_count_in( $merged, $a, $a + $cnt - 1 ) === $cnt ) {
			++$surahs;
		}
	}
	return array(
		'ayat'   => $total,
		'pct'    => $total / ais_total_ayat(),
		'juz'    => $juz,
		'surahs' => $surahs,
	);
}

/** Neu gelernte Verse in den letzten N Tagen (für die Übersicht). */
function ais_recent_new_ayat( int $days = 30 ): int {
	global $wpdb;
	$since = wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(g_to - g_from + 1),0) FROM ' . ais_table( 'hifz' ) . " WHERE kind = 'new' AND grade >= 2 AND day >= %s", $since ) ); // phpcs:ignore WordPress.DB
}

function ais_recent_hifz( array $class_ids = array(), int $limit = 8 ): array {
	global $wpdb;
	$sql = 'SELECT h.*, s.first_name, s.last_name FROM ' . ais_table( 'hifz' ) . ' h JOIN ' . ais_table( 'students' ) . ' s ON s.id = h.student_id';
	if ( $class_ids ) {
		$sql .= ' WHERE h.class_id IN (' . implode( ',', array_map( 'intval', $class_ids ) ) . ')';
	}
	return $wpdb->get_results( $sql . $wpdb->prepare( ' ORDER BY h.day DESC, h.id DESC LIMIT %d', $limit ) ); // phpcs:ignore WordPress.DB
}

/* ---------- Anwesenheit ---------- */

/** Anwesenheitsquote (0–1) oder null, wenn keine Einträge. Filter: student_id oder class_id. */
function ais_attendance_rate( array $where = array(), int $days = 30 ): ?float {
	global $wpdb;
	$since = wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
	$sql   = $wpdb->prepare( 'SELECT status, COUNT(*) n FROM ' . ais_table( 'attendance' ) . ' WHERE day >= %s', $since ); // phpcs:ignore WordPress.DB
	if ( ! empty( $where['student_id'] ) ) {
		$sql .= $wpdb->prepare( ' AND student_id = %d', $where['student_id'] );
	}
	if ( ! empty( $where['class_id'] ) ) {
		$sql .= $wpdb->prepare( ' AND class_id = %d', $where['class_id'] );
	}
	if ( ! empty( $where['class_ids'] ) ) {
		$sql .= ' AND class_id IN (' . implode( ',', array_map( 'intval', (array) $where['class_ids'] ) ) . ')';
	}
	$rows = $wpdb->get_results( $sql . ' GROUP BY status' ); // phpcs:ignore WordPress.DB
	$all  = 0;
	$ok   = 0;
	foreach ( $rows as $r ) {
		$all += (int) $r->n;
		if ( in_array( $r->status, array( 'p', 'l' ), true ) ) {
			$ok += (int) $r->n;
		}
	}
	return $all ? $ok / $all : null;
}

function ais_attendance_day( int $class_id, string $day ): array {
	global $wpdb;
	$out = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT student_id, status FROM ' . ais_table( 'attendance' ) . ' WHERE class_id = %d AND day = %s', $class_id, $day ) ) as $r ) { // phpcs:ignore WordPress.DB
		$out[ (int) $r->student_id ] = $r->status;
	}
	return $out;
}

function ais_attendance_history( int $sid, int $limit = 12 ): array {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT a.day, a.status, c.name FROM ' . ais_table( 'attendance' ) . ' a LEFT JOIN ' . ais_table( 'classes' ) . ' c ON c.id = a.class_id WHERE a.student_id = %d ORDER BY a.day DESC LIMIT %d', $sid, $limit ) ); // phpcs:ignore WordPress.DB
}

/** Gemeldete Abwesenheiten, die einen Tag abdecken (für die Anwesenheitsliste). */
function ais_reported_absences( string $day ): array {
	global $wpdb;
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT student_id FROM ' . ais_table( 'absences' ) . ' WHERE day_from <= %s AND day_to >= %s', $day, $day ) ) ); // phpcs:ignore WordPress.DB
}

function ais_absences( string $status = '', array $student_ids = array(), int $limit = 50 ): array {
	global $wpdb;
	$sql = 'SELECT a.*, s.first_name, s.last_name FROM ' . ais_table( 'absences' ) . ' a JOIN ' . ais_table( 'students' ) . ' s ON s.id = a.student_id WHERE 1=1';
	if ( $status ) {
		$sql .= $wpdb->prepare( ' AND a.status = %s', $status );
	}
	if ( $student_ids ) {
		$sql .= ' AND a.student_id IN (' . implode( ',', array_map( 'intval', $student_ids ) ) . ')';
	}
	return $wpdb->get_results( $sql . $wpdb->prepare( ' ORDER BY a.day_from DESC LIMIT %d', $limit ) ); // phpcs:ignore WordPress.DB
}

/* ---------- Unterricht und Mitteilungen ---------- */

function ais_lessons( array $class_ids, int $limit = 10 ): array {
	global $wpdb;
	if ( ! $class_ids ) {
		return array();
	}
	return $wpdb->get_results( $wpdb->prepare( 'SELECT l.*, c.name AS class_name FROM ' . ais_table( 'lessons' ) . ' l JOIN ' . ais_table( 'classes' ) . ' c ON c.id = l.class_id WHERE l.class_id IN (' . implode( ',', array_map( 'intval', $class_ids ) ) . ') ORDER BY l.day DESC, l.id DESC LIMIT %d', $limit ) ); // phpcs:ignore WordPress.DB
}

/** Mitteilungen an die ganze Schule (class_id 0) plus an die genannten Klassen; null = alle. */
function ais_news( ?array $class_ids, int $limit = 6 ): array {
	global $wpdb;
	$sql = 'SELECT n.*, c.name AS class_name FROM ' . ais_table( 'news' ) . ' n LEFT JOIN ' . ais_table( 'classes' ) . ' c ON c.id = n.class_id';
	if ( null !== $class_ids ) {
		$ids  = array_merge( array( 0 ), array_map( 'intval', $class_ids ) );
		$sql .= ' WHERE n.class_id IN (' . implode( ',', $ids ) . ')';
	}
	return $wpdb->get_results( $sql . $wpdb->prepare( ' ORDER BY n.created DESC LIMIT %d', $limit ) ); // phpcs:ignore WordPress.DB
}

/* ---------- Benutzer ---------- */

function ais_users( array $roles ): array {
	return get_users(
		array(
			'role__in' => $roles,
			'orderby'  => 'display_name',
		)
	);
}

function ais_user_role_label( WP_User $u ): string {
	$l = array();
	foreach ( ais_roles() as $r ) {
		if ( in_array( $r, (array) $u->roles, true ) ) {
			$l[] = ais_t( 'role_' . $r );
		}
	}
	if ( in_array( 'administrator', (array) $u->roles, true ) ) {
		$l[] = ais_t( 'role_ais_leiter' );
	}
	return implode( ', ', array_unique( $l ) );
}

/** Zugang anlegen (oder vorhandenen um Rolle ergänzen). Gibt [user_id, neu?] zurück. */
function ais_ensure_user( string $email, string $name, string $role ): array {
	$email = sanitize_email( $email );
	if ( ! is_email( $email ) || ! in_array( $role, ais_roles(), true ) ) {
		return array( 0, false );
	}
	$u = get_user_by( 'email', $email );
	if ( $u ) {
		if ( ! in_array( $role, (array) $u->roles, true ) ) {
			$u->add_role( $role );
		}
		return array( (int) $u->ID, false );
	}
	$login = sanitize_user( strtolower( strstr( $email, '@', true ) ), true );
	$base  = $login ? $login : 'nutzer';
	$i     = 1;
	while ( username_exists( $login ) || '' === $login ) {
		$login = $base . ( ++$i );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_email'   => $email,
			'user_pass'    => wp_generate_password( 24 ),
			'display_name' => $name ? $name : $login,
			'first_name'   => $name,
			'role'         => $role,
		)
	);
	if ( is_wp_error( $id ) ) {
		return array( 0, false );
	}
	update_user_meta( $id, 'show_admin_bar_front', 'false' );
	ais_send_invite( (int) $id );
	return array( (int) $id, true );
}
