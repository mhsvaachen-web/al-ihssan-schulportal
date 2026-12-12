<?php
/**
 * Eigene Einladungsmail (ersetzt die englische WordPress-Standardmail „Login Details“).
 * Zweisprachig: zuerst die Sprache, in der die Schulleitung gerade arbeitet, darunter die andere.
 * Aus der englischen Oberfläche: Englisch, Deutsch und Arabisch.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const AIS_MAIL_FROM_NAME = 'Moschee Al-Ihssan Aachen';
const AIS_MAIL_REPLY_TO  = 'info@al-ihssan.de';

/** Portal-Adresse in einer bestimmten Sprache. */
function ais_portal_url_lang( string $lang ): string {
	$id  = (int) get_option( 'ais_page_id' );
	$url = $id ? get_permalink( $id ) : home_url( '/' . AIS_SLUG . '/' );
	if ( in_array( $lang, array( 'ar', 'en' ), true ) ) {
		$url = function_exists( 'ai_url_for_lang' ) ? ai_url_for_lang( $url, $lang ) : add_query_arg( 'lang', $lang, $url );
	}
	return $url;
}

/** Wichtigste Portal-Rolle eines Kontos (für die Einladung). */
function ais_main_role( WP_User $u ): string {
	foreach ( array( 'ais_leiter', 'ais_lehrer', 'ais_eltern', 'ais_schueler' ) as $r ) {
		if ( in_array( $r, (array) $u->roles, true ) ) {
			return $r;
		}
	}
	return user_can( $u, 'ais_manage' ) ? 'ais_leiter' : 'ais_eltern';
}

function ais_mail_texts(): array {
	return array(
		'de' => array(
			'subject' => 'Dein Zugang zum Schulportal der Schule Ikrae',
			'hello'   => 'Willkommen im Schulportal, %s!',
			'intro'   => 'Die Schule Ikrae der Moschee Al-Ihssan Aachen hat für Dich einen Zugang zum Schulportal angelegt.',
			'role'    => 'Deine Rolle',
			'roles'   => array(
				'ais_leiter'   => 'Du verwaltest Klassen, Schüler, Lehrkräfte und Mitteilungen.',
				'ais_lehrer'   => 'Du trägst für Deine Klassen Anwesenheit, Hifz-Fortschritt und Unterricht ein.',
				'ais_eltern'   => 'Du siehst Fortschritt, Anwesenheit und Hausaufgaben Deiner Kinder und kannst Abwesenheiten online melden.',
				'ais_schueler' => 'Du siehst Deinen Hifz-Fortschritt, Deine Anwesenheit und die Hausaufgaben.',
			),
			'step1'   => 'Schritt 1: Lege jetzt Dein Passwort fest.',
			'button'  => 'Passwort festlegen',
			'step2'   => 'Schritt 2: Melde Dich danach im Schulportal an, mit Deiner E-Mail-Adresse und dem neuen Passwort:',
			'portal'  => 'Zum Schulportal',
			'expiry'  => 'Der Link zum Passwort gilt 24 Stunden. Ist er abgelaufen, klicke im Schulportal auf „Passwort vergessen?“.',
			'ignore'  => 'Du hast diese E-Mail nicht erwartet? Dann kannst Du sie einfach ignorieren.',
			'fallback'=> 'Falls der Knopf nicht funktioniert, kopiere diese Adresse in den Browser:',
		),
		'en' => array(
			'subject' => 'Your access to the Ikrae School portal',
			'hello'   => 'Welcome to the school portal, %s!',
			'intro'   => 'Ikrae School at Al-Ihssan Mosque Aachen has created an account for you in the school portal.',
			'role'    => 'Your role',
			'roles'   => array(
				'ais_leiter'   => 'You manage classes, students, teachers and announcements.',
				'ais_lehrer'   => 'You record attendance, Hifz progress and lessons for your classes.',
				'ais_eltern'   => 'You can follow your children’s progress, attendance and homework, and report absences online.',
				'ais_schueler' => 'You can see your Hifz progress, your attendance and your homework.',
			),
			'step1'   => 'Step 1: Set your password now.',
			'button'  => 'Set password',
			'step2'   => 'Step 2: Then sign in to the school portal with your email address and your new password:',
			'portal'  => 'Go to the school portal',
			'expiry'  => 'The password link is valid for 24 hours. If it has expired, click “Forgot your password?” in the school portal.',
			'ignore'  => 'Weren’t expecting this email? Then you can simply ignore it.',
			'fallback'=> 'If the button doesn’t work, copy this address into your browser:',
		),
		'ar' => array(
			'subject' => 'حسابكم في بوابة مدرسة اقرأ',
			'hello'   => 'أهلًا بكم في بوابة المدرسة، %s',
			'intro'   => 'أنشأت مدرسة اقرأ بمسجد الإحسان في آخن حسابًا لكم في بوابة المدرسة.',
			'role'    => 'دوركم',
			'roles'   => array(
				'ais_leiter'   => 'تديرون الفصول والطلاب والمعلمين والإعلانات.',
				'ais_lehrer'   => 'تسجّلون لفصولكم الحضور وتقدّم الحفظ وسجلّ الدروس.',
				'ais_eltern'   => 'تتابعون تقدّم أبنائكم وحضورهم وواجباتهم، ويمكنكم الإبلاغ عن الغياب عبر البوابة.',
				'ais_schueler' => 'تتابعون تقدّمكم في الحفظ وحضوركم وواجباتكم.',
			),
			'step1'   => 'الخطوة الأولى: عيّنوا كلمة المرور الآن.',
			'button'  => 'تعيين كلمة المرور',
			'step2'   => 'الخطوة الثانية: سجّلوا الدخول بعد ذلك إلى بوابة المدرسة ببريدكم الإلكتروني وكلمة المرور الجديدة:',
			'portal'  => 'الدخول إلى بوابة المدرسة',
			'expiry'  => 'رابط تعيين كلمة المرور صالح لمدة 24 ساعة. إن انتهت صلاحيته، اضغطوا في بوابة المدرسة على «نسيت كلمة المرور؟».',
			'ignore'  => 'إن لم تكونوا تتوقعون هذه الرسالة، فيمكنكم تجاهلها.',
			'fallback'=> 'إن لم يعمل الزر، انسخوا هذا الرابط في المتصفح:',
		),
	);
}

