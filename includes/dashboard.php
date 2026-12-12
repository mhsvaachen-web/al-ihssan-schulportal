<?php
/**
 * 0.7.0 Dashboard: Kennzahl-Kacheln mit farbigen Symbolen, „Wartet auf Dich“, „Heute“, Anwesenheits-Ring,
 * „Beste der Woche“ und eine App-Leiste unten am Handy. Nutzt nur vorhandene Daten.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Datum heute, gregorianisch + Hijri (Hijri über das Theme, falls vorhanden). */
function ais_today_line(): string {
	// Eigene Namen statt wp_date(): die WP-Sprache (Admin Englisch) soll die Portal-Sprache nicht bestimmen.
	$w = (int) wp_date( 'w' );
	$d = (int) wp_date( 'j' );
	$m = (int) wp_date( 'n' ) - 1;
	$y = wp_date( 'Y' );
	if ( ais_is_ar() ) {
		$days = array( 'الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت' );
		$mons = array( 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر' );
		$out  = $days[ $w ] . ' ' . $d . ' ' . $mons[ $m ] . ' ' . $y;
	} elseif ( ais_is_en() ) {
		$days = array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' );
		$mons = array( 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' );
		$out  = $days[ $w ] . ', ' . $d . ' ' . $mons[ $m ] . ' ' . $y;
	} else {
		$days = array( 'Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag' );
		$mons = array( 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' );
		$out  = $days[ $w ] . ', ' . $d . '. ' . $mons[ $m ] . ' ' . $y;
	}
	if ( function_exists( 'ai_hijri_label' ) ) {
		$h = (string) ai_hijri_label();
		if ( '' !== $h ) {
			$out .= ' · ' . $h;
		}
	}
	return $out;
}

/** Klassen, deren Unterrichtszeit den heutigen Wochentag nennt (Freitext, DE/AR/EN). */
function ais_today_classes( array $classes ): array {
	$w     = (int) wp_date( 'w' );
	$names = array(
		array( 'sonntag', 'الأحد', 'sunday', 'احد' ),
		array( 'montag', 'الاثنين', 'monday', 'اثنين' ),
		array( 'dienstag', 'الثلاثاء', 'tuesday', 'ثلاثاء' ),
		array( 'mittwoch', 'الأربعاء', 'wednesday', 'اربعاء' ),
		array( 'donnerstag', 'الخميس', 'thursday', 'خميس' ),
		array( 'freitag', 'الجمعة', 'friday', 'جمعة' ),
		array( 'samstag', 'السبت', 'saturday', 'سبت' ),
	)[ $w ];
	return array_values(
		array_filter(
			$classes,
			static function ( $c ) use ( $names ) {
				$s = mb_strtolower( (string) $c->schedule );
				foreach ( $names as $n ) {
					if ( '' !== $s && false !== mb_strpos( $s, $n ) ) {
						return true;
					}
				}
				return false;
			}
		)
	);
}

/** Anwesenheit der letzten Tage nach Status (p, l, a, e). */
function ais_att_breakdown( array $class_ids = array(), int $days = 30 ): array {
	global $wpdb;
	$sql = $wpdb->prepare( 'SELECT status, COUNT(*) n FROM ' . ais_table( 'attendance' ) . ' WHERE day >= %s', wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DB
	if ( $class_ids ) {
		$sql .= ' AND class_id IN (' . implode( ',', array_map( 'intval', $class_ids ) ) . ')';
	}
	$out = array( 'p' => 0, 'l' => 0, 'a' => 0, 'e' => 0 );
	foreach ( (array) $wpdb->get_results( $sql . ' GROUP BY status' ) as $r ) { // phpcs:ignore WordPress.DB
		if ( isset( $out[ $r->status ] ) ) {
			$out[ $r->status ] = (int) $r->n;
		}
	}
	return $out;
}

/** Meiste Punkte in den letzten 7 Tagen. */
function ais_week_top( array $class_ids = array(), int $limit = 5 ): array {
	global $wpdb;
	$sql = $wpdb->prepare( 'SELECT p.student_id, SUM(p.points) pts FROM ' . ais_table( 'points' ) . ' p WHERE p.day >= %s', wp_date( 'Y-m-d', time() - 6 * DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DB
	if ( $class_ids ) {
		$sql .= ' AND p.class_id IN (' . implode( ',', array_map( 'intval', $class_ids ) ) . ')';
	}
	$sql .= ' GROUP BY p.student_id ORDER BY pts DESC LIMIT ' . ( (int) $limit + 10 );
	$rows = array_filter(
		(array) $wpdb->get_results( $sql ), // phpcs:ignore WordPress.DB
		static function ( $r ) {
			return (int) $r->pts > 0;
		}
	);
	return array_slice( array_values( $rows ), 0, $limit );
}

/** Konten, die ihr Passwort noch nicht gesetzt haben. */
function ais_pending_invites(): int {
	$n = 0;
	foreach ( ais_users( ais_roles() ) as $u ) {
		if ( ! (int) get_user_meta( $u->ID, 'ais_pass_set', true ) && '' !== (string) $u->user_activation_key && ! user_can( $u, 'manage_options' ) ) {
			++$n;
		}
	}
	return $n;
}

/* ---------- Bausteine ---------- */

/** Kachel: Symbol in Farbfläche, Zahl, Beschriftung, optional Zusatz. */
function ais_tile( string $value, string $label, string $icon, string $tone, string $url = '', string $sub = '' ): void {
	$tag = $url ? 'a href="' . esc_url( $url ) . '"' : 'div';
	echo '<' . $tag . ' class="ais-tile ais-tile--' . esc_attr( $tone ) . '"><span class="ais-tile__ico">' . ais_icon( $icon ) . '</span><span class="ais-tile__label">' . esc_html( $label ) . '</span><strong class="ais-tile__val">' . esc_html( $value ) . '</strong>'; // phpcs:ignore WordPress.Security.EscapeOutput
	if ( '' !== $sub ) {
		echo '<small class="ais-tile__sub">' . esc_html( $sub ) . '</small>';
	}
	echo '</' . ( $url ? 'a' : 'div' ) . '>';
}

/** Karte mit Kopf (Symbol + Titel). */
function ais_panel_open( string $title, string $icon, string $tone = 'gold', string $extra = '' ): void {
	echo '<section class="ais-panel"><header class="ais-panel__head"><span class="ais-tile__ico ais-tile--' . esc_attr( $tone ) . '">' . ais_icon( $icon ) . '</span><h2>' . esc_html( $title ) . '</h2>' . $extra . '</header>'; // phpcs:ignore WordPress.Security.EscapeOutput
}

function ais_panel_close(): void {
	echo '</section>';
}

/** Liste „Wartet auf Dich“: [icon, label, count, url]. */
function ais_waiting_panel( array $items ): void {
	$items = array_values(
		array_filter(
			$items,
			static function ( $i ) {
				return $i[2] > 0;
			}
		)
	);
	ais_panel_open( ais_t( 'dash_waiting' ), 'inbox', 'violet' );
	if ( ! $items ) {
		echo '<p class="ais-dempty">' . ais_icon( 'check' ) . esc_html( ais_t( 'dash_all_done' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	} else {
		echo '<ul class="ais-golist">';
		foreach ( $items as $i ) {
			echo '<li><a href="' . esc_url( $i[3] ) . '"><span class="ais-golist__ico">' . ais_icon( $i[0] ) . '</span><span class="ais-golist__label">' . esc_html( $i[1] ) . '</span><strong class="ais-golist__n">' . esc_html( ais_num( $i[2] ) ) . '</strong><span class="ais-golist__chev" aria-hidden="true">›</span></a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul>';
	}
	ais_panel_close();
}

/** „Heute“: Klassen mit Unterricht heute. */
function ais_today_panel( array $classes ): void {
	$today = ais_today_classes( $classes );
	ais_panel_open( ais_t( 'dash_today' ), 'calendar', 'gold' );
	if ( ! $today ) {
		echo '<p class="ais-dempty ais-empty--soft">' . ais_icon( 'calendar' ) . esc_html( ais_t( 'dash_no_class_today' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	} else {
		echo '<ul class="ais-golist">';
		foreach ( $today as $c ) {
			$t = $c->teacher_id ? get_user_by( 'id', (int) $c->teacher_id ) : null;
			echo '<li><a href="' . esc_url( ais_url( array( 'view' => 'class', 'id' => (string) $c->id, 'tab' => 'attendance' ) ) ) . '"><span class="ais-golist__ico">' . ais_icon( 'book' ) . '</span><span class="ais-golist__label"><b dir="auto">' . esc_html( $c->name ) . '</b><small>' . ais_schedule_html( (string) $c->schedule ) . '</small>' . ( $t ? '<small dir="auto">' . esc_html( $t->display_name ) . '</small>' : '' ) . '</span><span class="ais-golist__act">' . esc_html( ais_t( 'dash_take_att' ) ) . '</span><span class="ais-golist__chev" aria-hidden="true">›</span></a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul>';
	}
	ais_panel_close();
}

/** Anwesenheits-Ring (30 Tage). */
function ais_att_panel( array $class_ids = array() ): void {
	$b   = ais_att_breakdown( $class_ids );
	$sum = array_sum( $b );
	ais_panel_open( ais_t( 'dash_att' ), 'check', 'green', '<span class="ais-panel__hint">' . esc_html( ais_t( 'dash_30d' ) ) . '</span>' );
	if ( ! $sum ) {
		echo '<p class="ais-dempty ais-empty--soft">' . esc_html( ais_t( 'none' ) ) . '</p>';
		ais_panel_close();
		return;
	}
	$parts = array( 'p' => array( 'att_present', '#1f7a4d' ), 'l' => array( 'att_late', '#c9862b' ), 'e' => array( 'att_excused', '#3f6fb5' ), 'a' => array( 'att_absent', '#b3261e' ) );
	$stops = array();
	$acc   = 0.0;
	foreach ( $parts as $k => $p ) {
		$from    = $acc;
		$acc    += $b[ $k ] / $sum * 100;
		$stops[] = $p[1] . ' ' . round( $from, 2 ) . '% ' . round( $acc, 2 ) . '%';
	}
	$rate = ( $b['p'] + $b['l'] ) / $sum;
	echo '<div class="ais-donut-wrap"><div class="ais-donut" style="background:conic-gradient(' . esc_attr( implode( ',', $stops ) ) . ')" role="img" aria-label="' . esc_attr( ais_t( 'attendance_rate' ) . ' ' . ais_pct( $rate ) ) . '"><span><strong>' . esc_html( ais_pct( $rate ) ) . '</strong><small>' . esc_html( ais_t( 'dash_present_short' ) ) . '</small></span></div><ul class="ais-legend">';
	foreach ( $parts as $k => $p ) {
		$w = $sum ? round( $b[ $k ] / $sum * 100 ) : 0;
		echo '<li><i style="background:' . esc_attr( $p[1] ) . '"></i><span>' . esc_html( ais_t( $p[0] ) ) . '</span><b>' . esc_html( ais_num( $b[ $k ] ) ) . '</b><span class="ais-legend__bar"><em style="width:' . (int) $w . '%;background:' . esc_attr( $p[1] ) . '"></em></span></li>';
	}
	echo '</ul></div>';
	ais_panel_close();
}

/** Beste der Woche (Punkte der letzten 7 Tage). */
function ais_week_panel( array $class_ids = array() ): void {
	$rows = ais_week_top( $class_ids );
	ais_panel_open( ais_t( 'dash_week_best' ), 'trophy', 'amber', '<a class="ais-panel__more" href="' . esc_url( ais_url( array( 'view' => 'honor' ) ) ) . '">' . esc_html( ais_t( 'dash_all' ) ) . ' ›</a>' );
	if ( ! $rows ) {
		echo '<p class="ais-dempty ais-empty--soft">' . esc_html( ais_t( 'none' ) ) . '</p>';
	} else {
		echo '<ol class="ais-wrank">';
		foreach ( $rows as $i => $r ) {
			$s = ais_student( (int) $r->student_id );
			if ( ! $s ) {
				continue;
			}
			$name = ais_student_name( $s );
			echo '<li class="ais-wrank__row ais-wrank--' . (int) ( $i + 1 ) . '"><span class="ais-wrank__n">' . ( $i < 3 ? ais_icon( 'trophy' ) : (int) ( $i + 1 ) ) . '</span><span class="ais-avatar ais-avatar--sm" aria-hidden="true">' . esc_html( mb_substr( $name, 0, 1 ) ) . '</span><a href="' . esc_url( ais_url( array( 'view' => 'student', 'id' => (string) $s->id ) ) ) . '">' . esc_html( $name ) . '</a><span class="ais-wrank__pts">' . esc_html( ais_t( 'dash_pts', ais_num( (int) $r->pts ) ) ) . '</span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ol>';
	}
	ais_panel_close();
}

/* ---------- App-Leiste unten (Handy) ---------- */

/** Bis zu 4 Punkte direkt, der Rest unter „Mehr“. */
function ais_tabbar( array $nav, string $current ): void {
	$short = array( 'classes' => ais_t( 'tab_classes' ), 'absences' => ais_t( 'tab_absences' ), 'users' => ais_t( 'tab_users' ) );
	foreach ( $short as $k => $v ) {
		if ( isset( $nav[ $k ] ) && ! ( 'classes' === $k && ! ais_can_manage() ) ) {
			$nav[ $k ] = $v . ( preg_match( '/(\s*\(\d+\))$/', $nav[ $k ], $mm ) ? $mm[1] : '' );
		}
	}
	$main = array_slice( $nav, 0, count( $nav ) > 5 ? 4 : 5, true );
	$rest = array_diff_key( $nav, $main );
	echo '<nav class="ais-tabbar" aria-label="' . esc_attr( ais_t( 'portal' ) ) . '">';
	foreach ( $main as $k => $label ) {
		echo '<a href="' . esc_url( ais_url( 'home' === $k ? array() : array( 'view' => $k ) ) ) . '"' . ( $current === $k ? ' aria-current="page"' : '' ) . '>' . ais_icon( ais_nav_icon( $k ) ) . '<span>' . esc_html( preg_replace( '/\s*\(\d+\)$/', '', $label ) ) . '</span>' . ( preg_match( '/\((\d+)\)$/', $label, $m ) ? '<b class="ais-tabbar__badge">' . (int) $m[1] . '</b>' : '' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	if ( $rest ) {
		$on = isset( $rest[ $current ] ) || in_array( ais_get( 'view' ), array( 'profile' ), true );
		echo '<details class="ais-tabbar__more' . ( $on ? ' is-on' : '' ) . '"><summary>' . ais_icon( 'more' ) . '<span>' . esc_html( ais_t( 'dash_more' ) ) . '</span></summary><div class="ais-tabbar__sheet">'; // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $rest as $k => $label ) {
			echo '<a href="' . esc_url( ais_url( array( 'view' => $k ) ) ) . '"' . ( $current === $k ? ' aria-current="page"' : '' ) . '>' . ais_icon( ais_nav_icon( $k ) ) . '<span>' . esc_html( $label ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<a href="' . esc_url( ais_url( array( 'view' => 'profile' ) ) ) . '">' . ais_icon( 'user' ) . '<span>' . esc_html( ais_t( 'my_profile' ) ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div></details>';
	}
	echo '</nav>';
}
