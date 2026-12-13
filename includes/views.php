<?php
/**
 * Ansichten des Portals.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ais_get( string $k, string $d = '' ): string {
	return isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : $d; // phpcs:ignore WordPress.Security.NonceVerification
}

/** Formularanfang mit Nonce und Rücksprung. */
function ais_form( string $action, array $back = array(), string $class = 'ais-form' ): void {
	echo '<form method="post" action="' . esc_url( ais_url( $back ) ) . '" class="' . esc_attr( $class ) . '">';
	echo '<input type="hidden" name="ais_action" value="' . esc_attr( $action ) . '">';
	wp_nonce_field( 'ais_' . $action, '_ais', false );
	foreach ( array( 'view', 'id', 'tab', 'd' ) as $k ) {
		if ( isset( $back[ $k ] ) ) {
			echo '<input type="hidden" name="back_' . esc_attr( $k ) . '" value="' . esc_attr( $back[ $k ] ) . '">';
		}
	}
}

function ais_delete_button( string $action, int $id, array $back, string $label = '' ): void {
	ais_form( $action, $back, 'ais-inline' );
	echo '<input type="hidden" name="id" value="' . (int) $id . '">';
	echo '<button type="submit" class="ais-link ais-link--danger" data-confirm>' . esc_html( $label ? $label : ais_t( 'delete' ) ) . '</button></form>';
}

function ais_pct( ?float $v ): string {
	if ( null === $v ) {
		return '–';
	}
	// Arabisch: Zahl und Prozentzeichen als links-nach-rechts-Einheit isolieren (sonst „% 87“).
	if ( ais_is_en() ) {
		return round( $v * 100 ) . '%';
	}
	return ais_is_ar() ? "\u{2066}" . round( $v * 100 ) . "%\u{2069}" : round( $v * 100 ) . ' %';
}

function ais_grade_label( int $g ): string {
	return ais_t( 'grade_' . max( 1, min( 4, $g ) ) );
}

function ais_status_label( string $s ): string {
	$m = array( 'p' => 'att_present', 'l' => 'att_late', 'a' => 'att_absent', 'e' => 'att_excused' );
	return ais_t( $m[ $s ] ?? 'att_present' );
}

/** Freitext (z. B. Unterrichtszeit) richtungsneutral ausgeben; Uhrzeit-Spannen wie „10:00 - 13:00“ bleiben auch in arabischem Text in der richtigen Reihenfolge. */
function ais_schedule_html( string $text ): string {
	$h = esc_html( $text );
	$h = preg_replace( '/\d{1,2}[:.]\d{2}\s*[-–]\s*\d{1,2}[:.]\d{2}/u', '<bdi dir="ltr">$0</bdi>', $h );
	return '<bdi dir="auto">' . $h . '</bdi>';
}

