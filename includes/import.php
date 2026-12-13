<?php
/**
 * 0.9.0 „Aus Text übernehmen“: Die Lehrkraft fügt ihren Wochentext ein (z. B. aus WhatsApp), sieht eine Vorschau
 * und bestätigt. Namen werden nur EXAKT zugeordnet (ohne Vokalzeichen, Hamza-Varianten vereinheitlicht);
 * ist ein Name unbekannt oder mehrdeutig, wird nichts gespeichert. Gespeichert wird immer über die Schüler-ID.
 *
 * Erkannte Teile:
 *  - „الطلاب: أية، أسرى، …“ (oder „Schüler: …“) beginnt eine Gruppe; nummerierte Zeilen „1) …“ sind ihre Aufgaben.
 *  - Zeilen „Name: Sure + Sure“ (z. B. „* مارية: البينة + العاديات“) setzen die aktuellen Suren.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Satzzeichen/Leerzeichen am Anfang und Ende entfernen (multibyte-sicher, PHP-trim() arbeitet byteweise). */
function ais_imp_trim( string $s, string $extra = '' ): string {
	$cls = '[\s\x{00A0}.,،؛;:*•·\-–—_"\'«»' . preg_quote( $extra, '/' ) . ']+';
	return (string) preg_replace( '/^' . $cls . '|' . $cls . '$/u', '', $s );
}

