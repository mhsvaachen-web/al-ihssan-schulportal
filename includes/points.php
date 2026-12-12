<?php
/**
 * Motivationspunkte, Stufen und Ehrentafel.
 * - Punkte entstehen automatisch (Hifz, Wiederholung, Anwesenheit, abgeschlossener Dschuz) oder als Bonus der Lehrkraft.
 * - Darstellung je nach Alter: unter 10 Jahren verspielt (Pflanze wächst zur Palme), sonst schlicht (Stufe 1–10).
 * - Ehrentafel: nur Vorname + erster Buchstabe des Familiennamens, nur im Portal, Abmeldung je Schüler möglich.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Punkte je Bewertung. */
function ais_points_for_hifz( string $kind, int $grade ): int {
	$new    = array( 4 => 10, 3 => 7, 2 => 4, 1 => 1 );
	$review = array( 4 => 5, 3 => 4, 2 => 2, 1 => 1 );
	return ( 'review' === $kind ? $review : $new )[ max( 1, min( 4, $grade ) ) ];
}

function ais_points_for_attendance( string $st ): int {
	return array( 'p' => 2, 'l' => 1 )[ $st ] ?? 0;
}

const AIS_JUZ_BONUS = 50;

function ais_add_points( int $sid, int $cid, int $pts, string $kind, string $ref = '', string $note = '', string $day = '' ): void {
	global $wpdb;
	$wpdb->insert(
		ais_table( 'points' ),
		array(
			'student_id' => $sid,
			'class_id'   => $cid,
			'by_user'    => get_current_user_id(),
			'day'        => $day ? $day : ais_today(),
			'points'     => $pts,
			'kind'       => $kind,
			'ref'        => $ref,
			'note'       => mb_substr( $note, 0, 120 ),
			'created'    => current_time( 'mysql' ),
		)
	);
}

/** Neue Dschuz-Abschlüsse belohnen (einmal je Dschuz und Schüler). */
function ais_award_juz( int $sid, int $cid, string $day = '' ): void {
	global $wpdb;
	if ( ! $cid ) { // Klasse des letzten Hifz-Eintrags.
		$cid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT class_id FROM ' . ais_table( 'hifz' ) . ' WHERE student_id = %d ORDER BY day DESC, id DESC LIMIT 1', $sid ) ); // phpcs:ignore WordPress.DB
	}
	$p = ais_progress( $sid );
	foreach ( $p['juz'] as $n => $v ) {
		if ( $v < 0.999 ) {
			continue;
		}
		$ref = 'juz-' . $n;
		$has = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ais_table( 'points' ) . ' WHERE student_id = %d AND ref = %s', $sid, $ref ) ); // phpcs:ignore WordPress.DB
		if ( ! $has ) {
			ais_add_points( $sid, $cid, AIS_JUZ_BONUS, 'juz', $ref, (string) $n, $day );
		}
	}
}

add_action(
	'ais_hifz_saved',
	static function ( int $hid, int $sid, int $cid ) {
		global $wpdb;
		$h = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'hifz' ) . ' WHERE id = %d', $hid ) ); // phpcs:ignore WordPress.DB
		if ( ! $h ) {
			return;
		}
		ais_add_points( $sid, $cid, ais_points_for_hifz( $h->kind, (int) $h->grade ), 'hifz', 'hifz-' . $hid, '', $h->day );
		ais_award_juz( $sid, $cid, $h->day );
	},
	10,
	3
);

add_action(
	'ais_hifz_deleted',
	static function ( int $hid ) {
		global $wpdb;
		$wpdb->delete( ais_table( 'points' ), array( 'ref' => 'hifz-' . $hid ) );
	}
);

add_action(
	'ais_attendance_set',
	static function ( int $cid, int $sid, string $day, string $st ) {
		global $wpdb;
		$ref = 'att-' . $cid . '-' . $day;
		$wpdb->delete( ais_table( 'points' ), array( 'student_id' => $sid, 'ref' => $ref ) );
		$pts = ais_points_for_attendance( $st );
		if ( $pts ) {
			ais_add_points( $sid, $cid, $pts, 'att', $ref, '', $day );
		}
	},
	10,
	4
);