/** Einstieg. */
function ais_render(): void {
	if ( ! is_user_logged_in() ) {
		ais_install_hint();
		ais_view_login();
		return;
	}
	if ( ! ais_has_portal_role() ) {
		echo '<div class="ais-card"><p>' . esc_html( ais_t( 'no_access' ) ) . '</p>';
		ais_userbar_logout();
		echo '</div>';
		return;
	}
	do_action( 'ais_render_top' );
	ais_userbar();
	ais_flash();
	ais_install_hint();
	$view = ais_get( 'view', 'home' );
	$id   = absint( ais_get( 'id' ) );
	$map  = array(
		'home'         => 'ais_view_home',
		'classes'      => 'ais_view_classes',
		'class'        => 'ais_view_class',
		'class_edit'   => 'ais_view_class_edit',
		'students'     => 'ais_view_students',
		'student'      => 'ais_view_student',
		'student_edit' => 'ais_view_student_edit',
		'users'        => 'ais_view_users',
		'news'         => 'ais_view_news',
		'absences'     => 'ais_view_absences',
	);
	$map  = apply_filters( 'ais_views', $map );
	$fn = $map[ $view ] ?? 'ais_view_home';
	call_user_func( $fn, $id );
	echo '<p class="ais-privacy">' . ais_icon( 'lock' ) . esc_html( ais_t( 'privacy_note' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
}

function ais_icon( string $name ): string {
	$p = array(
		'lock'   => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
		'book'   => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5z"/><path d="M4 19.5V21h16"/>',
		'users'  => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M21.5 20a6.5 6.5 0 0 0-4-6"/>',
		'check'  => '<path d="m4 12 5 5L20 6"/>',
		'clock'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		'bell'   => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10 20a2 2 0 0 0 4 0"/>',
		'star'   => '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z"/>',
		'plus'   => '<path d="M12 5v14M5 12h14"/>',
		'logout' => '<path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/>',
		// 0.4.0: Icons für Navigation, Reiter und Aufgaben.
		'home'     => '<path d="m3 11 9-7 9 7"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
		'more'     => '<circle cx="5" cy="12" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="19" cy="12" r="1.3"/>',
		'tasks'    => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 13l2 2 4-4"/>',
		'quran'    => '<path d="M2 5h6a4 4 0 0 1 4 4v11a3 3 0 0 0-3-3H2z"/><path d="M22 5h-6a4 4 0 0 0-4 4v11a3 3 0 0 1 3-3h7z"/>',
		'mic'      => '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>',
		'pencil'   => '<path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4z"/><path d="M14 6l4 4"/>',
		'sheet'    => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/>',
		'camera'   => '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
		'redo'     => '<path d="M4 12a8 8 0 1 0 2.3-5.7L4 8.5"/><path d="M4 4v4.5h4.5"/>',
		'calendar' => '<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/>',
		'trophy'   => '<path d="M8 4h8v5a4 4 0 0 1-8 0z"/><path d="M8 6H5a3 3 0 0 0 3 4M16 6h3a3 3 0 0 1-3 4M12 13v4M8 20h8"/>',
		'inbox'    => '<path d="M3 13h5l1 3h6l1-3h5"/><path d="M5 5h14l2 8v6H3v-6z"/>',
		'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
		'megaphone'=> '<path d="M3 10v4l13 5V5z"/><path d="M16 9a3 3 0 0 1 0 6M7 15.5V20h3v-3.3"/>',
		'chart'    => '<path d="M4 20V11M10 20V5M16 20v-6M2 20h20"/>',
		'eye'      => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
	);
	return '<svg class="ais-ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . ( $p[ $name ] ?? '' ) . '</svg>';
}

function ais_flash(): void {
	$m = ais_get( 'msg' );
	if ( '' === $m ) {
		return;
	}
	if ( 'link_ready' === $m ) {
		return; // Der Link-Kasten ist Meldung genug.
	}
	$bad = in_array( $m, array( 'error', 'forbidden', 'login_failed', 'invite_failed', 'photo_bad', 'audio_bad', 'viewas_readonly', 'wk_dup', 'wk_past', 'imp_blocked' ), true );
	$key = in_array( $m, array( 'saved', 'deleted', 'error', 'forbidden', 'invite_sent', 'invite_failed', 'user_exists', 'abs_sent', 'app_accepted', 'task_saved', 'task_done', 'photo_bad', 'audio_bad', 'viewas_readonly', 'wk_dup', 'wk_past', 'wk_copied', 'wk_nothing', 'imp_done', 'imp_blocked' ), true ) ? $m : 'saved';
	if ( 'invite_sent' === $m ) {
		echo '<div class="ais-flash" role="status">' . esc_html( ais_t( 'invite_sent' ) . ' ' . ais_t( 'invite_spam_hint' ) ) . '</div>';
		return;
	}
	echo '<div class="ais-flash' . ( $bad ? ' ais-flash--bad' : '' ) . '" role="status">' . esc_html( ais_t( $key ) ) . '</div>';
}

/* ---------- Login ---------- */

function ais_view_login(): void {
	$failed = 'login_failed' === ais_get( 'msg' );
	?>
	<div class="ais-login">
		<div class="ais-card ais-login__card">
			<h2><?php ais_e( 'login_title' ); ?></h2>
			<p class="ais-muted"><?php ais_e( 'login_lead' ); ?></p>
			<?php if ( $failed ) : ?><div class="ais-flash ais-flash--bad" role="alert"><?php ais_e( 'login_failed' ); ?></div><?php endif; ?>
			<?php ais_form( 'login', array(), 'ais-form' ); ?>
				<label class="ais-field"><span><?php ais_e( 'user' ); ?></span><input type="text" name="log" autocomplete="username" required dir="ltr"></label>
				<label class="ais-field"><span><?php ais_e( 'pass' ); ?></span><input type="password" name="pwd" autocomplete="current-password" required dir="ltr"></label>
				<label class="ais-check"><input type="checkbox" name="rememberme" value="1"> <?php ais_e( 'remember' ); ?></label>
				<button type="submit" class="btn btn--petrol ais-btn-full"><?php ais_e( 'login_btn' ); ?></button>
			</form>
			<p class="ais-login__lost"><a href="<?php echo esc_url( wp_lostpassword_url( ais_url() ) ); ?>"><?php ais_e( 'lost_pass' ); ?></a></p>
		</div>
		<ul class="ais-login__roles">
			<li><?php echo ais_icon( 'users' ); // phpcs:ignore ?><strong><?php ais_e( 'role_ais_leiter' ); ?></strong><span><?php echo esc_html( ais_pick( 'Klassen, Schüler, Lehrkräfte und Auswertungen', 'الفصول والطلاب والمعلمون والإحصاءات', 'Classes, students, teachers and reports' ) ); ?></span></li>
			<li><?php echo ais_icon( 'book' ); // phpcs:ignore ?><strong><?php ais_e( 'role_ais_lehrer' ); ?></strong><span><?php echo esc_html( ais_pick( 'Anwesenheit, Hifz und Wiederholung, Unterrichtstagebuch', 'الحضور، تسجيل الحفظ والمراجعة، سجلّ الدروس', 'Attendance, Hifz and revision, lesson log' ) ); ?></span></li>
			<li><?php echo ais_icon( 'star' ); // phpcs:ignore ?><strong><?php ais_e( 'role_ais_eltern' ); ?></strong><span><?php echo esc_html( ais_pick( 'Fortschritt, Anwesenheit und Hausaufgaben der Kinder', 'متابعة تقدّم الأبناء والحضور والواجبات', 'Your children’s progress, attendance and homework' ) ); ?></span></li>
		</ul>
	</div>
	<?php
}

/* ---------- Kopfleiste und Navigation ---------- */

function ais_nav_icon( string $k ): string {
	$m = array(
		'home'         => 'home',
		'classes'      => 'book',
		'students'     => 'users',
		'absences'     => 'calendar',
		'news'         => 'megaphone',
		'users'        => 'user',
		'applications' => 'inbox',
		'honor'        => 'trophy',
		'tasks'        => 'tasks',
		'attendance'   => 'check',
		'hifz'         => 'quran',
		'lessons'      => 'sheet',
		'points'       => 'star',
		'overview'     => 'eye',
		'week'         => 'calendar',
	);
	return $m[ $k ] ?? 'star';
}

function ais_userbar_logout(): void {
	echo '<a class="ais-link" href="' . esc_url( wp_nonce_url( ais_url( array( 'ais_logout' => '1' ) ), 'ais_logout' ) ) . '">' . ais_icon( 'logout' ) . esc_html( ais_t( 'logout' ) ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
}

function ais_userbar(): void {
	$u    = wp_get_current_user();
	$view = ais_get( 'view', 'home' );
	$nav  = array( 'home' => ais_t( 'nav_home' ) );
	if ( ais_can_manage() ) {
		$nav += array(
			'classes'  => ais_t( 'nav_classes' ),
			'students' => ais_t( 'nav_students' ),
			'absences' => ais_t( 'nav_absences' ),
			'news'     => ais_t( 'nav_news' ),
			'users'    => ais_t( 'nav_users' ),
		);
	} elseif ( ais_can_teach() ) {
		$nav += array(
			'classes'  => ais_t( 'nav_my_classes' ),
			'absences' => ais_t( 'nav_absences' ),
		);
	}
	$nav      = apply_filters( 'ais_nav', $nav );
	$sections = array(
		'class'        => 'classes',
		'class_edit'   => 'classes',
		'student'      => ais_can_manage() ? 'students' : 'home',
		'student_edit' => 'students',
	);
	$current  = $sections[ $view ] ?? $view;
	?>
	<div class="ais-bar">
		<div class="ais-bar__who">
			<span class="ais-avatar" aria-hidden="true"><?php echo esc_html( mb_strtoupper( mb_substr( $u->display_name, 0, 1 ) ) ); ?></span>
			<span><strong><?php echo esc_html( ais_t( 'hello', $u->display_name ) ); ?></strong><small><?php echo esc_html( ais_user_role_label( $u ) ); ?> · <?php echo esc_html( ais_today_line() ); ?></small></span>
		</div>
		<span class="ais-bar__links"><a class="ais-link" href="<?php echo esc_url( ais_url( array( 'view' => 'profile' ) ) ); ?>"><?php echo ais_icon( 'users' ); // phpcs:ignore ?><?php ais_e( 'my_profile' ); ?></a><?php ais_userbar_logout(); ?></span>
	</div>
	<?php if ( count( $nav ) > 1 || 'home' !== $view ) : ?>
	<nav class="ais-nav" aria-label="<?php ais_e( 'portal' ); ?>">
		<?php foreach ( $nav as $k => $label ) : ?>
			<a href="<?php echo esc_url( ais_url( 'home' === $k ? array() : array( 'view' => $k ) ) ); ?>"<?php echo $current === $k ? ' aria-current="page"' : ''; ?>><?php echo ais_icon( ais_nav_icon( $k ) ); // phpcs:ignore ?><span><?php echo esc_html( $label ); ?></span></a>
		<?php endforeach; ?>
	</nav>
	<?php ais_tabbar( $nav, $current ); ?>
	<?php endif; ?>
	<?php
}

/* ---------- Übersicht ---------- */

function ais_view_home(): void {
	if ( ais_can_manage() ) {
		ais_home_manager();
	} elseif ( ais_can_teach() ) {
		ais_home_teacher();
	}
	if ( ais_is_parent() ) {
		ais_home_parent();
	}
	if ( ais_is_student_user() && ! ais_can_teach() ) {
		$s = ais_student_of_user( get_current_user_id() );
		if ( $s ) {
			ais_student_profile( $s );
		}
	}
}

function ais_kpi( string $value, string $label, string $icon, string $url = '' ): void {
	$tag = $url ? 'a href="' . esc_url( $url ) . '"' : 'div';
	echo '<' . $tag . ' class="ais-kpi' . ( $url ? ' ais-kpi--link' : '' ) . '">' . ais_icon( $icon ) . '<strong>' . esc_html( $value ) . '</strong><span>' . esc_html( $label ) . '</span></' . ( $url ? 'a' : 'div' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
}

/** Erste Schritte für die Schulleitung, solange noch etwas fehlt. */
function ais_setup_steps( int $n_teachers, int $n_classes, int $n_students ): void {
	if ( ( $n_teachers && $n_classes && $n_students ) || get_user_meta( get_current_user_id(), 'ais_steps_hidden', true ) ) {
		return;
	}
	$steps = array(
		array( $n_teachers > 0, 'step1_t', 'step1_d', array( 'view' => 'users' ), 'step1_btn' ),
		array( $n_classes > 0, 'step2_t', 'step2_d', array( 'view' => 'class_edit' ), 'class_new' ),
		array( $n_students > 0, 'step3_t', 'step3_d', array( 'view' => 'student_edit' ), 'student_new' ),
	);
	$next = 0;
	foreach ( $steps as $i => $s ) {
		if ( ! $s[0] ) {
			$next = $i;
			break;
		}
	}
	echo '<section class="ais-card ais-steps"><div class="ais-titlebar"><h2>' . esc_html( ais_t( 'steps_title' ) ) . '</h2>';
	ais_form( 'steps_hide', array(), 'ais-inline' );
	echo '<button class="ais-link ais-steps__hide">' . esc_html( ais_t( 'steps_hide' ) ) . ' ×</button></form></div><ol>';
	foreach ( $steps as $i => $s ) {
		$cls = $s[0] ? 'is-done' : ( $i === $next ? 'is-next' : '' );
		echo '<li class="' . esc_attr( $cls ) . '"><span class="ais-steps__n" aria-hidden="true">' . ( $s[0] ? '✓' : (int) ( $i + 1 ) ) . '</span><div><strong>' . esc_html( ais_t( $s[1] ) ) . '</strong>' . ( $s[0] ? ' <span class="ais-tchip ais-tchip--ok">' . esc_html( ais_t( 'steps_done' ) ) . '</span>' : '' ) . '<p class="ais-muted">' . esc_html( ais_t( $s[2] ) ) . '</p>';
		echo '<a class="btn btn--sm ' . ( $i === $next ? 'btn--petrol' : 'btn--soft' ) . '" href="' . esc_url( ais_url( $s[3] ) ) . '">' . ais_icon( 'plus' ) . esc_html( ais_t( $s[4] ) ) . '</a></div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</ol></section>';
}

function ais_home_manager(): void {
	$students = ais_students();
	$classes  = ais_classes();
	$open     = ais_absences( 'open' );
	// Lehrkräfte = Rolle Lehrkraft + alle, die mindestens eine Klasse unterrichten (auch Schulleitung).
	$tids = wp_list_pluck( ais_users( array( 'ais_lehrer' ) ), 'ID' );
	foreach ( $classes as $c ) {
		if ( (int) $c->teacher_id ) {
			$tids[] = (int) $c->teacher_id;
		}
	}
	$teachers = array_unique( array_map( 'intval', $tids ) );
	$mine     = array_values(
		array_filter(
			$classes,
			static function ( $c ) {
				return (int) $c->teacher_id === get_current_user_id();
			}
		)
	);
	$all_ids  = array_map( 'intval', wp_list_pluck( $classes, 'id' ) );
	do_action( 'ais_home_manager_top' );
	echo '<div class="ais-tiles">';
	ais_tile( ais_num( count( $students ) ), ais_t( 'k_students' ), 'users', 'gold', ais_url( array( 'view' => 'students' ) ) );
	ais_tile( ais_num( count( $classes ) ), ais_t( 'k_classes' ), 'book', 'blue', ais_url( array( 'view' => 'classes' ) ) );
	ais_tile( ais_num( count( $teachers ) ), ais_t( 'k_teachers' ), 'user', 'violet', ais_url( array( 'view' => 'users' ) ) );
	ais_tile( ais_pct( ais_attendance_rate() ), ais_t( 'dash_att' ), 'check', 'green', '', ais_t( 'dash_30d' ) );
	ais_tile( ais_num( ais_recent_new_ayat() ), ais_t( 'dash_new_ayat' ), 'quran', 'teal', '', ais_t( 'dash_30d' ) );
	echo '</div>';
	ais_setup_steps( count( $teachers ), count( $classes ), count( $students ) );
	echo '<div class="ais-dash">';
	ais_waiting_panel(
		array(
			array( 'inbox', ais_t( 'dash_w_apps' ), count( ais_applications( 'new' ) ), ais_url( array( 'view' => 'applications' ) ) ),
			array( 'tasks', ais_t( 'dash_w_tasks' ), ais_tasks_to_review( $all_ids ), ais_url( array( 'view' => 'classes' ) ) ),
			array( 'calendar', ais_t( 'dash_w_abs' ), count( $open ), ais_url( array( 'view' => 'absences' ) ) ),
			array( 'user', ais_t( 'dash_w_invites' ), ais_pending_invites(), ais_url( array( 'view' => 'users' ) ) ),
		)
	);
	ais_today_panel( $classes );
	ais_att_panel();
	ais_week_panel();
	echo '</div>';
	if ( $mine ) {
		echo '<h2 class="ais-h2">' . esc_html( ais_t( 'nav_my_classes' ) ) . '</h2>';
		ais_class_cards( $mine );
	}
	// 0.7.1: Schulleitung sieht auf der Übersicht auch alle anderen Klassen.
	$mine_ids = array_map( 'intval', wp_list_pluck( $mine, 'id' ) );
	$others   = array_values(
		array_filter(
			$classes,
			static function ( $c ) use ( $mine_ids ) {
				return ! in_array( (int) $c->id, $mine_ids, true );
			}
		)
	);
	if ( $others ) {
		echo '<div class="ais-titlebar"><h2 class="ais-h2">' . esc_html( $mine ? ais_t( 'dash_other_classes' ) : ais_t( 'all_classes' ) ) . '</h2><a class="ais-panel__more" href="' . esc_url( ais_url( array( 'view' => 'classes' ) ) ) . '">' . esc_html( ais_t( 'dash_manage_classes' ) ) . ' ›</a></div>';
		ais_class_cards( $others );
	}
	echo '<div class="ais-dash">';
	ais_panel_open( ais_t( 'top_students' ), 'quran', 'teal', '<a class="ais-panel__more" href="' . esc_url( ais_url( array( 'view' => 'students' ) ) ) . '">' . esc_html( ais_t( 'dash_all_students', ais_num( count( $students ) ) ) ) . ' ›</a>' );
	$rows = array();
	foreach ( $students as $s ) {
		$rows[] = array( $s, ais_progress( (int) $s->id ) );
	}
	usort(
		$rows,
		static function ( $a, $b ) {
			return $b[1]['ayat'] <=> $a[1]['ayat'];
		}
	);
	ais_progress_list( array_slice( $rows, 0, 8 ) );
	ais_panel_close();
	ais_panel_open( ais_t( 'recent_hifz' ), 'clock', 'blue' );
	ais_hifz_table( ais_recent_hifz(), true );
	ais_panel_close();
	echo '</div>';
	do_action( 'ais_home_manager_bottom' );
}

function ais_progress_list( array $rows ): void {
	if ( ! $rows ) {
		echo '<p class="ais-muted">' . esc_html( ais_t( 'none' ) ) . '</p>';
		return;
	}
	echo '<ul class="ais-plist">';
	foreach ( $rows as $r ) {
		list( $s, $p ) = $r;
		$w             = max( 1, round( $p['pct'] * 100, 1 ) );
		echo '<li><a href="' . esc_url( ais_url( array( 'view' => 'student', 'id' => (string) $s->id ) ) ) . '">' . esc_html( ais_student_name( $s ) ) . '</a>';
		echo '<span class="ais-bar-mini" style="--w:' . esc_attr( (string) $w ) . '%"><i></i></span>';
		echo '<small>' . esc_html( ais_t( 'memorized', ais_num( $p['ayat'] ), ais_num( ais_total_ayat() ) ) ) . '</small></li>';
	}
	echo '</ul>';
}

function ais_home_teacher(): void {
	$classes = ais_my_classes();
	$ids     = array_map( 'intval', wp_list_pluck( $classes, 'id' ) );
	do_action( 'ais_home_teacher_top', $classes );
	$n = 0;
	foreach ( $classes as $c ) {
		$n += (int) $c->n;
	}
	$wait = array();
	foreach ( $classes as $c ) {
		$wait[] = array( 'tasks', ais_t( 'dash_w_tasks_in', $c->name ), ais_tasks_to_review( array( (int) $c->id ) ), ais_url( array( 'view' => 'class', 'id' => (string) $c->id, 'tab' => 'tasks' ) ) );
	}
	echo '<div class="ais-tiles">';
	ais_tile( ais_num( $n ), ais_t( 'k_my_students' ), 'users', 'gold' );
	ais_tile( ais_num( count( $classes ) ), ais_t( 'k_classes' ), 'book', 'blue', ais_url( array( 'view' => 'classes' ) ) );
	ais_tile( $ids ? ais_pct( ais_attendance_rate( array( 'class_ids' => $ids ) ) ) : '–', ais_t( 'dash_att' ), 'check', 'green', '', ais_t( 'dash_30d' ) );
	ais_tile( ais_num( $ids ? ais_tasks_to_review( $ids ) : 0 ), ais_t( 'dash_to_review' ), 'tasks', 'violet' );
	echo '</div>';
	echo '<div class="ais-dash">';
	ais_waiting_panel( $wait );
	ais_today_panel( $classes );
	echo '</div>';
	echo '<h2 class="ais-h2">' . esc_html( ais_t( 'nav_my_classes' ) ) . '</h2>';
	ais_class_cards( $classes );
	if ( $ids ) {
		echo '<div class="ais-dash">';
		ais_att_panel( $ids );
		ais_week_panel( $ids );
		echo '</div>';
		ais_panel_open( ais_t( 'recent_hifz' ), 'clock', 'blue' );
		ais_hifz_table( ais_recent_hifz( $ids ), true );
		ais_panel_close();
	}
}

function ais_class_cards( array $classes ): void {
	if ( ! $classes ) {
		echo '<p class="ais-muted">' . esc_html( ais_t( 'none' ) ) . '</p>';
		return;
	}
	echo '<div class="ais-cards">';
	foreach ( $classes as $c ) {
		$t    = $c->teacher_id ? get_user_by( 'id', (int) $c->teacher_id ) : null;
		$rate = ais_attendance_rate( array( 'class_id' => (int) $c->id ) );
		echo '<a class="ais-card ais-classcard" href="' . esc_url( ais_url( array( 'view' => 'class', 'id' => (string) $c->id ) ) ) . '">';
		echo '<span class="ais-tag ais-tag--' . esc_attr( $c->type ) . '">' . esc_html( ais_type_label( $c->type ) ) . '</span>';
		echo '<strong>' . esc_html( $c->name ) . '</strong>';
		echo '<span class="ais-muted">' . esc_html( $t ? $t->display_name : ais_t( 'no_teacher' ) ) . '</span>';
		if ( $c->schedule ) {
			echo '<span class="ais-meta">' . ais_icon( 'clock' ) . ais_schedule_html( (string) $c->schedule ) . '</span>'; // phpcs:ignore
		}
		echo '<span class="ais-classcard__foot"><span>' . esc_html( ais_t( 'students_count', (int) $c->n ) ) . '</span><span>' . esc_html( ais_t( 'attendance_rate' ) . ' ' . ais_pct( $rate ) ) . '</span></span>';
		echo '</a>';
	}
	echo '</div>';
}

function ais_home_parent(): void {
	$kids = ais_children_of( get_current_user_id() );
	echo '<h2 class="ais-h2">' . esc_html( ais_t( 'nav_children' ) ) . '</h2>';
	if ( ! $kids ) {
		echo '<div class="ais-card"><p>' . esc_html( ais_t( 'no_children' ) ) . '</p></div>';
		return;
	}
	echo '<div class="ais-cards">';
	$cids = array();
	foreach ( $kids as $k ) {
		$p    = ais_progress( (int) $k->id );
		$rate = ais_attendance_rate( array( 'student_id' => (int) $k->id ) );
		$cl   = ais_student_class_ids( (int) $k->id );
		$cids = array_merge( $cids, $cl );
		$last = ais_hifz_entries( (int) $k->id, 1 );
		echo '<a class="ais-card ais-kid" href="' . esc_url( ais_url( array( 'view' => 'student', 'id' => (string) $k->id ) ) ) . '">';
		echo '<span class="ais-ring" style="--p:' . esc_attr( (string) round( $p['pct'] * 100, 1 ) ) . '"><b>' . esc_html( (string) round( $p['pct'] * 100 ) ) . '%</b></span>';
		echo '<span class="ais-kid__body"><strong>' . esc_html( ais_student_name( $k ) ) . '</strong>';
		echo '<span class="ais-muted">' . esc_html( ais_t( 'memorized', ais_num( $p['ayat'] ), ais_num( ais_total_ayat() ) ) ) . '</span>';
		echo '<span class="ais-muted">' . esc_html( ais_t( 'attendance_rate' ) . ': ' . ais_pct( $rate ) ) . '</span>';
		$lvl = ais_level( ais_points_total( (int) $k->id ), ais_is_young( $k ) );
		echo '<span class="ais-kid__level">' . esc_html( ( $lvl[2] ? $lvl[2] . ' ' : '★ ' ) . $lvl[1] . ' · ' . ais_t( 'points_total', ais_num( ais_points_total( (int) $k->id ) ) ) ) . '</span>';
		if ( $last ) {
			echo '<span class="ais-meta">' . esc_html( ais_date( $last[0]->day ) . ' · ' . ais_surah_name( (int) $last[0]->surah ) . ' ' . $last[0]->ayah_from . '–' . $last[0]->ayah_to ) . '</span>';
		}
		echo '<span class="ais-link">' . esc_html( ais_t( 'open_profile' ) ) . '</span></span></a>';
	}
	echo '</div>';
	$cids = array_unique( $cids );
	ais_family_tasks( $kids );
	echo '<div class="ais-grid2">';
	echo '<section class="ais-card"><h2>' . esc_html( ais_t( 'news_recent' ) ) . '</h2>';
	ais_news_list( ais_news( $cids ), false );
	echo '</section><section class="ais-card"><h2>' . esc_html( ais_t( 'lessons_recent' ) ) . '</h2>';
	ais_lesson_list( ais_lessons( $cids, 6 ), false );
	echo '</section></div>';
}

/* ---------- Klassen ---------- */

function ais_view_classes(): void {
	if ( ! ais_can_teach() ) {
		echo '<p>' . esc_html( ais_t( 'forbidden' ) ) . '</p>';
		return;
	}
	echo '<div class="ais-titlebar"><h2 class="ais-h2">' . esc_html( ais_can_manage() ? ais_t( 'nav_classes' ) : ais_t( 'nav_my_classes' ) ) . '</h2>';
	if ( ais_can_manage() ) {
		echo '<a class="btn btn--petrol btn--sm" href="' . esc_url( ais_url( array( 'view' => 'class_edit' ) ) ) . '">' . ais_icon( 'plus' ) . esc_html( ais_t( 'class_new' ) ) . '</a>'; // phpcs:ignore
	}
	echo '</div>';
	$classes = ais_my_classes();
	ais_class_cards( $classes );
	if ( ais_can_manage() && count( $classes ) > 1 ) {
		echo '<section class="ais-card ais-order"><h2>' . esc_html( ais_t( 'order_title' ) ) . '</h2><ol>';
		$last = count( $classes ) - 1;
		foreach ( $classes as $i => $c ) {
			echo '<li><span dir="auto">' . esc_html( $c->name ) . '</span><span class="ais-order__btns">';
			foreach ( array( 'up' => $i > 0, 'down' => $i < $last ) as $dir => $ok ) {
				ais_form( 'class_move', array( 'view' => 'classes' ), 'ais-inline' );
				echo '<input type="hidden" name="id" value="' . (int) $c->id . '"><input type="hidden" name="dir" value="' . esc_attr( $dir ) . '">';
				echo '<button type="submit" class="ais-order__btn" aria-label="' . esc_attr( ais_t( 'move_' . $dir ) . ': ' . $c->name ) . '" title="' . esc_attr( ais_t( 'move_' . $dir ) ) . '"' . ( $ok ? '' : ' disabled' ) . '>' . ( 'up' === $dir ? '▲' : '▼' ) . '</button></form>';
			}
			echo '</span></li>';
		}
		echo '</ol></section>';
	}
}

function ais_view_class_edit( int $id ): void {
	if ( ! ais_can_manage() ) {
		echo '<p>' . esc_html( ais_t( 'forbidden' ) ) . '</p>';
		return;
	}
	$c        = $id ? ais_class( $id ) : null;
	$teachers = ais_users( array( 'ais_lehrer', 'ais_leiter', 'administrator' ) );
	echo '<section class="ais-card ais-narrow"><h2>' . esc_html( $c ? ais_t( 'class_edit' ) : ais_t( 'class_new' ) ) . '</h2>';
	ais_form( 'class_save', array( 'view' => 'class_edit', 'id' => (string) $id ) );
	echo '<input type="hidden" name="id" value="' . (int) $id . '">';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'class_name' ) ) . '</span><input name="ais_name" required maxlength="120" value="' . esc_attr( $c->name ?? '' ) . '"></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'class_type' ) ) . '</span><select name="type">';
	foreach ( array( 'hifz', 'arabic', 'tajwid', 'islam' ) as $t ) {
		echo '<option value="' . esc_attr( $t ) . '"' . selected( $c->type ?? 'hifz', $t, false ) . '>' . esc_html( ais_type_label( $t ) ) . '</option>';
	}
	echo '</select></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'sort_order' ) ) . '</span><input type="number" name="sort_order" min="0" max="999" inputmode="numeric" value="' . esc_attr( (string) ( $c ? (int) $c->sort_order : ais_next_class_order() ) ) . '"><small class="ais-muted">' . esc_html( ais_t( 'sort_order_hint' ) ) . '</small></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'teacher' ) ) . '</span><select name="teacher_id"><option value="0">' . esc_html( ais_t( 'no_teacher' ) ) . '</option>';
	foreach ( $teachers as $t ) {
		echo '<option value="' . (int) $t->ID . '"' . selected( (int) ( $c->teacher_id ?? 0 ), (int) $t->ID, false ) . '>' . esc_html( $t->display_name . ( in_array( 'ais_lehrer', (array) $t->roles, true ) ? '' : ' (' . ais_t( 'role_ais_leiter' ) . ')' ) ) . '</option>';
	}
	echo '</select></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'schedule' ) ) . '</span><input name="schedule" maxlength="120" placeholder="' . esc_attr( ais_t( 'schedule_ph' ) ) . '" value="' . esc_attr( $c->schedule ?? '' ) . '"></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'program' ) ) . '</span><input name="program" maxlength="190" placeholder="' . esc_attr( ais_t( 'program_ph' ) ) . '" value="' . esc_attr( $c->program ?? '' ) . '"></label>';
	echo '<div class="ais-actions"><button class="btn btn--petrol">' . esc_html( ais_t( 'save' ) ) . '</button><a class="btn btn--soft" href="' . esc_url( ais_url( array( 'view' => 'classes' ) ) ) . '">' . esc_html( ais_t( 'cancel' ) ) . '</a></div></form>';
	if ( $c ) {
		echo '<hr class="ais-sep">';
		ais_delete_button( 'class_delete', (int) $c->id, array( 'view' => 'classes' ) );
	}
	echo '</section>';
}