/** Vergleichsform: ohne Taschkil/Tatweel, أ/إ/آ → ا, ى → ي, ة → ه, Leerzeichen vereinheitlicht. */
function ais_imp_norm( string $s ): string {
	$s = preg_replace( '/[\x{064B}-\x{065F}\x{0670}\x{0640}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $s );
	$s = str_replace( array( 'أ', 'إ', 'آ', 'ٱ', 'ى', 'ة' ), array( 'ا', 'ا', 'ا', 'ا', 'ي', 'ه' ), (string) $s );
	$s = preg_replace( '/[\s\x{00A0}]+/u', ' ', $s );
	$s = ais_imp_trim( (string) $s );
	return mb_strtolower( (string) $s );
}

function ais_imp_digits( string $s ): string {
	return strtr( $s, array( '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9' ) );
}

/** Namensverzeichnis der Klasse: voller Name und Vorname (normalisiert) → IDs. */
function ais_imp_name_index( array $students ): array {
	$full  = array();
	$first = array();
	foreach ( $students as $s ) {
		$full[ ais_imp_norm( ais_student_name( $s ) ) ][]  = (int) $s->id;
		$first[ ais_imp_norm( (string) $s->first_name ) ][] = (int) $s->id;
	}
	return array( $full, $first );
}

/** Ein Name → array( id ) | array( 0, 'unknown'|'ambiguous' ). Voller Name hat Vorrang (إلياس ≠ إلياس سليم). */
function ais_imp_match_name( string $raw, array $index ): array {
	list( $full, $first ) = $index;
	$n = ais_imp_norm( $raw );
	if ( isset( $full[ $n ] ) ) {
		return 1 === count( $full[ $n ] ) ? array( $full[ $n ][0] ) : array( 0, 'ambiguous' );
	}
	if ( isset( $first[ $n ] ) ) {
		return 1 === count( $first[ $n ] ) ? array( $first[ $n ][0] ) : array( 0, 'ambiguous' );
	}
	return array( 0, 'unknown' );
}

/** Surenname → Nummer (mit/ohne „سورة“, mit/ohne Artikel, auch deutsche Umschrift). 0 = unbekannt. */
function ais_imp_match_surah( string $raw ): int {
	static $map = null;
	if ( null === $map ) {
		$map = array();
		foreach ( ais_surah_names_ar() as $i => $n ) {
			$k                = ais_imp_norm( $n );
			$map[ $k ]        = $i + 1;
			$map[ preg_replace( '/^ال/u', '', $k ) ] = $map[ preg_replace( '/^ال/u', '', $k ) ] ?? $i + 1;
		}
		foreach ( ais_surah_names_de() as $i => $n ) {
			$map[ mb_strtolower( $n ) ]                                  = $i + 1;
			$map[ mb_strtolower( preg_replace( '/^[A-Za-z]{1,3}-/', '', $n ) ) ] = $map[ mb_strtolower( preg_replace( '/^[A-Za-z]{1,3}-/', '', $n ) ) ] ?? $i + 1;
		}
	}
	$k = ais_imp_norm( preg_replace( '/^\s*(سوره|سورة)\s+/u', '', ais_imp_digits( $raw ) ) );
	if ( preg_match( '/^\d+$/', $k ) ) {
		return ( (int) $k >= 1 && (int) $k <= 114 ) ? (int) $k : 0;
	}
	return $map[ $k ] ?? 0;
}

/** Aufgabenzeile → Art, Titel, Parameter. */
function ais_imp_task_from_line( string $line ): array {
	$text  = trim( preg_replace( '/^\s*\(?\s*[0-9٠-٩]+\s*[\)\.\-–:]\s*/u', '', $line ) );
	$n     = ais_imp_norm( ais_imp_digits( $text ) );
	$type  = 'other';
	$page  = 0;
	$lets  = array();
	$per   = 0;
	$title = $text;
	if ( preg_match( '/صفح[ةه]?\D{0,12}?(\d{1,3})/u', $n, $m ) || preg_match( '/(?:seite|page|s\.)\s*(\d{1,3})/iu', $n, $m ) ) {
		$page = (int) $m[1];
	}
	if ( false !== mb_strpos( $n, 'سوره' ) || false !== mb_strpos( $n, 'سور ' ) || false !== mb_strpos( $n, 'sure' ) ) {
		$type = 'hifz';
	} elseif ( preg_match( '/(احرف|الحروف|حروف|الاحرف|buchstaben|letters)/u', $n ) ) {
		$type = 'letters';
		if ( preg_match( '/من\s*الالف\s*(الي|حتي)\s*الياء/u', $n ) ) {
			$lets = ais_letters_all();
		}
		$pos = mb_strrpos( $text, ':' );
		if ( false !== $pos ) {
			$tail = ais_letters_clean( mb_substr( $text, $pos + 1 ) );
			if ( $tail ) {
				$lets  = $tail;
				$title = trim( mb_substr( $text, 0, $pos ) );
			}
		}
	} elseif ( preg_match( '/(كلمات|الكلمات|قراءه|القراءه|اقرا|wörter|lesen)/u', $n ) ) {
		$type = false !== mb_strpos( $n, 'قراءه' ) && false === mb_strpos( $n, 'كلمات' ) ? 'reading' : 'arabic';
	}
	if ( preg_match( '/مره واحده/u', $n ) || preg_match( '/einmal|1\s*x|1×/iu', $n ) ) {
		$per = 1;
	}
	if ( preg_match( '/(الاثنين|الإثنين)\s*(الي|حتي)\s*الجمعه/u', $n ) || preg_match( '/خمس مرات/u', $n ) ) {
		$per = 5;
	} elseif ( preg_match( '/(الاثنين)\s*(الي|حتي)\s*الخميس/u', $n ) || preg_match( '/اربع مرات/u', $n ) ) {
		$per = 4;
	} elseif ( preg_match( '/(\d)\s*(x|×|mal)\s*(pro woche|die woche)/iu', $n, $m ) ) {
		$per = min( 7, (int) $m[1] );
	}
	return array(
		'type'  => $type,
		'title' => mb_substr( ais_imp_trim( $title ), 0, 190 ),
		'page'  => $page,
		'lets'  => $lets,
		'per'   => $per,
	);
}

/** Text zerlegen. Ergebnis mit Gruppen (Schüler-IDs + Aufgaben), Suren je Schüler und Problemen. */
function ais_imp_parse( string $text, array $students ): array {
	$index  = ais_imp_name_index( $students );
	$out    = array( 'blocks' => array(), 'surahs' => array(), 'problems' => array(), 'ignored' => array() );
	$cur    = null;
	$lines  = preg_split( '/\R/u', str_replace( "\r", '', $text ) );
	$finish = static function () use ( &$cur, &$out ) {
		if ( $cur && ( $cur['ids'] || $cur['tasks'] ) ) {
			$out['blocks'][] = $cur;
		}
		$cur = null;
	};
	foreach ( $lines as $line ) {
		$raw = trim( (string) $line );
		if ( '' === $raw ) {
			continue;
		}
		if ( preg_match( '/^[\-–—_=ـ\s]{3,}$/u', $raw ) ) {
			$finish();
			continue;
		}
		$n = ais_imp_norm( $raw );
		// Schülerliste: „… الطلاب: a، b، c. …“
		if ( preg_match( '/(الطلاب|الطالبات|الطلبه|schüler(?:innen)?|students)\s*[:：]\s*(.+)$/iu', $raw, $m ) ) {
			$finish();
			$list = preg_split( '/\.\s|\.$|الواجب/u', $m[2] )[0];
			$cur  = array( 'names' => array(), 'ids' => array(), 'tasks' => array() );
			foreach ( preg_split( '/[،,؛;]|\s+و\s+/u', $list ) as $name ) {
				$name = ais_imp_trim( $name );
				if ( '' === $name ) {
					continue;
				}
				$r                = ais_imp_match_name( $name, $index );
				$cur['names'][]   = array( $name, $r[0], $r[1] ?? '' );
				if ( $r[0] ) {
					$cur['ids'][] = $r[0];
				} else {
					$out['problems'][] = array( $r[1], $name );
				}
			}
			$cur['ids'] = array_values( array_unique( $cur['ids'] ) );
			continue;
		}
		// Nummerierte Aufgabe.
		if ( preg_match( '/^\s*\(?\s*[0-9٠-٩]+\s*[\)\.\-–]\s*\S/u', $raw ) ) {
			if ( $cur ) {
				$cur['tasks'][] = ais_imp_task_from_line( $raw );
			} else {
				$out['ignored'][] = $raw;
			}
			continue;
		}
		// „Name: Sure + Sure“
		if ( preg_match( '/^[\s\*\-•·]*([^:：]{1,60})[:：]\s*(.+)$/u', $raw, $m ) ) {
			$r = ais_imp_match_name( $m[1], $index );
			$is_name_line = $r[0] || 'ambiguous' === ( $r[1] ?? '' ) || ( mb_strlen( ais_imp_norm( $m[1] ) ) <= 20 && ais_imp_match_surah( explode( '+', $m[2] )[0] ) );
			if ( $is_name_line ) {
				$list = array();
				foreach ( preg_split( '/\s*(?:\+|،|,|\s+و\s+|&)\s*/u', $m[2] ) as $sn ) {
					if ( '' === trim( $sn ) ) {
						continue;
					}
					$num = ais_imp_match_surah( $sn );
					if ( $num ) {
						$list[] = $num;
					} else {
						$out['problems'][] = array( 'surah', trim( $sn ) . ' (' . trim( $m[1] ) . ')' );
					}
				}
				if ( ! $r[0] ) {
					$out['problems'][] = array( $r[1], trim( $m[1] ) );
				} elseif ( $list ) {
					$out['surahs'][ $r[0] ] = array( 'name' => trim( $m[1] ), 'list' => array_values( array_unique( array_merge( $out['surahs'][ $r[0] ]['list'] ?? array(), $list ) ) ) );
				}
				continue;
			}
		}
		$out['ignored'][] = $raw;
	}
	$finish();
	return $out;
}

/** Passende vorhandene Gruppe (gleiche Mitglieder) oder 0. */
function ais_imp_find_group( int $cid, array $ids ): int {
	sort( $ids );
	foreach ( ais_groups( $cid ) as $g ) {
		$m = $g->members;
		sort( $m );
		if ( $m === $ids ) {
			return (int) $g->id;
		}
	}
	return 0;
}

/* ---------- Aktionen ---------- */

function ais_imp_key(): string {
	return 'ais_imp_' . get_current_user_id();
}

add_action(
	'ais_action_week_import_preview',
	static function ( $back ) {
		$cid    = ais_post_int( 'class_id' );
		$monday = ais_week_monday( ais_post( 'monday' ) );
		if ( ! ais_can_access_class( $cid ) ) {
			ais_back( 'forbidden' );
		}
		$text = isset( $_POST['ais_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ais_text'] ) ) : ''; // phpcs:ignore WordPress.Security
		set_transient( ais_imp_key(), array( 'cid' => $cid, 'monday' => $monday, 'text' => mb_substr( $text, 0, 20000 ) ), HOUR_IN_SECONDS );
		ais_back( '', array( 'view' => 'class', 'id' => (string) $cid, 'tab' => 'week', 'd' => $monday, 'imp' => '1' ) );
	}
);