/** Einmalig nach dem Update: Punkte aus vorhandenen Einträgen berechnen. */
function ais_backfill_points(): void {
	global $wpdb;
	if ( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . ais_table( 'points' ) ) ) { // phpcs:ignore WordPress.DB
		return;
	}
	foreach ( $wpdb->get_results( 'SELECT * FROM ' . ais_table( 'hifz' ) . ' ORDER BY day, id' ) as $h ) { // phpcs:ignore WordPress.DB
		ais_add_points( (int) $h->student_id, (int) $h->class_id, ais_points_for_hifz( $h->kind, (int) $h->grade ), 'hifz', 'hifz-' . $h->id, '', $h->day );
	}
	foreach ( $wpdb->get_results( 'SELECT * FROM ' . ais_table( 'attendance' ) ) as $a ) { // phpcs:ignore WordPress.DB
		$pts = ais_points_for_attendance( $a->status );
		if ( $pts ) {
			ais_add_points( (int) $a->student_id, (int) $a->class_id, $pts, 'att', 'att-' . $a->class_id . '-' . $a->day, '', $a->day );
		}
	}
	foreach ( $wpdb->get_col( 'SELECT id FROM ' . ais_table( 'students' ) ) as $sid ) { // phpcs:ignore WordPress.DB
		ais_award_juz( (int) $sid, 0 );
	}
}

/* ---------- Abfragen ---------- */

function ais_points_total( int $sid, string $since = '' ): int {
	global $wpdb;
	$sql = $wpdb->prepare( 'SELECT COALESCE(SUM(points),0) FROM ' . ais_table( 'points' ) . ' WHERE student_id = %d', $sid ); // phpcs:ignore WordPress.DB
	if ( $since ) {
		$sql .= $wpdb->prepare( ' AND day >= %s', $since );
	}
	return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB
}

function ais_month_start(): string {
	return wp_date( 'Y-m-01' );
}

/** Rangliste einer Klasse: [student, punkte], ohne abgemeldete Schüler. */
function ais_leaderboard( int $cid, string $since = '', int $limit = 5 ): array {
	global $wpdb;
	// Nur Punkte aus dieser Klasse (Hifz-Punkte zählen in der Hifz-Klasse, nicht in Arabisch).
	$sub = 'SELECT student_id, SUM(points) AS pts FROM ' . ais_table( 'points' ) . $wpdb->prepare( ' WHERE class_id = %d', $cid ) . ( $since ? $wpdb->prepare( ' AND day >= %s', $since ) : '' ) . ' GROUP BY student_id';
	$sql = 'SELECT s.id, s.first_name, s.last_name, t.pts FROM ' . ais_table( 'students' ) . ' s JOIN ' . ais_table( 'enrollments' ) . ' e ON e.student_id = s.id JOIN (' . $sub . ') t ON t.student_id = s.id';
	$sql .= $wpdb->prepare( ' WHERE e.class_id = %d AND s.honor_optout = 0 AND t.pts > 0 ORDER BY t.pts DESC, s.first_name LIMIT %d', $cid, $limit );
	return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB
}

/** Neue Dschuz-Abschlüsse einer Klasse (Meilensteine). */
function ais_milestones( int $cid, int $days = 90 ): array {
	global $wpdb;
	$since = wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
	return $wpdb->get_results( $wpdb->prepare( 'SELECT p.*, s.first_name, s.last_name FROM ' . ais_table( 'points' ) . ' p JOIN ' . ais_table( 'students' ) . ' s ON s.id = p.student_id JOIN ' . ais_table( 'enrollments' ) . " e ON e.student_id = s.id AND e.class_id = %d WHERE p.kind = 'juz' AND p.class_id = %d AND s.honor_optout = 0 AND p.day >= %s ORDER BY p.day DESC LIMIT 8", $cid, $cid, $since ) ); // phpcs:ignore WordPress.DB
}

function ais_points_recent( int $sid, int $limit = 8 ): array {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'points' ) . ' WHERE student_id = %d ORDER BY day DESC, id DESC LIMIT %d', $sid, $limit ) ); // phpcs:ignore WordPress.DB
}

/** Datenschutz: „Adam H.“ */
function ais_short_name( $s ): string {
	$last = trim( (string) $s->last_name );
	return trim( $s->first_name . ( '' !== $last ? ' ' . mb_substr( $last, 0, 1 ) . '.' : '' ) );
}

/* ---------- Stufen ---------- */

function ais_level_thresholds(): array {
	return array( 0, 50, 150, 300, 550, 900, 1300, 1800, 2400, 3100 );
}

/** Kinder (unter 10 Jahren) bekommen die verspielte Darstellung; ohne Geburtsdatum: schlicht. */
function ais_is_young( $s ): bool {
	if ( empty( $s->birth ) ) {
		return false;
	}
	$age = (int) ( new DateTime( $s->birth ) )->diff( new DateTime( 'today' ) )->y;
	return $age < 10;
}