function ais_view_class( int $id ): void {
	$c = ais_class( $id );
	if ( ! $c || ! ais_can_access_class( $id ) ) {
		echo '<p>' . esc_html( ais_t( 'forbidden' ) ) . '</p>';
		return;
	}
	$tab  = ais_get( 'tab', 'overview' );
	$tabs = array(
		'overview'   => ais_t( 'tab_overview' ),
		'week'       => ais_t( 'tab_week' ),
		'attendance' => ais_t( 'tab_attendance' ),
		'tasks'      => ais_t( 'tab_tasks' ),
		'hifz'       => ais_t( 'tab_hifz' ),
		'lessons'    => ais_t( 'tab_lessons' ),
		'students'   => ais_t( 'tab_students' ),
		'points'     => ais_t( 'tab_points' ),
		'news'       => ais_t( 'tab_news' ),
	);
	if ( 'hifz' !== $c->type && 'tajwid' !== $c->type ) {
		unset( $tabs['hifz'] );
	}
	if ( ! isset( $tabs[ $tab ] ) ) {
		$tab = 'overview';
	}
	$t = $c->teacher_id ? get_user_by( 'id', (int) $c->teacher_id ) : null;
	echo '<div class="ais-titlebar"><div><span class="ais-tag ais-tag--' . esc_attr( $c->type ) . '">' . esc_html( ais_type_label( $c->type ) ) . '</span><h2 class="ais-h2">' . esc_html( $c->name ) . '</h2>';
	echo '<p class="ais-muted">' . implode( ' · ', array_map( 'ais_schedule_html', array_filter( array( $t ? $t->display_name : '', (string) $c->schedule, (string) $c->program ) ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	if ( ais_can_manage() ) {
		echo '<a class="btn btn--soft btn--sm" href="' . esc_url( ais_url( array( 'view' => 'class_edit', 'id' => (string) $id ) ) ) . '">' . esc_html( ais_t( 'edit' ) ) . '</a>';
	}
	echo '</div>';
	echo '<nav class="ais-tabs">';
	foreach ( $tabs as $k => $label ) {
		echo '<a href="' . esc_url( ais_url( array( 'view' => 'class', 'id' => (string) $id, 'tab' => $k ) ) ) . '"' . ( $k === $tab ? ' aria-current="page"' : '' ) . '>' . ais_icon( ais_nav_icon( 'students' === $k ? 'students' : ( 'news' === $k ? 'news' : $k ) ) ) . '<span>' . esc_html( $label ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</nav>';
	$students = ais_students( $id );
	$back     = array( 'view' => 'class', 'id' => (string) $id, 'tab' => $tab );
	call_user_func( 'ais_class_tab_' . $tab, $c, $students, $back );
}

function ais_class_tab_attendance( $c, array $students, array $back ): void {
	$day = ais_get( 'd', ais_today() );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
		$day = ais_today();
	}
	$back['d'] = $day;
	echo '<section class="ais-card">';
	echo '<form method="get" action="' . esc_url( ais_url() ) . '" class="ais-dayform">';
	if ( ! function_exists( 'ai_lang' ) && 'de' !== ais_lang() ) {
		echo '<input type="hidden" name="lang" value="' . esc_attr( ais_lang() ) . '">';
	}
	echo '<input type="hidden" name="view" value="class"><input type="hidden" name="id" value="' . (int) $c->id . '"><input type="hidden" name="tab" value="attendance">';
	echo '<label class="ais-field ais-field--inline"><span>' . esc_html( ais_t( 'date' ) ) . '</span><input type="date" name="d" value="' . esc_attr( $day ) . '" data-autosubmit></label></form>';
	if ( ! $students ) {
		echo '<p class="ais-muted">' . esc_html( ais_t( 'no_students' ) ) . '</p></section>';
		return;
	}
	$cur      = ais_attendance_day( (int) $c->id, $day );
	$reported = ais_reported_absences( $day );
	ais_form( 'attendance_save', $back );
	echo '<input type="hidden" name="class_id" value="' . (int) $c->id . '"><input type="hidden" name="ais_day" value="' . esc_attr( $day ) . '">';
	echo '<div class="ais-att__all"><button type="button" class="btn btn--soft btn--sm" data-all-present>' . ais_icon( 'check' ) . esc_html( ais_pick( 'Alle da', 'الكل حاضر', 'All present' ) ) . '</button></div>'; // phpcs:ignore
	echo '<ul class="ais-att">';
	foreach ( $students as $s ) {
		$sid = (int) $s->id;
		$val = $cur[ $sid ] ?? ( in_array( $sid, $reported, true ) ? 'e' : '' );
		echo '<li><span class="ais-att__name">' . esc_html( ais_student_name( $s ) );
		if ( in_array( $sid, $reported, true ) ) {
			echo ' <small class="ais-tag ais-tag--note">' . esc_html( ais_t( 'att_reported' ) ) . '</small>';
		}
		echo '</span><span class="ais-seg" role="radiogroup" aria-label="' . esc_attr( ais_student_name( $s ) ) . '">';
		foreach ( array( 'p', 'l', 'a', 'e' ) as $st ) {
			echo '<label class="ais-seg__opt ais-seg__opt--' . esc_attr( $st ) . '"><input type="radio" name="st[' . $sid . ']" value="' . esc_attr( $st ) . '"' . checked( $val, $st, false ) . '><span>' . esc_html( ais_status_label( $st ) ) . '</span></label>'; // phpcs:ignore
		}
		echo '</span></li>';
	}
	echo '</ul>';
	echo '<label class="ais-check"><input type="checkbox" name="notify" value="1" checked> ' . esc_html( ais_t( 'att_notify' ) ) . '</label>';
	echo '<div class="ais-actions"><button class="btn btn--petrol">' . esc_html( ais_t( 'att_save' ) ) . '</button></div></form></section>';
}

function ais_surah_select( string $name = 'surah', int $sel = 114 ): void {
	echo '<select name="' . esc_attr( $name ) . '" data-surah>';
	for ( $i = 114; $i >= 1; $i-- ) { // Von hinten: Kinder beginnen meist mit Dschuz 30.
		echo '<option value="' . (int) $i . '"' . selected( $sel, $i, false ) . '>' . esc_html( ais_surah_name( $i ) ) . '</option>';
	}
	echo '</select>';
}

function ais_class_tab_hifz( $c, array $students, array $back ): void {
	echo '<section class="ais-card">';
	if ( ! $students ) {
		echo '<p class="ais-muted">' . esc_html( ais_t( 'no_students' ) ) . '</p></section>';
		return;
	}
	$pre = absint( ais_get( 'sid' ) );
	ais_form( 'hifz_save', $back, 'ais-form ais-form--grid' );
	echo '<input type="hidden" name="class_id" value="' . (int) $c->id . '">';
	echo '<label class="ais-field ais-span2"><span>' . esc_html( ais_t( 'student' ) ) . '</span><select name="student_id" required>';
	$last = (int) get_user_meta( get_current_user_id(), 'ais_last_hifz_student', true );
	foreach ( $students as $s ) {
		echo '<option value="' . (int) $s->id . '"' . selected( $pre ? $pre : $last, (int) $s->id, false ) . '>' . esc_html( ais_student_name( $s ) ) . '</option>';
	}
	echo '</select></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'date' ) ) . '</span><input type="date" name="ais_day" value="' . esc_attr( ais_today() ) . '"></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'hifz_kind' ) ) . '</span><select name="kind"><option value="new">' . esc_html( ais_t( 'kind_new' ) ) . '</option><option value="review">' . esc_html( ais_t( 'kind_review' ) ) . '</option></select></label>';
	// 0.5.0: Vorbelegung aus dem Überblick (?s=Sure&f=von&t=bis).
	$ps = min( 114, max( 0, absint( ais_get( 'hs' ) ) ) );
	$pf = $ps ? max( 1, absint( ais_get( 'hf' ) ) ) : 1;
	$pt = $ps ? max( $pf, absint( ais_get( 'ht' ) ) ) : 6;
	echo '<label class="ais-field ais-span2"><span>' . esc_html( ais_t( 'surah' ) ) . '</span>';
	ais_surah_select( 'surah', $ps ? $ps : 114 );
	echo '</label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'ayah_from' ) ) . '</span><input type="number" name="ayah_from" min="1" value="' . (int) $pf . '" inputmode="numeric" data-from></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'ayah_to' ) ) . '</span><input type="number" name="ayah_to" min="1" value="' . (int) $pt . '" inputmode="numeric" data-to' . ( $ps ? ' data-keep' : '' ) . '></label>';
	echo '<fieldset class="ais-field ais-span2"><legend>' . esc_html( ais_t( 'grade' ) ) . '</legend><span class="ais-seg ais-seg--grade">';
	foreach ( array( 4, 3, 2, 1 ) as $g ) {
		echo '<label class="ais-seg__opt ais-seg__opt--g' . (int) $g . '"><input type="radio" name="grade" value="' . (int) $g . '"' . checked( 3, $g, false ) . '><span>' . esc_html( ais_grade_label( $g ) ) . '</span></label>';
	}
	echo '</span><small class="ais-muted">' . esc_html( ais_t( 'hifz_hint' ) ) . '</small></fieldset>';
	echo '<label class="ais-field ais-span2"><span>' . esc_html( ais_t( 'note' ) ) . ' <em>(' . esc_html( ais_t( 'optional' ) ) . ')</em></span><input name="note" maxlength="255"></label>';
	echo '<div class="ais-actions ais-span2"><button class="btn btn--petrol">' . esc_html( ais_t( 'hifz_save' ) ) . '</button></div></form></section>';

	echo '<section class="ais-card"><h2>' . esc_html( ais_t( 'recent_hifz' ) ) . '</h2>';
	ais_hifz_table( ais_recent_hifz( array( (int) $c->id ), 15 ), true, $back );
	echo '</section>';
}