add_action(
	'ais_action_week_import_apply',
	static function ( $back ) {
		global $wpdb;
		$data = get_transient( ais_imp_key() );
		$cid  = (int) ( $data['cid'] ?? 0 );
		if ( ! $data || $cid !== ais_post_int( 'class_id' ) || ! ais_can_access_class( $cid ) ) {
			ais_back( 'forbidden' );
		}
		$monday = (string) $data['monday'];
		if ( ais_week_is_past( $monday ) ) {
			ais_week_back( $cid, $monday, 'wk_past' );
		}
		$students = ais_students( $cid );
		$p        = ais_imp_parse( (string) $data['text'], $students );
		if ( $p['problems'] ) {
			ais_back( 'imp_blocked', array( 'view' => 'class', 'id' => (string) $cid, 'tab' => 'week', 'd' => $monday, 'imp' => '1' ) );
		}
		$enr  = array_map( 'intval', wp_list_pluck( $students, 'id' ) );
		$week = ais_week_key( $monday );
		$made = 0;
		foreach ( $p['blocks'] as $b ) {
			if ( ! $b['ids'] || ! $b['tasks'] ) {
				continue;
			}
			$ids = $b['ids'];
			$all = ! array_diff( $enr, $ids );
			$gid = $all ? 0 : ais_imp_find_group( $cid, $ids );
			if ( ! $all && ! $gid ) {
				// Neue Gruppe mit genau diesen Schülern (sie verlassen ihre bisherige Gruppe).
				$before = array();
				foreach ( ais_groups( $cid ) as $og ) {
					$before[ (int) $og->id ] = ais_ids_to_col( $og->members );
				}
				$wpdb->insert( ais_table( 'groups' ), array( 'class_id' => $cid, 'name' => ais_t( 'wk_group_n', count( ais_groups( $cid ) ) + 1 ), 'sort_order' => count( ais_groups( $cid ) ), 'created' => current_time( 'mysql' ) ) );
				$gid = (int) $wpdb->insert_id;
				$gm  = ais_table( 'group_members' );
				foreach ( $ids as $sid ) {
					$wpdb->query( $wpdb->prepare( "DELETE FROM $gm WHERE class_id = %d AND student_id = %d", $cid, $sid ) ); // phpcs:ignore WordPress.DB
					$wpdb->insert( $gm, array( 'group_id' => $gid, 'student_id' => $sid, 'class_id' => $cid ) );
				}
				ais_task_log( 0, $cid, 'group', null, array( 'group' => $gid, 'members' => $ids, 'via' => 'import' ) );
				ais_week_sync_groups( $cid, $before );
			}
			foreach ( $b['tasks'] as $t ) {
				$row = array(
					'class_id'    => $cid,
					'student_ids' => $all ? '' : ais_ids_to_col( $ids ),
					'teacher_id'  => get_current_user_id(),
					'type'        => $t['type'],
					'title'       => $t['title'],
					'details'     => '',
					'surah'       => 0,
					'ayah_from'   => 0,
					'ayah_to'     => 0,
					'due'         => ais_week_sunday( $monday ),
					'week'        => $week,
					'group_id'    => $gid,
					'params'      => ais_task_params_json( array( 'page' => $t['page'], 'letters' => $t['lets'], 'per_week' => $t['per'] ) ),
				);
				if ( ais_task_is_dup( $cid, $week, $row ) ) {
					continue;
				}
				$wpdb->insert( ais_table( 'tasks' ), $row + array( 'created' => current_time( 'mysql' ) ) );
				ais_task_log( (int) $wpdb->insert_id, $cid, 'import', null, $row );
				++$made;
			}
		}
		foreach ( $p['surahs'] as $sid => $s ) {
			foreach ( $s['list'] as $num ) {
				ais_surah_set( (int) $sid, $cid, (int) $num, 'doing' );
			}
		}
		delete_transient( ais_imp_key() );
		ais_week_back( $cid, $monday, 'imp_done' );
	}
);