function ais_role_label_lang( string $role, string $lang ): string {
	if ( 'en' === $lang ) {
		return ais_strings_en()[ 'role_' . $role ] ?? $role;
	}
	return ais_strings()[ 'role_' . $role ][ 'ar' === $lang ? 1 : 0 ] ?? $role;
}

/** HTML-Block einer Sprache. */
function ais_mail_block( string $lang, string $name, string $role, string $set_url ): string {
	$t      = ais_mail_texts()[ $lang ];
	$s      = ais_strings();
	$rlabel = ais_role_label_lang( $role, $lang );
	$dir    = 'ar' === $lang ? 'rtl' : 'ltr';
	$align  = 'ar' === $lang ? 'right' : 'left';
	$font   = 'ar' === $lang ? "'Noto Sans Arabic',Tahoma,Arial,sans-serif" : "Inter,'Segoe UI',Arial,sans-serif";
	$portal = ais_portal_url_lang( $lang );
	$p      = 'margin:0 0 14px;font-size:16px;line-height:1.6;color:#2a3646;';
	ob_start();
	?>
	<div dir="<?php echo esc_attr( $dir ); ?>" lang="<?php echo esc_attr( $lang ); ?>" style="text-align:<?php echo esc_attr( $align ); ?>;font-family:<?php echo esc_attr( $font ); ?>;">
		<h1 style="margin:0 0 14px;font-size:22px;line-height:1.3;color:#16355a;"><?php echo esc_html( sprintf( $t['hello'], $name ) ); ?></h1>
		<p style="<?php echo esc_attr( $p ); ?>"><?php echo esc_html( $t['intro'] ); ?></p>
		<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="margin:0 0 18px;background:#f5f0e6;border-radius:12px;"><tr><td style="padding:14px 16px;text-align:<?php echo esc_attr( $align ); ?>;">
			<p style="margin:0 0 4px;font-size:13px;color:#7a5c26;font-weight:bold;"><?php echo esc_html( $t['role'] ); ?></p>
			<p style="margin:0 0 6px;font-size:18px;font-weight:bold;color:#16355a;"><?php echo esc_html( $rlabel ); ?></p>
			<p style="margin:0;font-size:15px;line-height:1.5;color:#2a3646;"><?php echo esc_html( $t['roles'][ $role ] ?? '' ); ?></p>
		</td></tr></table>
		<p style="<?php echo esc_attr( $p ); ?>font-weight:bold;"><?php echo esc_html( $t['step1'] ); ?></p>
		<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 20px;<?php echo 'ar' === $lang ? 'margin-left:auto;' : ''; ?>"><tr><td style="border-radius:999px;background:#16355a;">
			<a href="<?php echo esc_url( $set_url ); ?>" style="display:inline-block;padding:14px 30px;font-size:16px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:999px;"><?php echo esc_html( $t['button'] ); ?></a>
		</td></tr></table>
		<p style="<?php echo esc_attr( $p ); ?>"><?php echo esc_html( $t['step2'] ); ?><br><a href="<?php echo esc_url( $portal ); ?>" style="color:#16355a;font-weight:bold;"><?php echo esc_html( $t['portal'] ); ?></a></p>
		<p style="margin:0 0 10px;font-size:13px;line-height:1.5;color:#475366;"><?php echo esc_html( $t['expiry'] ); ?></p>
		<p style="margin:0 0 10px;font-size:13px;line-height:1.5;color:#475366;"><?php echo esc_html( $t['ignore'] ); ?></p>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Einladung senden: neuer Link zum Passwort-Festlegen (alte Links werden damit ungültig).
 */
function ais_send_invite( int $uid ): bool {
	$u = get_user_by( 'id', $uid );
	if ( ! $u || ! $u->user_email ) {
		return false;
	}
	$key = get_password_reset_key( $u );
	if ( is_wp_error( $key ) ) {
		return false;
	}
	$set_url = network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( $key ) . '&login=' . rawurlencode( $u->user_login ), 'login' );
	$role    = ais_main_role( $u );
	$name    = $u->display_name ? $u->display_name : $u->first_name;
	$first   = ais_lang();
	$langs   = 'en' === $first ? array( 'en', 'de', 'ar' ) : ( 'ar' === $first ? array( 'ar', 'de' ) : array( 'de', 'ar' ) );
	$texts   = ais_mail_texts();
	$subject = $texts[ $langs[0] ]['subject'] . ' · ' . $texts[ $langs[1] ]['subject'];

	$html  = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $subject ) . '</title></head>';
	$html .= '<body style="margin:0;padding:0;background:#fafaf7;">';
	$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fafaf7;"><tr><td align="center" style="padding:24px 12px;">';
	$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border:1px solid #dce2ea;border-radius:16px;overflow:hidden;">';
	$html .= '<tr><td style="background:#16355a;padding:22px 28px;border-bottom:4px solid #d4af37;font-family:Inter,Arial,sans-serif;">';
	$html .= '<p style="margin:0;font-size:13px;letter-spacing:.04em;color:#d4af37;font-weight:bold;">SCHULE IKRAE · مدرسة اقرأ</p>';
	$html .= '<p style="margin:4px 0 0;font-size:20px;font-weight:bold;color:#ffffff;">Moschee Al-Ihssan Aachen <span style="font-family:Tahoma,Arial,sans-serif;">· مسجد الإحسان</span></p></td></tr>';
	foreach ( $langs as $i => $l ) {
		if ( $i ) {
			$html .= '<tr><td style="padding:0 28px;"><hr style="border:0;border-top:1px solid #dce2ea;margin:0;"></td></tr>';
		}
		$html .= '<tr><td style="padding:28px;">' . ais_mail_block( $l, $name, $role, $set_url ) . '</td></tr>';
	}
	$html .= '<tr><td style="padding:0 28px 22px;font-family:Arial,sans-serif;font-size:12px;line-height:1.5;color:#475366;"><p style="margin:0 0 6px;">' . esc_html( $texts[ 'ar' === $langs[0] ? 'de' : $langs[0] ]['fallback'] ) . ( in_array( 'ar', $langs, true ) ? '<br><span dir="rtl" style="font-family:Tahoma,Arial,sans-serif;">' . esc_html( $texts['ar']['fallback'] ) . '</span>' : '' ) . '<br><span style="word-break:break-all;color:#16355a;">' . esc_html( $set_url ) . '</span></p></td></tr>';
	$html .= '<tr><td style="background:#f5f0e6;padding:16px 28px;font-family:Arial,sans-serif;font-size:12px;line-height:1.6;color:#475366;text-align:center;">Moschee Al-Ihssan Aachen · MHSV Aachen e.V. · Grüner Weg 11a, 52070 Aachen · <a href="mailto:' . esc_attr( AIS_MAIL_REPLY_TO ) . '" style="color:#16355a;">' . esc_html( AIS_MAIL_REPLY_TO ) . '</a></td></tr>';
	$html .= '</table></td></tr></table></body></html>';

	// Nur-Text-Fassung für einfache Mailprogramme.
	$plain = '';
	foreach ( $langs as $l ) {
		$t      = $texts[ $l ];
		$plain .= sprintf( $t['hello'], $name ) . "\n\n" . $t['intro'] . "\n" . $t['role'] . ': ' . ais_role_label_lang( $role, $l ) . "\n" . ( $t['roles'][ $role ] ?? '' ) . "\n\n" . $t['step1'] . "\n" . $set_url . "\n\n" . $t['step2'] . "\n" . ais_portal_url_lang( $l ) . "\n\n" . $t['expiry'] . "\n\n— — —\n\n";
	}
	$plain .= 'Moschee Al-Ihssan Aachen · MHSV Aachen e.V. · ' . AIS_MAIL_REPLY_TO;

	$from_name = static function () {
		return AIS_MAIL_FROM_NAME;
	};
	$alt = static function ( $phpmailer ) use ( $plain ) {
		$phpmailer->AltBody = $plain;
	};
	add_filter( 'wp_mail_from_name', $from_name, 99 );
	add_action( 'phpmailer_init', $alt );
	ais_mail_error( '' );
	$ok = wp_mail(
		$u->user_email,
		$subject,
		$html,
		array( 'Content-Type: text/html; charset=UTF-8', 'Reply-To: ' . AIS_MAIL_FROM_NAME . ' <' . AIS_MAIL_REPLY_TO . '>' )
	);
	remove_filter( 'wp_mail_from_name', $from_name, 99 );
	remove_action( 'phpmailer_init', $alt );
	update_user_meta( $uid, 'ais_invite_last', time() );
	update_user_meta( $uid, 'ais_invite_ok', $ok ? '1' : '0' );
	update_user_meta( $uid, 'ais_invite_err', $ok ? '' : ( ais_mail_error() ? ais_mail_error() : 'wp_mail() = false' ) );
	return (bool) $ok;
}