function ais_hifz_table( array $rows, bool $with_name, array $back = array() ): void {
	if ( ! $rows ) {
		echo '<p class="ais-muted">' . esc_html( ais_t( 'none' ) ) . '</p>';
		return;
	}
	echo '<ul class="ais-entries">';
	foreach ( $rows as $h ) {
		echo '<li class="ais-entry ais-entry--' . esc_attr( $h->kind ) . '">';
		echo '<span class="ais-entry__top">';
		if ( $with_name && isset( $h->first_name ) ) {
			echo '<a href="' . esc_url( ais_url( array( 'view' => 'student', 'id' => (string) $h->student_id ) ) ) . '"><strong>' . esc_html( trim( $h->first_name . ' ' . $h->last_name ) ) . '</strong></a>';
		}
		echo '<span class="ais-muted">' . esc_html( ais_date( $h->day ) ) . '</span></span>';
		echo '<span class="ais-entry__what"><span class="ais-tag ais-tag--' . esc_attr( $h->kind ) . '">' . esc_html( 'new' === $h->kind ? ais_t( 'kind_new' ) : ais_t( 'kind_review' ) ) . '</span> ';
		echo '<span>' . esc_html( ais_surah_name( (int) $h->surah ) ) . ' <bdi dir="ltr">' . (int) $h->ayah_from . '–' . (int) $h->ayah_to . '</bdi></span>';
		echo '<span class="ais-grade ais-grade--' . (int) $h->grade . '">' . esc_html( ais_grade_label( (int) $h->grade ) ) . '</span></span>';
		if ( $h->note ) {
			echo '<span class="ais-entry__note" dir="auto">' . esc_html( $h->note ) . '</span>';
		}
		if ( $back && ais_can_access_class( (int) $h->class_id ) ) {
			ais_form( 'hifz_delete', $back, 'ais-inline ais-entry__del' );
			echo '<input type="hidden" name="id" value="' . (int) $h->id . '"><button class="ais-link ais-link--danger" data-confirm>' . esc_html( ais_t( 'delete' ) ) . '</button></form>';
		}
		echo '</li>';
	}
	echo '</ul>';
}