/* ---------- Ansicht ---------- */

/** Kasten „Aus Text übernehmen“ (Eingabe) bzw. Vorschau nach dem Einfügen. */
function ais_week_import_box( $c, array $students, string $monday, array $back ): void {
	$cid  = (int) $c->id;
	$data = get_transient( ais_imp_key() );
	$show = '1' === ais_get( 'imp' ) && $data && (int) $data['cid'] === $cid;
	echo '<details class="ais-card ais-imp"' . ( $show ? ' open' : '' ) . ' id="import"><summary><h2>' . ais_icon( 'inbox' ) . esc_html( ais_t( 'imp_title' ) ) . '</h2></summary>'; // phpcs:ignore WordPress.Security.EscapeOutput
	if ( $show ) {
		ais_week_import_preview( $c, $students, $data, $back );
	}
	echo '<p class="ais-muted">' . esc_html( ais_t( 'imp_lead' ) ) . '</p>';
	ais_form( 'week_import_preview', $back, 'ais-form' );
	echo '<input type="hidden" name="class_id" value="' . (int) $cid . '"><input type="hidden" name="monday" value="' . esc_attr( $monday ) . '">';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'imp_text' ) ) . '</span><textarea name="ais_text" rows="10" dir="auto" placeholder="' . esc_attr( ais_t( 'imp_ph' ) ) . '">' . esc_textarea( $show ? (string) $data['text'] : '' ) . '</textarea></label>';
	echo '<div class="ais-actions"><button class="btn btn--soft">' . ais_icon( 'eye' ) . esc_html( ais_t( 'imp_preview_btn' ) ) . '</button></div></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<p class="ais-muted ais-small">' . esc_html( ais_t( 'imp_rules' ) ) . '</p></details>';
}