/** Stufe: [nr, name, emoji|null, punkte bis zur nächsten Stufe, Anteil 0–1, nächster Name]. */
function ais_level( int $pts, bool $young ): array {
	$t  = ais_level_thresholds();
	$lv = 1;
	foreach ( $t as $i => $min ) {
		if ( $pts >= $min ) {
			$lv = $i + 1;
		}
	}
	$next = $t[ $lv ] ?? null;
	$cur  = $t[ $lv - 1 ];
	$frac = null === $next ? 1 : ( $pts - $cur ) / ( $next - $cur );
	$kids = array(
		array( '🌱', 'Keimling', 'برعم', 'Seedling' ),
		array( '🌿', 'Pflänzchen', 'نبتة', 'Sprout' ),
		array( '🌷', 'Blume', 'زهرة', 'Flower' ),
		array( '🌳', 'Baum', 'شجرة', 'Tree' ),
		array( '🌴', 'Palme', 'نخلة', 'Palm tree' ),
		array( '🌴', 'Fruchtende Palme', 'نخلة مثمرة', 'Fruit-bearing palm' ),
	);
	if ( $young ) {
		$k     = $kids[ min( $lv, 6 ) - 1 ];
		$stars = max( 0, $lv - 6 );
		$name  = ais_pick( $k[1], $k[2], $k[3] ) . ( $stars ? ' ' . str_repeat( '⭐', $stars ) : '' );
		$nk    = $kids[ min( $lv + 1, 6 ) - 1 ];
		$nname = null === $next ? '' : $nk[0] . ' ' . ais_pick( $nk[1], $nk[2], $nk[3] ) . ( $lv + 1 > 6 ? ' ⭐' : '' );
		return array( $lv, $name, $k[0], null === $next ? 0 : $next - $pts, $frac, $nname );
	}
	return array( $lv, ais_t( 'level_n', $lv ), null, null === $next ? 0 : $next - $pts, $frac, null === $next ? '' : ais_t( 'level_n', $lv + 1 ) );
}

/* ---------- Ansichten ---------- */

/** Punktekarte im Schülerprofil. */
function ais_points_card( $s ): void {
	$sid   = (int) $s->id;
	$total = ais_points_total( $sid );
	$month = ais_points_total( $sid, ais_month_start() );
	$young = ais_is_young( $s );
	list( $lv, $name, $emoji, $rest, $frac, $nname ) = ais_level( $total, $young );
	echo '<section class="ais-card ais-points ' . ( $young ? 'ais-points--kids' : 'ais-points--teens' ) . '"><h2>' . esc_html( ais_t( 'points_title' ) ) . '</h2>';
	echo '<div class="ais-points__head">';
	if ( $young ) {
		echo '<span class="ais-points__emoji" aria-hidden="true">' . esc_html( $emoji ) . '</span>';
	} else {
		echo '<span class="ais-points__lv"><small>' . esc_html( ais_t( 'level' ) ) . '</small><b>' . (int) $lv . '</b></span>';
	}
	echo '<div><strong class="ais-points__name">' . esc_html( $name ) . '</strong>';
	echo '<span class="ais-muted">' . esc_html( ais_t( 'points_total', ais_num( $total ) ) ) . ' · ' . esc_html( ais_t( 'points_month', ais_num( $month ) ) ) . '</span></div></div>';
	if ( $rest ) {
		echo '<span class="ais-bar-mini ais-bar-mini--lg" style="--w:' . esc_attr( (string) max( 2, round( $frac * 100 ) ) ) . '%"><i></i></span>';
		echo '<p class="ais-points__next">' . esc_html( ais_t( 'points_next', ais_num( $rest ), $nname ) ) . '</p>';
	}
	// Meilensteine.
	global $wpdb;
	$juz = $wpdb->get_col( $wpdb->prepare( 'SELECT note FROM ' . ais_table( 'points' ) . " WHERE student_id = %d AND kind = 'juz' ORDER BY CAST(note AS UNSIGNED) DESC", $sid ) ); // phpcs:ignore WordPress.DB
	if ( $juz ) {
		echo '<h3>' . esc_html( ais_t( 'milestones' ) ) . '</h3><ul class="ais-badges">';
		foreach ( $juz as $j ) {
			echo '<li>' . ( $young ? '🏅 ' : '' ) . esc_html( ais_t( 'juz', (int) $j ) ) . '</li>';
		}
		echo '</ul>';
	}
	$recent = ais_points_recent( $sid, 6 );
	if ( $recent ) {
		echo '<h3>' . esc_html( ais_t( 'points_recent' ) ) . '</h3><ul class="ais-plog">';
		foreach ( $recent as $r ) {
			echo '<li><span>' . esc_html( ais_point_reason( $r ) ) . '<small class="ais-muted"> · ' . esc_html( ais_date( $r->day ) ) . '</small></span><b><bdi dir="ltr">+' . (int) $r->points . '</bdi></b></li>';
		}
		echo '</ul>';
	}
	echo '</section>';
}