function ais_class_tab_lessons( $c, array $students, array $back ): void {
	echo '<section class="ais-card">';
	ais_form( 'lesson_save', $back );
	echo '<input type="hidden" name="class_id" value="' . (int) $c->id . '">';
	echo '<label class="ais-field ais-field--inline"><span>' . esc_html( ais_t( 'date' ) ) . '</span><input type="date" name="ais_day" value="' . esc_attr( ais_today() ) . '"></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'lesson_topic' ) ) . '</span><textarea name="topic" rows="3" required></textarea></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'lesson_homework' ) ) . ' <em>(' . esc_html( ais_t( 'optional' ) ) . ')</em></span><textarea name="homework" rows="2"></textarea></label>';
	echo '<div class="ais-actions"><button class="btn btn--petrol">' . esc_html( ais_t( 'lesson_save' ) ) . '</button></div></form></section>';
	echo '<section class="ais-card"><h2>' . esc_html( ais_t( 'lessons_recent' ) ) . '</h2>';
	ais_lesson_list( ais_lessons( array( (int) $c->id ), 20 ), false, $back );
	echo '</section>';
}

function ais_lesson_list( array $rows, bool $with_class, array $back = array() ): void {
	if ( ! $rows ) {
		echo '<p class="ais-muted">' . esc_html( ais_t( 'none' ) ) . '</p>';
		return;
	}
	echo '<ul class="ais-entries">';
	foreach ( $rows as $l ) {
		echo '<li class="ais-entry"><span class="ais-entry__top"><strong>' . esc_html( ais_date( $l->day ) ) . '</strong><span class="ais-muted">' . esc_html( $l->class_name ) . '</span></span>';
		echo '<span class="ais-entry__text" dir="auto">' . nl2br( esc_html( $l->topic ) ) . '</span>';
		if ( $l->homework && ais_lesson_has_task( (int) $l->id ) ) {
			echo '<span class="ais-homework ais-homework--task">' . ais_icon( 'tasks' ) . esc_html( ais_t( 'hw_is_task' ) ) . ': <span dir="auto">' . esc_html( wp_trim_words( $l->homework, 12 ) ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} elseif ( $l->homework ) {
			echo '<span class="ais-homework"><b>' . esc_html( ais_t( 'lesson_homework' ) ) . ':</b> <span dir="auto">' . nl2br( esc_html( $l->homework ) ) . '</span></span>';
		}
		if ( $back ) {
			ais_form( 'lesson_delete', $back, 'ais-inline ais-entry__del' );
			echo '<input type="hidden" name="id" value="' . (int) $l->id . '"><button class="ais-link ais-link--danger" data-confirm>' . esc_html( ais_t( 'delete' ) ) . '</button></form>';
		}
		echo '</li>';
	}
	echo '</ul>';
}

function ais_class_tab_students( $c, array $students, array $back ): void {
	echo '<section class="ais-card">';
	$rows = array();
	foreach ( $students as $s ) {
		$rows[] = array( $s, ais_progress( (int) $s->id ) );
	}
	ais_progress_list( $rows );
	if ( ais_can_manage() ) {
		echo '<p><a class="btn btn--soft btn--sm" href="' . esc_url( ais_url( array( 'view' => 'student_edit' ) ) ) . '">' . ais_icon( 'plus' ) . esc_html( ais_t( 'student_new' ) ) . '</a></p>'; // phpcs:ignore
	}
	echo '</section>';
}

function ais_class_tab_news( $c, array $students, array $back ): void {
	echo '<section class="ais-card">';
	ais_news_form( (int) $c->id, $back );
	echo '</section><section class="ais-card"><h2>' . esc_html( ais_t( 'nav_news' ) ) . '</h2>';
	ais_news_list( ais_news( array( (int) $c->id ), 20 ), true, $back );
	echo '</section>';
}

function ais_news_form( int $class_id, array $back ): void {
	ais_form( 'news_save', $back );
	echo '<input type="hidden" name="class_id" value="' . (int) $class_id . '">';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'news_title' ) ) . '</span><input name="ais_title" required maxlength="190"></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'news_body' ) ) . '</span><textarea name="body" rows="4"></textarea></label>';
	echo '<label class="ais-check"><input type="checkbox" name="mail" value="1"> ' . esc_html( ais_t( 'news_mail' ) ) . '</label>';
	echo '<div class="ais-actions"><button class="btn btn--petrol">' . esc_html( ais_t( 'news_send' ) ) . '</button></div></form>';
}