function ais_week_import_preview( $c, array $students, array $data, array $back ): void {
	$cid   = (int) $c->id;
	$p     = ais_imp_parse( (string) $data['text'], $students );
	$names = ais_week_short_names( $students );
	$enr   = array_map( 'intval', wp_list_pluck( $students, 'id' ) );
	$label = ais_week_label( (string) $data['monday'] );
	echo '<div class="ais-imp-prev"><h3>' . esc_html( ais_t( 'imp_prev_title', $label ) ) . '</h3>';
	if ( $p['problems'] ) {
		echo '<div class="ais-flash ais-flash--bad" role="alert"><strong>' . esc_html( ais_t( 'imp_problems' ) ) . '</strong><ul>';
		foreach ( $p['problems'] as $pr ) {
			echo '<li dir="auto">' . esc_html( ais_t( 'imp_p_' . $pr[0], $pr[1] ) ) . '</li>';
		}
		echo '</ul><p>' . esc_html( ais_t( 'imp_fix' ) ) . '</p></div>';
	}
	if ( ! $p['blocks'] && ! $p['surahs'] ) {
		echo '<p class="ais-note">' . esc_html( ais_t( 'imp_nothing' ) ) . '</p></div>';
		return;
	}
	foreach ( $p['blocks'] as $i => $b ) {
		$all = $b['ids'] && ! array_diff( $enr, $b['ids'] );
		$gid = $all ? 0 : ais_imp_find_group( $cid, $b['ids'] );
		$g   = $gid ? ais_group( $gid ) : null;
		$who = $all ? ais_t( 'wk_whole_class' ) : ( $g ? $g->name : ais_t( 'imp_new_group' ) );
		echo '<section class="ais-imp-block"><h4>' . ais_icon( 'users' ) . esc_html( $who ) . ' <span class="ais-count">' . count( $b['ids'] ) . '</span></h4><p class="ais-imp-names">'; // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $b['names'] as $n ) {
			echo $n[1] ? '<span class="ais-imp-ok" dir="auto">✓ ' . esc_html( $names[ $n[1] ] ?? $n[0] ) . '</span>' : '<span class="ais-imp-bad" dir="auto">✗ ' . esc_html( $n[0] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</p><ol class="ais-imp-tasks">';
		foreach ( $b['tasks'] as $t ) {
			$fake = (object) array( 'params' => ais_task_params_json( array( 'page' => $t['page'], 'letters' => $t['lets'], 'per_week' => $t['per'] ) ) );
			$line = ais_task_params_line( $fake );
			echo '<li>' . ais_task_badge( $t['type'] ) . '<div><span dir="auto">' . esc_html( $t['title'] ) . '</span><small class="ais-muted">' . esc_html( implode( ' · ', array_filter( array( ais_task_type_label( $t['type'] ), $line, 'hifz' === $t['type'] ? ais_t( 'imp_surah_each' ) : '' ) ) ) ) . '</small>' . ais_task_letters_html( $fake ) . '</div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ol></section>';
	}
	if ( $p['surahs'] ) {
		echo '<section class="ais-imp-block"><h4>' . ais_icon( 'quran' ) . esc_html( ais_t( 'sur_title' ) ) . '</h4><ul class="ais-imp-sur">'; // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $p['surahs'] as $sid => $s ) {
			echo '<li><strong dir="auto">' . esc_html( $names[ $sid ] ?? $s['name'] ) . '</strong> <span lang="ar" dir="rtl">' . esc_html( implode( ' + ', array_map( static function ( $n ) { return ais_surah_names_ar()[ $n - 1 ]; }, $s['list'] ) ) ) . '</span></li>'; // phpcs:ignore Generic.Formatting
		}
		echo '</ul></section>';
	}
	if ( $p['ignored'] ) {
		echo '<details class="ais-imp-ign"><summary class="ais-link">' . esc_html( ais_t( 'imp_ignored', count( $p['ignored'] ) ) ) . '</summary><ul>';
		foreach ( $p['ignored'] as $l ) {
			echo '<li dir="auto">' . esc_html( $l ) . '</li>';
		}
		echo '</ul></details>';
	}
	if ( ! $p['problems'] ) {
		ais_form( 'week_import_apply', $back, 'ais-actions' );
		echo '<input type="hidden" name="class_id" value="' . (int) $cid . '"><button class="btn btn--petrol">' . ais_icon( 'check' ) . esc_html( ais_t( 'imp_apply' ) ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p class="ais-muted ais-small">' . esc_html( ais_t( 'imp_apply_hint' ) ) . '</p>';
	}
	echo '</div>';
}
