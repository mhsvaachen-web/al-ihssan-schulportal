<?php
/**
 * 0.5.0 Klassen-Überblick für Lehrkräfte: je Schüler auf einen Blick
 * – was zuletzt gemacht wurde (und wann), was offen/überfällig ist, was als Nächstes dran ist –
 * mit Ampel und Grund. Nutzt nur vorhandene Daten (Hifz, Aufgaben, Anwesenheit).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** „heute“, „gestern“, „vor 3 Tagen“ bzw. Datum. */
function ais_ago( string $ymd ): string {
	$d = (int) round( ( strtotime( ais_today() ) - strtotime( substr( $ymd, 0, 10 ) ) ) / DAY_IN_SECONDS );
	if ( $d <= 0 ) {
		return ais_t( 'ago_today' );
	}
	if ( 1 === $d ) {
		return ais_t( 'ago_yesterday' );
	}
	return $d <= 30 ? ais_t( 'ago_days', $d ) : ais_date( substr( $ymd, 0, 10 ) );
}

function ais_days_since( string $ymd ): int {
	return (int) round( ( strtotime( ais_today() ) - strtotime( substr( $ymd, 0, 10 ) ) ) / DAY_IN_SECONDS );
}

/**
 * Nächster Hifz-Abschnitt aus dem letzten „neuen Abschnitt“:
 * - Bewertung 1 („muss wiederholt werden“) → derselbe Abschnitt nochmal.
 * - Sure noch nicht fertig → ab dem nächsten Vers (gleiche Länge wie zuletzt).
 * - Sure fertig → nächste Sure in Lernrichtung (Dschuz 30 meist rückwärts: 114 → 113 …).
 * Rückgabe: [surah, from, to, repeat] oder null.
 */
function ais_next_hifz( int $sid, int $cid ): ?array {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT surah, ayah_from, ayah_to, grade FROM ' . ais_table( 'hifz' ) . " WHERE student_id = %d AND class_id = %d AND kind = 'new' ORDER BY day DESC, id DESC LIMIT 2", $sid, $cid ) ); // phpcs:ignore WordPress.DB
	if ( ! $rows ) {
		return null;
	}
	$l      = $rows[0];
	$counts = ais_ayah_counts();
	$s      = (int) $l->surah;
	$len    = max( 1, (int) $l->ayah_to - (int) $l->ayah_from + 1 );
	if ( 1 === (int) $l->grade ) {
		return array( $s, (int) $l->ayah_from, (int) $l->ayah_to, true );
	}
	$max = $counts[ $s - 1 ];
	if ( (int) $l->ayah_to < $max ) {
		$f = (int) $l->ayah_to + 1;
		return array( $s, $f, min( $max, $f + $len - 1 ), false );
	}
	$down = isset( $rows[1] ) ? ( (int) $rows[1]->surah > $s || ( (int) $rows[1]->surah === $s && $s >= 78 ) ) : $s >= 78;
	$n    = $down ? $s - 1 : $s + 1;
	if ( $n < 1 || $n > 114 ) {
		return null;
	}
	return array( $n, 1, min( $counts[ $n - 1 ], max( $len, 5 ) ), false );
}