function ais_news_list( array $rows, bool $can_delete, array $back = array() ): void {
	if ( ! $rows ) {
		echo '<p class="ais-muted">' . esc_html( ais_t( 'none' ) ) . '</p>';
		return;
	}
	echo '<ul class="ais-entries">';
	foreach ( $rows as $n ) {
		echo '<li class="ais-entry"><span class="ais-entry__top"><strong dir="auto">' . ais_icon( 'bell' ) . esc_html( $n->title ) . '</strong><span class="ais-muted">' . esc_html( ais_date( substr( $n->created, 0, 10 ) ) . ' · ' . ( $n->class_name ? $n->class_name : ais_t( 'news_all' ) ) ) . '</span></span>'; // phpcs:ignore
		if ( $n->body ) {
			echo '<span class="ais-entry__text" dir="auto">' . nl2br( esc_html( $n->body ) ) . '</span>';
		}
		if ( $can_delete && $back ) {
			ais_form( 'news_delete', $back, 'ais-inline ais-entry__del' );
			echo '<input type="hidden" name="id" value="' . (int) $n->id . '"><button class="ais-link ais-link--danger" data-confirm>' . esc_html( ais_t( 'delete' ) ) . '</button></form>';
		}
		echo '</li>';
	}
	echo '</ul>';
}

/* ---------- Schüler ---------- */

function ais_view_students(): void {
	if ( ! ais_can_manage() ) {
		echo '<p>' . esc_html( ais_t( 'forbidden' ) ) . '</p>';
		return;
	}
	$q   = ais_get( 'q' );
	$cid = absint( ais_get( 'class' ) );
	echo '<div class="ais-titlebar"><h2 class="ais-h2">' . esc_html( ais_t( 'nav_students' ) ) . '</h2><a class="btn btn--petrol btn--sm" href="' . esc_url( ais_url( array( 'view' => 'student_edit' ) ) ) . '">' . ais_icon( 'plus' ) . esc_html( ais_t( 'student_new' ) ) . '</a></div>'; // phpcs:ignore
	echo '<form class="ais-filter" method="get" action="' . esc_url( ais_url() ) . '">';
	if ( ! function_exists( 'ai_lang' ) && 'de' !== ais_lang() ) {
		echo '<input type="hidden" name="lang" value="' . esc_attr( ais_lang() ) . '">';
	}
	echo '<input type="hidden" name="view" value="students"><input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr( ais_t( 'search' ) ) . '" aria-label="' . esc_attr( ais_t( 'search' ) ) . '">';
	echo '<select name="class" data-autosubmit aria-label="' . esc_attr( ais_t( 'class' ) ) . '"><option value="0">' . esc_html( ais_t( 'all_classes' ) ) . '</option>';
	foreach ( ais_classes() as $c ) {
		echo '<option value="' . (int) $c->id . '"' . selected( $cid, (int) $c->id, false ) . '>' . esc_html( $c->name ) . '</option>';
	}
	echo '</select><button class="btn btn--soft btn--sm">' . esc_html( ais_t( 'search' ) ) . '</button></form>';
	$list = ais_students( $cid, $q );
	echo '<section class="ais-card">';
	if ( ! $list ) {
		echo '<p class="ais-muted">' . esc_html( ais_t( 'none' ) ) . '</p></section>';
		return;
	}
	$names = array();
	foreach ( ais_classes() as $c ) {
		$names[ (int) $c->id ] = $c->name;
	}
	echo '<table class="ais-table"><thead><tr><th>' . esc_html( ais_t( 'name' ) ) . '</th><th>' . esc_html( ais_t( 'classes_of' ) ) . '</th><th>' . esc_html( ais_t( 'progress' ) ) . '</th><th>' . esc_html( ais_t( 'attendance_rate' ) ) . '</th></tr></thead><tbody>';
	foreach ( $list as $s ) {
		$p  = ais_progress( (int) $s->id );
		$cl = array_map(
			static function ( $id ) use ( $names ) {
				return $names[ $id ] ?? '';
			},
			ais_student_class_ids( (int) $s->id )
		);
		echo '<tr><td data-label="' . esc_attr( ais_t( 'name' ) ) . '"><a href="' . esc_url( ais_url( array( 'view' => 'student', 'id' => (string) $s->id ) ) ) . '"><strong>' . esc_html( ais_student_name( $s ) ) . '</strong></a></td>';
		echo '<td data-label="' . esc_attr( ais_t( 'classes_of' ) ) . '">' . esc_html( implode( ', ', array_filter( $cl ) ) ) . '</td>';
		echo '<td data-label="' . esc_attr( ais_t( 'progress' ) ) . '"><span class="ais-bar-mini" style="--w:' . esc_attr( (string) max( 1, round( $p['pct'] * 100, 1 ) ) ) . '%"><i></i></span> <small>' . esc_html( ais_num( $p['ayat'] ) ) . '</small></td>';
		echo '<td data-label="' . esc_attr( ais_t( 'attendance_rate' ) ) . '">' . esc_html( ais_pct( ais_attendance_rate( array( 'student_id' => (int) $s->id ) ) ) ) . '</td></tr>';
	}
	echo '</tbody></table></section>';
}