function ais_point_reasons(): array {
	return array(
		'adab'     => array( 'Gutes Benehmen', 'حسن الخلق', 'Good manners' ),
		'help'     => array( 'Hilfsbereit', 'التعاون ومساعدة الآخرين', 'Helpful' ),
		'homework' => array( 'Hausaufgabe erledigt', 'إنجاز الواجب', 'Homework done' ),
		'punctual' => array( 'Pünktlich', 'الالتزام بالموعد', 'Punctual' ),
		'recite'   => array( 'Schöne Rezitation', 'تلاوة جميلة', 'Beautiful recitation' ),
		'effort'   => array( 'Große Mühe', 'اجتهاد ملحوظ', 'Great effort' ),
	);
}

function ais_point_reason( $r ): string {
	switch ( $r->kind ) {
		case 'hifz':
			return ais_t( 'pr_hifz' );
		case 'att':
			return ais_t( 'pr_att' );
		case 'juz':
			return ais_t( 'pr_juz', (int) $r->note );
		case 'task':
			return ais_t( 'pr_task' ) . ( $r->note ? ': ' . $r->note : '' );
	}
	$rs = ais_point_reasons();
	if ( isset( $rs[ $r->ref ] ) ) {
		return ais_pick( ...$rs[ $r->ref ] ) . ( $r->note ? ' – ' . $r->note : '' );
	}
	return $r->note ? $r->note : ais_t( 'pr_bonus' );
}

