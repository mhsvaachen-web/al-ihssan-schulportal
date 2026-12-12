<?php
/**
 * Formular-Aktionen des Portals. Jede Aktion prüft Nonce und Berechtigung.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ais_post( string $k, string $default = '' ): string {
	return isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : $default; // phpcs:ignore WordPress.Security.NonceVerification
}

function ais_post_int( string $k ): int {
	return isset( $_POST[ $k ] ) ? absint( $_POST[ $k ] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
}

function ais_post_date( string $k ): string {
	$d = ais_post( $k );
	return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : ais_today();
}

function ais_back( string $msg, array $args = array() ): void {
	if ( '' !== $msg ) {
		$args['msg'] = $msg;
	}
	wp_safe_redirect( ais_url( $args ) );
	exit;
}

/** Zwei Sprachen in einer E-Mail (Eltern lesen teils Deutsch, teils Arabisch). */
function ais_mail_both( string $key, array $args ): string {
	$s  = ais_strings()[ $key ];
	return vsprintf( $s[0], $args ) . "\n\n— — —\n\n" . vsprintf( $s[1], $args );
}

function ais_handle_post(): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['ais_action'] ) ) { // phpcs:ignore WordPress.Security
		return;
	}
	$action = sanitize_key( wp_unslash( $_POST['ais_action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification

	if ( 'login' === $action ) {
		if ( ! isset( $_POST['_ais'] ) || ! wp_verify_nonce( sanitize_key( $_POST['_ais'] ), 'ais_login' ) ) {
			ais_back( 'error' );
		}
		$user = wp_signon(
			array(
				'user_login'    => ais_post( 'log' ),
				'user_password' => isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : '', // phpcs:ignore WordPress.Security
				'remember'      => ! empty( $_POST['rememberme'] ),
			),
			is_ssl()
		);
		ais_back( is_wp_error( $user ) ? 'login_failed' : '' );
	}

	if ( ! is_user_logged_in() || ! isset( $_POST['_ais'] ) || ! wp_verify_nonce( sanitize_key( $_POST['_ais'] ), 'ais_' . $action ) ) {
		ais_back( 'error' );
	}
	$uid  = get_current_user_id();
	$view = ais_post( 'back_view' );
	$back = array_filter(
		array(
			'view' => $view,
			'id'   => ais_post_int( 'back_id' ) ? (string) ais_post_int( 'back_id' ) : '',
			'tab'  => ais_post( 'back_tab' ),
			'd'    => ais_post( 'back_d' ),
		)
	);
	global $wpdb;
	$now = current_time( 'mysql' );

	switch ( $action ) {
		case 'class_save':
			if ( ! ais_can_manage() ) {
				ais_back( 'forbidden' );
			}
			$data = array(
				'name'       => ais_post( 'ais_name' ),
				'type'       => in_array( ais_post( 'type' ), array( 'hifz', 'arabic', 'tajwid', 'islam' ), true ) ? ais_post( 'type' ) : 'hifz',
				'teacher_id' => ais_post_int( 'teacher_id' ),
				'schedule'   => ais_post( 'schedule' ),
				'program'    => ais_post( 'program' ),
				'sort_order' => isset( $_POST['sort_order'] ) && '' !== $_POST['sort_order'] ? min( 999, ais_post_int( 'sort_order' ) ) : ais_next_class_order(), // phpcs:ignore WordPress.Security
			);
			if ( '' === $data['name'] ) {
				ais_back( 'error', $back );
			}
			$id = ais_post_int( 'id' );
			if ( $id ) {
				$wpdb->update( ais_table( 'classes' ), $data, array( 'id' => $id ) );
			} else {
				$data['created'] = $now;
				$wpdb->insert( ais_table( 'classes' ), $data );
			}
			ais_back( 'saved', array( 'view' => 'classes' ) );
			break;

		case 'steps_hide':
			update_user_meta( $uid, 'ais_steps_hidden', 1 );
			ais_back( '' );
			break;

		case 'class_move':
			if ( ! ais_can_manage() ) {
				ais_back( 'forbidden' );
			}
			$list = ais_classes();
			$ids  = array_map( 'intval', wp_list_pluck( $list, 'id' ) );
			$pos  = array_search( ais_post_int( 'id' ), $ids, true );
			if ( false !== $pos ) {
				$to = 'up' === ais_post( 'dir' ) ? $pos - 1 : $pos + 1;
				if ( $to >= 0 && $to < count( $ids ) ) {
					list( $ids[ $pos ], $ids[ $to ] ) = array( $ids[ $to ], $ids[ $pos ] );
				}
				// Neu durchnummerieren; „Vorbereitung“ an erster Stelle behält 0.
				foreach ( $ids as $n => $cid ) {
					$wpdb->update( ais_table( 'classes' ), array( 'sort_order' => $n ), array( 'id' => $cid ) );
				}
			}
			ais_back( 'saved', array( 'view' => 'classes' ) );
			break;

		case 'class_delete':
			if ( ! ais_can_manage() ) {
				ais_back( 'forbidden' );
			}
			$id = ais_post_int( 'id' );
			ais_tasks_purge( array( 'class_id' => $id ) );
			foreach ( array( 'classes' => 'id', 'enrollments' => 'class_id', 'attendance' => 'class_id', 'lessons' => 'class_id', 'news' => 'class_id' ) as $t => $col ) {
				$wpdb->delete( ais_table( $t ), array( $col => $id ) );
			}
			ais_back( 'deleted', array( 'view' => 'classes' ) );
			break;

		case 'student_save':
			if ( ! ais_can_manage() ) {
				ais_back( 'forbidden' );
			}
			$first = ais_post( 'first_name' );
			if ( '' === $first ) {
				ais_back( 'error', $back );
			}
			$birth = ais_post( 'birth' );
			$data  = array(
				'first_name'    => $first,
				'last_name'     => ais_post( 'last_name' ),
				'birth'         => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $birth ) ? $birth : null,
				'honor_optout'  => empty( $_POST['honor_optout'] ) ? 0 : 1, // phpcs:ignore WordPress.Security
			);
			$id   = ais_post_int( 'id' );
			if ( $id ) {
				$wpdb->update( ais_table( 'students' ), $data, array( 'id' => $id ) );
			} else {
				$data['created'] = $now;
				$wpdb->insert( ais_table( 'students' ), $data );
				$id = (int) $wpdb->insert_id;
			}
			// Klassen.
			$wpdb->delete( ais_table( 'enrollments' ), array( 'student_id' => $id ) );
			foreach ( (array) ( $_POST['classes'] ?? array() ) as $cid ) { // phpcs:ignore WordPress.Security
				if ( absint( $cid ) ) {
					$wpdb->replace( ais_table( 'enrollments' ), array( 'class_id' => absint( $cid ), 'student_id' => $id ) );
				}
			}
			// Eltern-Zugang.
			if ( ais_post( 'parent_email' ) ) {
				list( $pid ) = ais_ensure_user( ais_post( 'parent_email' ), ais_post( 'parent_name' ), 'ais_eltern' );
				if ( $pid ) {
					$wpdb->replace( ais_table( 'guardians' ), array( 'student_id' => $id, 'user_id' => $pid ) );
				}
			}
			// Eigener Schüler-Zugang.
			if ( ais_post( 'student_email' ) ) {
				list( $suid ) = ais_ensure_user( ais_post( 'student_email' ), trim( $first . ' ' . $data['last_name'] ), 'ais_schueler' );
				if ( $suid ) {
					$wpdb->update( ais_table( 'students' ), array( 'user_id' => $suid ), array( 'id' => $id ) );
				}
			}
			ais_back( 'saved', array( 'view' => 'student', 'id' => (string) $id ) );
			break;

		case 'guardian_remove':
			if ( ! ais_can_manage() ) {
				ais_back( 'forbidden' );
			}
			$wpdb->delete( ais_table( 'guardians' ), array( 'student_id' => ais_post_int( 'id' ), 'user_id' => ais_post_int( 'user_id' ) ) );
			ais_back( 'saved', $back );
			break;

		case 'student_delete':
			if ( ! ais_can_manage() ) {
				ais_back( 'forbidden' );
			}
			$id = ais_post_int( 'id' );
			ais_tasks_purge( array( 'student_id' => $id ) );
			foreach ( array( 'students' => 'id', 'enrollments' => 'student_id', 'guardians' => 'student_id', 'hifz' => 'student_id', 'attendance' => 'student_id', 'absences' => 'student_id', 'points' => 'student_id' ) as $t => $col ) {
				$wpdb->delete( ais_table( $t ), array( $col => $id ) );
			}
			ais_back( 'deleted', array( 'view' => 'students' ) );
			break;

		case 'user_save':
			if ( ! ais_can_manage() ) {
				ais_back( 'forbidden' );
			}
			list( $nid, $is_new ) = ais_ensure_user( ais_post( 'email' ), ais_post( 'ais_name' ), ais_post( 'role' ) );
			if ( $nid && $is_new && '0' === get_user_meta( $nid, 'ais_invite_ok', true ) ) {
				ais_back( 'invite_failed', array( 'view' => 'users' ) );
			}
			ais_back( $nid ? ( $is_new ? 'invite_sent' : 'user_exists' ) : 'error', array( 'view' => 'users' ) );
			break;

		case 'user_invite':
			if ( ! ais_can_manage() ) {
				ais_back( 'forbidden' );
			}
			ais_back( ais_send_invite( ais_post_int( 'user_id' ) ) ? 'invite_sent' : 'invite_failed', array( 'view' => 'users' ) );
			break;

		case 'user_remove':
			if ( ! ais_can_manage() ) {
				ais_back( 'forbidden' );
			}
			$u = get_user_by( 'id', ais_post_int( 'user_id' ) );
			if ( $u && $u->ID !== $uid ) {
				foreach ( ais_roles() as $r ) {
					$u->remove_role( $r );
				}
				if ( ! $u->roles ) {
					$u->set_role( 'subscriber' ); // Konto bleibt bestehen, hat aber keinen Zugriff mehr aufs Portal.
				}
				$wpdb->delete( ais_table( 'guardians' ), array( 'user_id' => $u->ID ) );
			}
			ais_back( 'saved', array( 'view' => 'users' ) );
			break;

		case 'attendance_save':
			$cid = ais_post_int( 'class_id' );
			if ( ! ais_can_access_class( $cid ) ) {
				ais_back( 'forbidden' );
			}
			$day    = ais_post_date( 'ais_day' );
			$before = ais_attendance_day( $cid, $day );
			$class  = ais_class( $cid );
			foreach ( ais_students( $cid ) as $s ) {
				$st = isset( $_POST['st'][ $s->id ] ) ? sanitize_key( wp_unslash( $_POST['st'][ $s->id ] ) ) : ''; // phpcs:ignore WordPress.Security
				if ( ! in_array( $st, array( 'p', 'l', 'a', 'e' ), true ) ) {
					continue;
				}
				$row_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . ais_table( 'attendance' ) . ' WHERE class_id = %d AND student_id = %d AND day = %s', $cid, $s->id, $day ) ); // phpcs:ignore WordPress.DB
				if ( $row_id ) {
					$wpdb->update( ais_table( 'attendance' ), array( 'status' => $st, 'by_user' => $uid ), array( 'id' => $row_id ) );
				} else {
					$wpdb->insert(
						ais_table( 'attendance' ),
						array(
							'class_id'   => $cid,
							'student_id' => $s->id,
							'day'        => $day,
							'status'     => $st,
							'by_user'    => $uid,
						)
					);
				}
				do_action( 'ais_attendance_set', $cid, (int) $s->id, $day, $st );
				// Eltern informieren, wenn neu als „fehlt“ markiert.
				if ( 'a' === $st && 'a' !== ( $before[ (int) $s->id ] ?? '' ) && ! empty( $_POST['notify'] ) ) {
					foreach ( ais_student_guardian_ids( (int) $s->id ) as $gid ) {
						$g = get_user_by( 'id', $gid );
						if ( $g && $g->user_email ) {
							$name = ais_student_name( $s );
							wp_mail(
								$g->user_email,
								sprintf( ais_strings()['mail_absent_subj'][0], $name ) . ' / ' . sprintf( ais_strings()['mail_absent_subj'][1], $name ),
								ais_mail_both( 'mail_absent_body', array( $name, wp_date( 'd.m.Y', strtotime( $day ) ), $class ? $class->name : '', ais_url() ) )
							);
						}
					}
				}
			}
			ais_back( 'saved', $back );
			break;

		case 'hifz_save':
			$cid = ais_post_int( 'class_id' );
			$sid = ais_post_int( 'student_id' );
			if ( ! ais_can_access_class( $cid ) || ! in_array( $cid, ais_student_class_ids( $sid ), true ) ) {
				ais_back( 'forbidden' );
			}
			$surah  = max( 1, min( 114, ais_post_int( 'surah' ) ) );
			$max    = ais_ayah_counts()[ $surah - 1 ];
			$from   = max( 1, min( $max, ais_post_int( 'ayah_from' ) ) );
			$to     = max( $from, min( $max, ais_post_int( 'ayah_to' ) ? ais_post_int( 'ayah_to' ) : $max ) );
			$wpdb->insert(
				ais_table( 'hifz' ),
				array(
					'student_id' => $sid,
					'class_id'   => $cid,
					'teacher_id' => $uid,
					'day'        => ais_post_date( 'ais_day' ),
					'kind'       => 'review' === ais_post( 'kind' ) ? 'review' : 'new',
					'surah'      => $surah,
					'ayah_from'  => $from,
					'ayah_to'    => $to,
					'g_from'     => ais_global_ayah( $surah, $from ),
					'g_to'       => ais_global_ayah( $surah, $to ),
					'grade'      => max( 1, min( 4, ais_post_int( 'grade' ) ) ),
					'note'       => mb_substr( ais_post( 'note' ), 0, 255 ),
					'created'    => $now,
				)
			);
			do_action( 'ais_hifz_saved', (int) $wpdb->insert_id, $sid, $cid );
			update_user_meta( $uid, 'ais_last_hifz_student', $sid );
			ais_back( 'saved', $back );
			break;

		case 'hifz_delete':
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'hifz' ) . ' WHERE id = %d', ais_post_int( 'id' ) ) ); // phpcs:ignore WordPress.DB
			if ( ! $row || ! ais_can_access_class( (int) $row->class_id ) ) {
				ais_back( 'forbidden' );
			}
			$wpdb->delete( ais_table( 'hifz' ), array( 'id' => $row->id ) );
			do_action( 'ais_hifz_deleted', (int) $row->id );
			ais_back( 'deleted', $back );
			break;

		case 'lesson_save':
			$cid = ais_post_int( 'class_id' );
			if ( ! ais_can_access_class( $cid ) ) {
				ais_back( 'forbidden' );
			}
			$topic = isset( $_POST['topic'] ) ? sanitize_textarea_field( wp_unslash( $_POST['topic'] ) ) : ''; // phpcs:ignore WordPress.Security
			if ( '' === $topic ) {
				ais_back( 'error', $back );
			}
			$wpdb->insert(
				ais_table( 'lessons' ),
				array(
					'class_id'   => $cid,
					'teacher_id' => $uid,
					'day'        => ais_post_date( 'ais_day' ),
					'topic'      => $topic,
					'homework'   => isset( $_POST['homework'] ) ? sanitize_textarea_field( wp_unslash( $_POST['homework'] ) ) : '', // phpcs:ignore WordPress.Security
					'created'    => $now,
				)
			);
			do_action( 'ais_lesson_saved', (int) $wpdb->insert_id, $cid );
			ais_back( 'saved', $back );
			break;

		case 'lesson_delete':
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'lessons' ) . ' WHERE id = %d', ais_post_int( 'id' ) ) ); // phpcs:ignore WordPress.DB
			if ( ! $row || ! ais_can_access_class( (int) $row->class_id ) ) {
				ais_back( 'forbidden' );
			}
			$wpdb->delete( ais_table( 'lessons' ), array( 'id' => $row->id ) );
			ais_back( 'deleted', $back );
			break;

		case 'news_save':
			$cid = ais_post_int( 'class_id' );
			if ( $cid ? ! ais_can_access_class( $cid ) : ! ais_can_manage() ) {
				ais_back( 'forbidden' );
			}
			$title = ais_post( 'ais_title' );
			$body  = isset( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : ''; // phpcs:ignore WordPress.Security
			if ( '' === $title ) {
				ais_back( 'error', $back );
			}
			$wpdb->insert( ais_table( 'news' ), array( 'class_id' => $cid, 'author_id' => $uid, 'title' => $title, 'body' => $body, 'created' => $now ) );
			if ( ! empty( $_POST['mail'] ) ) {
				$sids = wp_list_pluck( ais_students( $cid ), 'id' );
				$to   = array();
				foreach ( $sids as $sid ) {
					foreach ( ais_student_guardian_ids( (int) $sid ) as $gid ) {
						$g = get_user_by( 'id', $gid );
						if ( $g && $g->user_email ) {
							$to[ $g->user_email ] = true;
						}
					}
				}
				foreach ( array_keys( $to ) as $addr ) { // Einzeln senden: keine fremden Adressen sichtbar.
					wp_mail( $addr, sprintf( ais_strings()['mail_news_subj'][0], $title ), $body . "\n\n" . ais_url() );
				}
			}
			ais_back( 'saved', $back );
			break;

		case 'news_delete':
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'news' ) . ' WHERE id = %d', ais_post_int( 'id' ) ) ); // phpcs:ignore WordPress.DB
			if ( ! $row || ( $row->class_id ? ! ais_can_access_class( (int) $row->class_id ) : ! ais_can_manage() ) ) {
				ais_back( 'forbidden' );
			}
			$wpdb->delete( ais_table( 'news' ), array( 'id' => $row->id ) );
			ais_back( 'deleted', $back );
			break;

		case 'absence_save':
			$sid = ais_post_int( 'student_id' );
			$own = ais_student_of_user( $uid );
			if ( ! in_array( $uid, ais_student_guardian_ids( $sid ), true ) && ! ( $own && (int) $own->id === $sid ) ) {
				ais_back( 'forbidden' );
			}
			$from = ais_post_date( 'day_from' );
			$to   = max( $from, ais_post_date( 'day_to' ) );
			$wpdb->insert( ais_table( 'absences' ), array( 'student_id' => $sid, 'day_from' => $from, 'day_to' => $to, 'reason' => mb_substr( ais_post( 'reason' ), 0, 255 ), 'by_user' => $uid, 'status' => 'open', 'created' => $now ) );
			// Zuständige Lehrkräfte informieren.
			$s = ais_student( $sid );
			foreach ( ais_student_class_ids( $sid ) as $cid ) {
				$c = ais_class( $cid );
				$t = $c ? get_user_by( 'id', (int) $c->teacher_id ) : null;
				if ( $t && $t->user_email ) {
					wp_mail( $t->user_email, sprintf( ais_strings()['mail_abs_subj'][0], ais_student_name( $s ) ), wp_date( 'd.m.Y', strtotime( $from ) ) . ' – ' . wp_date( 'd.m.Y', strtotime( $to ) ) . "\n" . ais_post( 'reason' ) . "\n\n" . ais_url( array( 'view' => 'absences' ) ) );
				}
			}
			ais_back( 'abs_sent', $back );
			break;

		case 'absence_done':
			if ( ! ais_can_teach() ) {
				ais_back( 'forbidden' );
			}
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ais_table( 'absences' ) . ' WHERE id = %d', ais_post_int( 'id' ) ) ); // phpcs:ignore WordPress.DB
			if ( ! $row || ! ais_can_view_student( (int) $row->student_id ) ) {
				ais_back( 'forbidden' );
			}
			$wpdb->update( ais_table( 'absences' ), array( 'status' => 'done' ), array( 'id' => $row->id ) );
			ais_back( 'saved', array( 'view' => 'absences' ) );
			break;
		default:
			if ( has_action( 'ais_action_' . $action ) ) {
				do_action( 'ais_action_' . $action, $back );
			}
	}
	ais_back( 'error' );
}