/** Alles, was die Lehrkraft über einen Schüler in dieser Klasse auf einen Blick braucht. */
function ais_student_snapshot( $s, $c ): array {
	global $wpdb;
	$sid = (int) $s->id;
	$cid = (int) $c->id;
	$act = array(); // [datum, icon, text]

	$h = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'hifz' ) . ' WHERE student_id = %d AND class_id = %d ORDER BY day DESC, id DESC LIMIT 1', $sid, $cid ) ); // phpcs:ignore WordPress.DB
	if ( $h ) {
		$act[] = array( $h->day, 'quran', ( 'review' === $h->kind ? ais_t( 'kind_review_short' ) : ais_t( 'kind_new_short' ) ) . ': ' . ais_surah_name( (int) $h->surah ) . ' ' . $h->ayah_from . '–' . $h->ayah_to . ' · ' . ais_grade_label( (int) $h->grade ) );
	}
	$td = $wpdb->get_row( $wpdb->prepare( 'SELECT s.done_at, s.status, t.title FROM ' . ais_table( 'task_status' ) . ' s JOIN ' . ais_table( 'tasks' ) . " t ON t.id = s.task_id WHERE s.student_id = %d AND t.class_id = %d AND s.status IN ('done','ok') ORDER BY s.done_at DESC LIMIT 1", $sid, $cid ) ); // phpcs:ignore WordPress.DB
	if ( $td && $td->done_at ) {
		$act[] = array( substr( $td->done_at, 0, 10 ), 'tasks', ais_t( 'act_task', $td->title ) );
	}
	$att = $wpdb->get_results( $wpdb->prepare( 'SELECT day, status FROM ' . ais_table( 'attendance' ) . ' WHERE student_id = %d AND class_id = %d ORDER BY day DESC LIMIT 3', $sid, $cid ) ); // phpcs:ignore WordPress.DB
	foreach ( $att as $a ) {
		if ( in_array( $a->status, array( 'p', 'l' ), true ) ) {
			$act[] = array( $a->day, 'check', ais_t( 'act_present' ) );
			break;
		}
	}
	usort(
		$act,
		static function ( $a, $b ) {
			return strcmp( $b[0], $a[0] );
		}
	);

	// Aufgaben dieser Klasse.
	$open = array();
	$late = 0;
	$redo = 0;
	$wait = 0;
	foreach ( ais_tasks_for_student( $sid, 40, 60 ) as $t ) {
		if ( (int) $t->class_id !== $cid ) {
			continue;
		}
		$st = ais_task_state( $t->status, (string) $t->due );
		if ( 'late' === $st ) {
			++$late;
		} elseif ( 'redo' === $st ) {
			++$redo;
		} elseif ( 'done' === $st ) {
			++$wait;
		}
		if ( in_array( $st, array( 'late', 'redo', 'open' ), true ) ) {
			$open[] = array( $t, $st );
		}
	}
	usort(
		$open,
		static function ( $a, $b ) {
			$rank = array( 'late' => 0, 'redo' => 1, 'open' => 2 );
			return array( $rank[ $a[1] ], (string) $a[0]->due ) <=> array( $rank[ $b[1] ], (string) $b[0]->due );
		}
	);

	// Ampel mit Grund.
	$why    = array();
	$absent = count( $att ) >= 2 && 'a' === $att[0]->status && 'a' === $att[1]->status;
	$days   = $act ? ais_days_since( $act[0][0] ) : null;
	if ( $late ) {
		$why[] = ais_t( 'why_late', $late );
	}
	if ( $redo ) {
		$why[] = ais_t( 'why_redo', $redo );
	}
	if ( $absent ) {
		$why[] = ais_t( 'why_absent' );
	}
	if ( null === $days ) {
		$why[] = ais_t( 'why_none' );
	} elseif ( $days > 10 ) {
		$why[] = ais_t( 'why_quiet', $days );
	}
	$light = 'green';
	if ( $late >= 2 || $redo || $absent || ( null !== $days && $days > 21 ) ) {
		$light = 'red';
	} elseif ( $why ) {
		$light = 'yellow';
	}

	return array(
		'act'   => $act,
		'open'  => $open,
		'wait'  => $wait,
		'next'  => ( 'hifz' === $c->type || 'tajwid' === $c->type ) ? ais_next_hifz( $sid, $cid ) : null,
		'light' => $light,
		'why'   => $why,
	);
}