/** Ehrentafel einer Klasse. */
function ais_honor_board( $c, bool $compact = false ): void {
	$month = ais_leaderboard( (int) $c->id, ais_month_start(), 5 );
	$all   = ais_leaderboard( (int) $c->id, '', 5 );
	$miles = ais_milestones( (int) $c->id );
	echo '<section class="ais-card ais-honor"><div class="ais-honor__head"><span class="ais-tag ais-tag--' . esc_attr( $c->type ) . '">' . esc_html( ais_type_label( $c->type ) ) . '</span><h2>' . esc_html( $c->name ) . '</h2></div>';
	echo '<div class="ais-honor__cols"><div><h3>' . esc_html( ais_t( 'honor_month' ) ) . '</h3>';
	ais_rank_list( $month );
	echo '</div><div><h3>' . esc_html( ais_t( 'honor_all' ) ) . '</h3>';
	ais_rank_list( $all );
	echo '</div></div>';
	if ( $miles && ! $compact ) {
		echo '<h3>' . esc_html( ais_t( 'milestones' ) ) . '</h3><ul class="ais-badges">';
		foreach ( $miles as $m ) {
			$line = esc_html( ais_t( 'milestone_line', '{N}', (int) $m->note ) );
			echo '<li>🏅 ' . str_replace( '{N}', '<bdi>' . esc_html( ais_short_name( $m ) ) . '</bdi>', $line ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul>';
	}
	echo '</section>';
}

function ais_rank_list( array $rows ): void {
	if ( ! $rows ) {
		echo '<p class="ais-muted">' . esc_html( ais_t( 'none' ) ) . '</p>';
		return;
	}
	$medals = array( '🥇', '🥈', '🥉' );
	echo '<ol class="ais-rank">';
	foreach ( $rows as $i => $r ) {
		echo '<li><span class="ais-rank__pos" aria-hidden="true">' . esc_html( $medals[ $i ] ?? (string) ( $i + 1 ) ) . '</span><span class="ais-rank__name"><bdi>' . esc_html( ais_short_name( $r ) ) . '</bdi></span><b>' . esc_html( ais_num( (int) $r->pts ) ) . '</b></li>';
	}
	echo '</ol>';
}

/** Klassen, deren Ehrentafel die angemeldete Person sehen darf. */
function ais_honor_classes(): array {
	if ( ais_can_teach() ) {
		return ais_my_classes();
	}
	$ids = array();
	foreach ( ais_children_of( get_current_user_id() ) as $k ) {
		$ids = array_merge( $ids, ais_student_class_ids( (int) $k->id ) );
	}
	$own = ais_student_of_user( get_current_user_id() );
	if ( $own ) {
		$ids = array_merge( $ids, ais_student_class_ids( (int) $own->id ) );
	}
	$out = array();
	foreach ( array_unique( $ids ) as $cid ) {
		$c = ais_class( $cid );
		if ( $c ) {
			$out[] = $c;
		}
	}
	return $out;
}

function ais_view_honor(): void {
	echo '<div class="ais-titlebar"><div><h2 class="ais-h2">🏆 ' . esc_html( ais_t( 'nav_honor' ) ) . '</h2><p class="ais-muted">' . esc_html( ais_t( 'honor_lead' ) ) . '</p></div></div>';
	$classes = ais_honor_classes();
	if ( ! $classes ) {
		echo '<p class="ais-muted">' . esc_html( ais_t( 'none' ) ) . '</p>';
		return;
	}
	echo '<div class="ais-grid2">';
	foreach ( $classes as $c ) {
		ais_honor_board( $c );
	}
	echo '</div>';
}

/** Reiter „Punkte“ in der Klasse: Bonus vergeben + Ehrentafel. */
function ais_class_tab_points( $c, array $students, array $back ): void {
	echo '<section class="ais-card"><h2>' . esc_html( ais_t( 'bonus_title' ) ) . '</h2>';
	if ( ! $students ) {
		echo '<p class="ais-muted">' . esc_html( ais_t( 'no_students' ) ) . '</p></section>';
		return;
	}
	ais_form( 'points_bonus', $back );
	echo '<input type="hidden" name="class_id" value="' . (int) $c->id . '">';
	echo '<fieldset class="ais-field"><legend>' . esc_html( ais_t( 'bonus_who' ) ) . '</legend><span class="ais-chips">';
	foreach ( $students as $s ) {
		echo '<label class="ais-chip"><input type="checkbox" name="students[]" value="' . (int) $s->id . '"><span>' . esc_html( $s->first_name ) . '</span></label>';
	}
	echo '</span></fieldset>';
	echo '<fieldset class="ais-field"><legend>' . esc_html( ais_t( 'bonus_why' ) ) . '</legend><span class="ais-chips">';
	$first = true;
	foreach ( ais_point_reasons() as $k => $l ) {
		echo '<label class="ais-chip"><input type="radio" name="reason" value="' . esc_attr( $k ) . '"' . ( $first ? ' checked' : '' ) . '><span>' . esc_html( ais_pick( ...$l ) ) . '</span></label>';
		$first = false;
	}
	echo '</span></fieldset>';
	echo '<fieldset class="ais-field"><legend>' . esc_html( ais_t( 'bonus_points' ) ) . '</legend><span class="ais-seg">';
	foreach ( array( 3, 5, 10 ) as $n ) {
		echo '<label class="ais-seg__opt ais-seg__opt--p"><input type="radio" name="points" value="' . (int) $n . '"' . checked( 5, $n, false ) . '><span>+' . (int) $n . '</span></label>';
	}
	echo '</span></fieldset>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'note' ) ) . ' <em>(' . esc_html( ais_t( 'optional' ) ) . ')</em></span><input name="note" maxlength="120"></label>';
	echo '<div class="ais-actions"><button class="btn btn--petrol">' . esc_html( ais_t( 'bonus_save' ) ) . '</button></div></form>';
	echo '<p class="ais-muted ais-small">' . esc_html( ais_t( 'points_rules' ) ) . '</p></section>';
	ais_honor_board( $c );
}

add_filter(
	'ais_views',
	static function ( $m ) {
		$m['honor'] = 'ais_view_honor';
		return $m;
	}
);

add_filter(
	'ais_nav',
	static function ( $nav ) {
		$nav['honor'] = ais_t( 'nav_honor' );
		return $nav;
	}
);

add_action(
	'ais_action_points_bonus',
	static function ( $back ) {
		$cid = ais_post_int( 'class_id' );
		if ( ! ais_can_access_class( $cid ) ) {
			ais_back( 'forbidden' );
		}
		$reason = ais_post( 'reason' );
		$reason = isset( ais_point_reasons()[ $reason ] ) ? $reason : 'effort';
		$pts    = in_array( ais_post_int( 'points' ), array( 3, 5, 10 ), true ) ? ais_post_int( 'points' ) : 5;
		$in     = ais_student_ids_in_class( $cid );
		$n      = 0;
		foreach ( (array) ( $_POST['students'] ?? array() ) as $sid ) { // phpcs:ignore WordPress.Security
			$sid = absint( $sid );
			if ( in_array( $sid, $in, true ) ) {
				ais_add_points( $sid, $cid, $pts, 'bonus', $reason, ais_post( 'note' ) );
				++$n;
			}
		}
		ais_back( $n ? 'saved' : 'error', $back );
	}
);

function ais_student_ids_in_class( int $cid ): array {
	return array_map( 'intval', wp_list_pluck( ais_students( $cid ), 'id' ) );
}