function ais_view_student_edit( int $id ): void {
	if ( ! ais_can_manage() ) {
		echo '<p>' . esc_html( ais_t( 'forbidden' ) ) . '</p>';
		return;
	}
	$s    = $id ? ais_student( $id ) : null;
	$mine = $s ? ais_student_class_ids( $id ) : array();
	echo '<section class="ais-card ais-narrow"><h2>' . esc_html( $s ? ais_t( 'student_edit' ) : ais_t( 'student_new' ) ) . '</h2>';
	ais_form( 'student_save', array( 'view' => 'student_edit', 'id' => (string) $id ), 'ais-form ais-form--grid' );
	echo '<input type="hidden" name="id" value="' . (int) $id . '">';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'first' ) ) . '</span><input name="first_name" required maxlength="80" value="' . esc_attr( $s->first_name ?? '' ) . '"></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'last' ) ) . '</span><input name="last_name" maxlength="80" value="' . esc_attr( $s->last_name ?? '' ) . '"></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'birth' ) ) . ' <em>(' . esc_html( ais_t( 'optional' ) ) . ')</em></span><input type="date" name="birth" value="' . esc_attr( $s->birth ?? '' ) . '"></label>';
	echo '<label class="ais-check ais-field"><input type="checkbox" name="honor_optout" value="1"' . checked( ! empty( $s->honor_optout ), true, false ) . '> ' . esc_html( ais_t( 'honor_optout' ) ) . '</label>';
	echo '<p class="ais-muted ais-span2" style="margin:0">' . esc_html( ais_t( 'birth_hint' ) ) . '</p>';
	echo '<fieldset class="ais-field ais-span2"><legend>' . esc_html( ais_t( 'classes_of' ) ) . '</legend><span class="ais-checks">';
	foreach ( ais_classes() as $c ) {
		echo '<label class="ais-check"><input type="checkbox" name="classes[]" value="' . (int) $c->id . '"' . checked( in_array( (int) $c->id, $mine, true ), true, false ) . '> ' . esc_html( $c->name ) . '</label>';
	}
	echo '</span></fieldset>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'parent_name' ) ) . '</span><input name="parent_name" maxlength="80"></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'parent_email' ) ) . '</span><input type="email" name="parent_email" dir="ltr"></label>';
	echo '<p class="ais-muted ais-span2">' . esc_html( ais_t( 'parent_email_hint' ) ) . '</p>';
	echo '<label class="ais-field ais-span2"><span>' . esc_html( ais_t( 'link_student_user' ) ) . ' <em>(' . esc_html( ais_t( 'optional' ) ) . ')</em></span><input type="email" name="student_email" dir="ltr"></label>';
	echo '<div class="ais-actions ais-span2"><button class="btn btn--petrol">' . esc_html( ais_t( 'save' ) ) . '</button><a class="btn btn--soft" href="' . esc_url( ais_url( $s ? array( 'view' => 'student', 'id' => (string) $id ) : array( 'view' => 'students' ) ) ) . '">' . esc_html( ais_t( 'cancel' ) ) . '</a></div></form>';
	if ( $s ) {
		$g = ais_student_guardian_ids( $id );
		if ( $g ) {
			echo '<hr class="ais-sep"><h3>' . esc_html( ais_t( 'parents' ) ) . '</h3><ul class="ais-simple">';
			foreach ( $g as $gid ) {
				$u = get_user_by( 'id', $gid );
				if ( ! $u ) {
					continue;
				}
				$phone = (string) get_user_meta( $gid, 'ais_phone', true );
				echo '<li><span>' . esc_html( $u->display_name ) . ' <small class="ais-muted" dir="ltr">' . esc_html( $u->user_email . ( $phone ? ' · ' . $phone : '' ) ) . '</small></span>';
				ais_form( 'guardian_remove', array( 'view' => 'student_edit', 'id' => (string) $id ), 'ais-inline' );
				echo '<input type="hidden" name="id" value="' . (int) $id . '"><input type="hidden" name="user_id" value="' . (int) $gid . '"><button class="ais-link ais-link--danger" data-confirm>' . esc_html( ais_t( 'delete' ) ) . '</button></form></li>';
			}
			echo '</ul>';
		}
		echo '<hr class="ais-sep"><h3>' . esc_html( ais_t( 'student_delete_h' ) ) . '</h3>';
		ais_delete_button( 'student_delete', $id, array( 'view' => 'students' ) );
	}
	echo '</section>';
}

function ais_view_student( int $id ): void {
	$s = ais_student( $id );
	if ( ! $s || ! ais_can_view_student( $id ) ) {
		echo '<p>' . esc_html( ais_t( 'forbidden' ) ) . '</p>';
		return;
	}
	ais_student_profile( $s );
}

function ais_student_profile( $s ): void {
	$id   = (int) $s->id;
	$p    = ais_progress( $id );
	$cids = ais_student_class_ids( $id );
	$rate = ais_attendance_rate( array( 'student_id' => $id ), 90 );
	echo '<div class="ais-titlebar"><h2 class="ais-h2">' . esc_html( ais_student_name( $s ) ) . '</h2>';
	if ( ais_can_manage() ) {
		echo '<a class="btn btn--soft btn--sm" href="' . esc_url( ais_url( array( 'view' => 'student_edit', 'id' => (string) $id ) ) ) . '">' . esc_html( ais_t( 'edit' ) ) . '</a>';
	}
	echo '</div>';
	ais_viewas_student_links( $s );
	$names = array();
	foreach ( $cids as $cid ) {
		$c = ais_class( $cid );
		if ( $c ) {
			$names[] = $c->name;
		}
	}
	if ( $names ) {
		echo '<p class="ais-muted ais-sub">' . esc_html( implode( ' · ', $names ) ) . '</p>';
	}

	echo '<div class="ais-grid2 ais-grid2--profile">';
	echo '<section class="ais-card ais-progress"><h2>' . esc_html( ais_t( 'progress' ) ) . '</h2>';
	echo '<div class="ais-progress__head"><span class="ais-ring ais-ring--lg" style="--p:' . esc_attr( (string) round( $p['pct'] * 100, 1 ) ) . '"><b>' . esc_html( 'de' !== ais_lang() ? round( $p['pct'] * 100, 1 ) . '%' : number_format( $p['pct'] * 100, 1, ',', '' ) . ' %' ) . '</b></span>';
	echo '<dl class="ais-stats"><div><dt>' . esc_html( ais_t( 'memorized_label' ) ) . '</dt><dd>' . esc_html( ais_t( 'memorized', ais_num( $p['ayat'] ), ais_num( ais_total_ayat() ) ) ) . '</dd></div>';
	echo '<div><dt>' . esc_html( ais_t( 'surahs_done' ) ) . '</dt><dd>' . esc_html( ais_num( $p['surahs'] ) ) . ' / 114</dd></div>';
	echo '<div><dt>' . esc_html( ais_t( 'attendance_rate' ) ) . '</dt><dd>' . esc_html( ais_pct( $rate ) ) . '</dd></div></dl></div>';
	echo '<h3>' . esc_html( ais_t( 'juz_grid' ) ) . '</h3><ol class="ais-juz">';
	for ( $j = 1; $j <= 30; $j++ ) {
		$v = $p['juz'][ $j ];
		echo '<li style="--f:' . esc_attr( (string) round( $v * 100 ) ) . '%" class="' . ( $v >= 0.999 ? 'is-done' : ( $v > 0 ? 'is-part' : '' ) ) . '" title="' . esc_attr( ais_t( 'juz', $j ) . ': ' . round( $v * 100 ) . ' %' ) . '"><span>' . (int) $j . '</span></li>';
	}
	echo '</ol></section>';

	ais_points_card( $s );
	ais_student_tasks_card( $s );
	echo '</div>';

	echo '<div class="ais-grid2">';
	echo '<section class="ais-card"><h2>' . esc_html( ais_t( 'last_entries' ) ) . '</h2>';
	ais_hifz_table( ais_hifz_entries( $id, 8 ), false );
	echo '</section>';
	echo '<section class="ais-card"><h2>' . esc_html( ais_t( 'attendance_hist' ) ) . '</h2>';
	$hist = ais_attendance_history( $id );
	if ( $hist ) {
		echo '<ul class="ais-dots">';
		foreach ( $hist as $h ) {
			echo '<li class="ais-dot ais-dot--' . esc_attr( $h->status ) . '"><span>' . esc_html( ais_date( $h->day ) ) . '</span><b>' . esc_html( ais_status_label( $h->status ) ) . '</b><small>' . esc_html( (string) $h->name ) . '</small></li>';
		}
		echo '</ul>';
	} else {
		echo '<p class="ais-muted">' . esc_html( ais_t( 'none' ) ) . '</p>';
	}
	echo '</section></div>';
	echo '<section class="ais-card"><h2>' . esc_html( ais_t( 'lessons_recent' ) ) . '</h2>';
	ais_lesson_list( ais_lessons( $cids, 5 ), true );
	echo '</section>';

	// Abwesenheit melden (Eltern oder Schüler selbst).
	$uid = get_current_user_id();
	$own = ais_student_of_user( $uid );
	if ( in_array( $uid, ais_student_guardian_ids( $id ), true ) || ( $own && (int) $own->id === $id ) ) {
		echo '<section class="ais-card ais-narrow"><h2>' . esc_html( ais_t( 'abs_report' ) ) . '</h2>';
		ais_form( 'absence_save', array( 'view' => 'student', 'id' => (string) $id ), 'ais-form ais-form--grid' );
		echo '<input type="hidden" name="student_id" value="' . (int) $id . '">';
		echo '<label class="ais-field"><span>' . esc_html( ais_t( 'abs_from' ) ) . '</span><input type="date" name="day_from" required value="' . esc_attr( ais_today() ) . '"></label>';
		echo '<label class="ais-field"><span>' . esc_html( ais_t( 'abs_to' ) ) . '</span><input type="date" name="day_to" required value="' . esc_attr( ais_today() ) . '"></label>';
		echo '<label class="ais-field ais-span2"><span>' . esc_html( ais_t( 'abs_reason' ) ) . '</span><input name="reason" maxlength="255"></label>';
		echo '<div class="ais-actions ais-span2"><button class="btn btn--petrol">' . esc_html( ais_t( 'abs_send' ) ) . '</button></div></form></section>';
	}
}