function ais_class_tab_overview( $c, array $students, array $back ): void {
	if ( ! $students ) {
		echo '<section class="ais-card"><p class="ais-muted">' . esc_html( ais_t( 'no_students' ) ) . '</p></section>';
		return;
	}
	ais_review_notice( array( $c ) );
	$rows = array();
	foreach ( $students as $s ) {
		$rows[] = array( $s, ais_student_snapshot( $s, $c ) );
	}
	$rank = array( 'red' => 0, 'yellow' => 1, 'green' => 2 );
	usort(
		$rows,
		static function ( $a, $b ) use ( $rank ) {
			return array( $rank[ $a[1]['light'] ], ais_student_name( $a[0] ) ) <=> array( $rank[ $b[1]['light'] ], ais_student_name( $b[0] ) );
		}
	);
	$need = count(
		array_filter(
			$rows,
			static function ( $r ) {
				return 'green' !== $r[1]['light'];
			}
		)
	);
	$f     = 'need' === ais_get( 'f' ) ? 'need' : 'all';
	$hifz  = 'hifz' === $c->type || 'tajwid' === $c->type;
	$base  = array( 'view' => 'class', 'id' => (string) $c->id, 'tab' => 'overview' );
	echo '<div class="ais-ovbar"><p class="ais-muted">' . esc_html( ais_t( 'ov_lead' ) ) . '</p><nav class="ais-ovfilter" aria-label="' . esc_attr( ais_t( 'tab_overview' ) ) . '">';
	echo '<a href="' . esc_url( ais_url( $base ) ) . '"' . ( 'all' === $f ? ' aria-current="page"' : '' ) . '>' . esc_html( ais_t( 'ov_all', count( $rows ) ) ) . '</a>';
	echo '<a href="' . esc_url( ais_url( $base + array( 'f' => 'need' ) ) ) . '"' . ( 'need' === $f ? ' aria-current="page"' : '' ) . '><span class="ais-light ais-light--red" aria-hidden="true"></span>' . esc_html( ais_t( 'ov_need', $need ) ) . '</a></nav></div>';

	echo '<ul class="ais-ov">';
	$shown = 0;
	foreach ( $rows as $r ) {
		list( $s, $x ) = $r;
		if ( 'need' === $f && 'green' === $x['light'] ) {
			continue;
		}
		++$shown;
		$sid = (int) $s->id;
		echo '<li class="ais-ovcard ais-ovcard--' . esc_attr( $x['light'] ) . '">';
		echo '<div class="ais-ovcard__head"><span class="ais-light ais-light--' . esc_attr( $x['light'] ) . '" role="img" aria-label="' . esc_attr( ais_t( 'light_' . $x['light'] ) ) . '"></span><a class="ais-ovcard__name" href="' . esc_url( ais_url( array( 'view' => 'student', 'id' => (string) $sid ) ) ) . '">' . esc_html( ais_student_name( $s ) ) . '</a>';
		$rate = ais_attendance_rate( array( 'student_id' => $sid, 'class_id' => (int) $c->id ) );
		if ( null !== $rate ) {
			echo '<span class="ais-ovcard__att" title="' . esc_attr( ais_t( 'k_attendance' ) ) . '">' . ais_icon( 'check' ) . esc_html( ais_pct( $rate ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div>';
		if ( $x['why'] ) {
			echo '<p class="ais-ovcard__why">' . esc_html( implode( ' · ', $x['why'] ) ) . '</p>';
		}
		echo '<dl class="ais-ovcard__dl">';
		// Zuletzt.
		echo '<dt>' . esc_html( ais_t( 'ov_last' ) ) . '</dt><dd>';
		if ( $x['act'] ) {
			foreach ( array_slice( $x['act'], 0, 2 ) as $a ) {
				echo '<span class="ais-ovline">' . ais_icon( $a[1] ) . '<span dir="auto">' . esc_html( $a[2] ) . '</span><small>' . esc_html( ais_ago( $a[0] ) ) . '</small></span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
		} else {
			echo '<span class="ais-muted">' . esc_html( ais_t( 'ov_nothing' ) ) . '</span>';
		}
		echo '</dd>';
		// Offen.
		echo '<dt>' . esc_html( ais_t( 'ov_open' ) ) . '</dt><dd>';
		if ( $x['open'] || $x['wait'] ) {
			foreach ( array_slice( $x['open'], 0, 2 ) as $o ) {
				echo '<span class="ais-ovline ais-ovline--' . esc_attr( $o[1] ) . '">' . ais_icon( ais_task_type( $o[0]->type )[0] ) . '<span dir="auto">' . esc_html( $o[0]->title ) . '</span><small>' . esc_html( 'late' === $o[1] ? ais_t( 'ts_late' ) : ( 'redo' === $o[1] ? ais_t( 'ts_redo' ) : ais_task_due_text( (string) $o[0]->due ) ) ) . '</small></span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			if ( count( $x['open'] ) > 2 ) {
				echo '<small class="ais-muted">' . esc_html( ais_t( 'ov_more', count( $x['open'] ) - 2 ) ) . '</small>';
			}
			if ( $x['wait'] ) {
				echo '<a class="ais-tchip ais-tchip--done" href="' . esc_url( ais_url( array( 'view' => 'class', 'id' => (string) $c->id, 'tab' => 'tasks' ) ) ) . '">' . esc_html( ais_t( 'to_review', $x['wait'] ) ) . '</a>';
			}
		} else {
			echo '<span class="ais-ovline ais-ovline--ok">' . ais_icon( 'check' ) . esc_html( ais_t( 'ov_all_done' ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</dd>';
		// Als Nächstes.
		echo '<dt>' . esc_html( ais_t( 'ov_next' ) ) . '</dt><dd>';
		$nx = $x['next'];
		if ( $nx ) {
			echo '<span class="ais-ovline ais-ovline--next">' . ais_icon( $nx[3] ? 'redo' : 'quran' ) . '<strong>' . esc_html( ( $nx[3] ? ais_t( 'next_repeat' ) . ': ' : '' ) . ais_surah_name( $nx[0] ) ) . ' <bdi dir="ltr">' . (int) $nx[1] . '–' . (int) $nx[2] . '</bdi></strong></span>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} elseif ( $x['open'] ) {
			echo '<span class="ais-ovline ais-ovline--next">' . ais_icon( 'tasks' ) . '<strong dir="auto">' . esc_html( $x['open'][0][0]->title ) . '</strong></span>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			echo '<span class="ais-muted">' . esc_html( $hifz ? ais_t( 'next_hifz_first' ) : ais_t( 'next_give_task' ) ) . '</span>';
		}
		echo '</dd></dl><div class="ais-ovcard__actions">';
		if ( $hifz ) {
			$q = array( 'view' => 'class', 'id' => (string) $c->id, 'tab' => 'hifz', 'sid' => (string) $sid );
			if ( $nx ) {
				$q += array( 'hs' => (string) $nx[0], 'hf' => (string) $nx[1], 'ht' => (string) $nx[2] );
			}
			echo '<a class="btn btn--petrol btn--sm" href="' . esc_url( ais_url( $q ) ) . '">' . ais_icon( 'quran' ) . esc_html( ais_t( 'ov_add_hifz' ) ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<a class="btn btn--soft btn--sm" href="' . esc_url( ais_url( array( 'view' => 'student', 'id' => (string) $sid ) ) ) . '">' . ais_icon( 'user' ) . esc_html( ais_t( 'ov_profile' ) ) . '</a></div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</ul>';
	if ( ! $shown ) {
		echo '<section class="ais-card"><p>' . esc_html( ais_t( 'ov_none_need' ) ) . '</p></section>';
	}
	echo '<p class="ais-legend"><span><span class="ais-light ais-light--green"></span>' . esc_html( ais_t( 'light_green' ) ) . '</span><span><span class="ais-light ais-light--yellow"></span>' . esc_html( ais_t( 'light_yellow' ) ) . '</span><span><span class="ais-light ais-light--red"></span>' . esc_html( ais_t( 'light_red' ) ) . '</span></p>';
}