/* ---------- Abwesenheiten ---------- */

function ais_view_absences(): void {
	if ( ! ais_can_teach() ) {
		echo '<p>' . esc_html( ais_t( 'forbidden' ) ) . '</p>';
		return;
	}
	$ids = array();
	if ( ! ais_can_manage() ) {
		foreach ( ais_my_classes() as $c ) {
			$ids = array_merge( $ids, wp_list_pluck( ais_students( (int) $c->id ), 'id' ) );
		}
		if ( ! $ids ) {
			$ids = array( 0 );
		}
	}
	echo '<h2 class="ais-h2">' . esc_html( ais_t( 'nav_absences' ) ) . '</h2><section class="ais-card">';
	ais_absence_table( ais_absences( '', $ids ), true );
	echo '</section>';
}

function ais_absence_table( array $rows, bool $actions ): void {
	if ( ! $rows ) {
		echo '<p class="ais-muted">' . esc_html( ais_t( 'none' ) ) . '</p>';
		return;
	}
	echo '<ul class="ais-entries">';
	foreach ( $rows as $a ) {
		echo '<li class="ais-entry"><span class="ais-entry__top"><a href="' . esc_url( ais_url( array( 'view' => 'student', 'id' => (string) $a->student_id ) ) ) . '"><strong>' . esc_html( trim( $a->first_name . ' ' . $a->last_name ) ) . '</strong></a>';
		echo '<span class="ais-tag ais-tag--' . ( 'open' === $a->status ? 'note' : 'review' ) . '">' . esc_html( 'open' === $a->status ? ais_t( 'abs_status_open' ) : ais_t( 'abs_status_done' ) ) . '</span></span>';
		echo '<span>' . esc_html( ais_date( $a->day_from ) . ( $a->day_to !== $a->day_from ? ' – ' . ais_date( $a->day_to ) : '' ) ) . ( $a->reason ? ' · ' . esc_html( $a->reason ) : '' ) . '</span>';
		if ( $actions && 'open' === $a->status ) {
			ais_form( 'absence_done', array( 'view' => 'absences' ), 'ais-inline ais-entry__del' );
			echo '<input type="hidden" name="id" value="' . (int) $a->id . '"><button class="ais-link">' . ais_icon( 'check' ) . esc_html( ais_t( 'abs_done' ) ) . '</button></form>'; // phpcs:ignore
		}
		echo '</li>';
	}
	echo '</ul>';
}

/* ---------- Mitteilungen (Leitung) ---------- */

function ais_view_news(): void {
	if ( ! ais_can_manage() ) {
		echo '<p>' . esc_html( ais_t( 'forbidden' ) ) . '</p>';
		return;
	}
	$back = array( 'view' => 'news' );
	echo '<h2 class="ais-h2">' . esc_html( ais_t( 'nav_news' ) ) . '</h2><div class="ais-grid2"><section class="ais-card"><h2>' . esc_html( ais_t( 'news_all' ) ) . '</h2>';
	ais_news_form( 0, $back );
	echo '</section><section class="ais-card"><h2>' . esc_html( ais_t( 'news_recent' ) ) . '</h2>';
	ais_news_list( ais_news( null, 30 ), true, $back );
	echo '</section></div>';
}

/* ---------- Zugänge (Leitung) ---------- */

function ais_view_users(): void {
	if ( ! ais_can_manage() ) {
		echo '<p>' . esc_html( ais_t( 'forbidden' ) ) . '</p>';
		return;
	}
	echo '<h2 class="ais-h2">' . esc_html( ais_t( 'nav_users' ) ) . '</h2>';
	ais_invite_link_box();
	echo '<div class="ais-grid2"><section class="ais-card"><h2>' . esc_html( ais_t( 'user_new' ) ) . '</h2>';
	ais_form( 'user_save', array( 'view' => 'users' ) );
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'name' ) ) . '</span><input name="ais_name" required maxlength="80"></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'email' ) ) . '</span><input type="email" name="email" required dir="ltr"></label>';
	echo '<label class="ais-field"><span>' . esc_html( ais_t( 'role' ) ) . '</span><select name="role">';
	$pre = ais_get( 'role', 'ais_lehrer' );
	foreach ( array( 'ais_lehrer', 'ais_leiter', 'ais_eltern', 'ais_schueler' ) as $r ) {
		echo '<option value="' . esc_attr( $r ) . '"' . selected( $pre, $r, false ) . '>' . esc_html( ais_t( 'role_' . $r ) ) . '</option>';
	}
	echo '</select></label><p class="ais-muted">' . esc_html( ais_t( 'user_new_hint' ) ) . '</p>';
	echo '<div class="ais-actions"><button class="btn btn--petrol">' . esc_html( ais_t( 'save' ) ) . '</button></div></form></section>';
	echo '<section class="ais-card"><h2>' . esc_html( ais_t( 'users_list' ) ) . '</h2><ul class="ais-simple">';
	foreach ( ais_users( ais_roles() ) as $u ) {
		echo '<li id="u' . (int) $u->ID . '"><span><strong>' . esc_html( $u->display_name ) . '</strong> <small class="ais-muted">' . esc_html( ais_user_role_label( $u ) ) . '</small><br><small class="ais-muted" dir="ltr">' . esc_html( $u->user_email ) . '</small><br><small class="ais-status">' . ais_invite_status( $u ) . '</small></span><span class="ais-inline-actions">'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ! user_can( $u, 'manage_options' ) || $u->ID === get_current_user_id() ) {
			echo '<a class="ais-link" href="' . esc_url( ais_url( array( 'view' => 'user_edit', 'id' => (string) $u->ID ) ) ) . '">' . esc_html( ais_t( 'edit' ) ) . '</a>';
		}
		ais_form( 'user_invite', array( 'view' => 'users' ), 'ais-inline' );
		echo '<input type="hidden" name="user_id" value="' . (int) $u->ID . '"><button class="ais-link">' . esc_html( ais_t( 'invite_again' ) ) . '</button></form>';
		echo ais_viewas_link( $u ); // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ais_can_link_user( $u ) ) {
			ais_form( 'user_link', array( 'view' => 'users' ), 'ais-inline' );
			echo '<input type="hidden" name="user_id" value="' . (int) $u->ID . '"><button class="ais-link">' . esc_html( ais_t( 'link_copy_btn' ) ) . '</button></form>';
		}
		if ( $u->ID !== get_current_user_id() ) {
			ais_form( 'user_remove', array( 'view' => 'users' ), 'ais-inline' );
			echo '<input type="hidden" name="user_id" value="' . (int) $u->ID . '"><button class="ais-link ais-link--danger" data-confirm>' . esc_html( ais_t( 'remove_role' ) ) . '</button></form>';
		}
		echo '</span></li>';
	}
	echo '</ul></section></div>';
}
