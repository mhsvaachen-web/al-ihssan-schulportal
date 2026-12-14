<?php
/**
 * Sprache und Texte (Deutsch / Arabisch / Englisch). Englisch: includes/i18n-en.php, fehlende Texte fallen auf Deutsch zurück.
 * Die Sprache kommt vom Theme (ai_lang(): /ar/… = Arabisch, /en/… = Englisch), sonst aus ?lang=ar|en.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ais_lang(): string {
	$l = function_exists( 'ai_lang' ) ? ai_lang() : ( isset( $_GET['lang'] ) ? sanitize_key( $_GET['lang'] ) : 'de' ); // phpcs:ignore WordPress.Security.NonceVerification
	return in_array( $l, array( 'ar', 'en' ), true ) ? $l : 'de';
}

function ais_is_en(): bool {
	return 'en' === ais_lang();
}

/** Wählt den Text der aktuellen Sprache; ohne englischen Text gilt Deutsch. */
function ais_pick( string $de, string $ar, string $en = '' ): string {
	$l = ais_lang();
	if ( 'ar' === $l ) {
		return $ar;
	}
	return ( 'en' === $l && '' !== $en ) ? $en : $de;
}

function ais_is_ar(): bool {
	return 'ar' === ais_lang();
}

/** Text in der aktuellen Sprache; %s/%d-Platzhalter wie sprintf. */
function ais_t( string $key, ...$args ): string {
	static $s = null;
	if ( null === $s ) {
		$s = ais_strings();
	}
	$pair = $s[ $key ] ?? array( $key, $key );
	if ( ais_is_en() ) {
		static $en = null;
		if ( null === $en ) {
			$en = ais_strings_en();
		}
		// Einzahl, wo das Englische sie braucht (z. B. „1 student“).
		if ( 1 === ( $args[0] ?? null ) && isset( $en[ $key . '_1' ] ) ) {
			$key .= '_1';
		}
		$text = $en[ $key ] ?? $pair[0];
	} else {
		$text = ais_is_ar() ? $pair[1] : $pair[0];
	}
	return $args ? vsprintf( $text, $args ) : $text;
}

function ais_e( string $key, ...$args ): void {
	echo esc_html( ais_t( $key, ...$args ) );
}

/** Zahl in der Sprache der Seite (Arabisch: westliche Ziffern bleiben, wie auf der Website). */
function ais_num( $n ): string {
	return number_format( (float) $n, 0, '.', 'de' === ais_lang() ? '.' : ',' );
}

function ais_date( string $ymd ): string {
	$ts = strtotime( $ymd );
	if ( ! $ts ) {
		return '';
	}
	if ( ais_is_ar() ) {
		$m = array( 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر' );
		return (int) gmdate( 'j', $ts ) . ' ' . $m[ (int) gmdate( 'n', $ts ) - 1 ] . ' ' . gmdate( 'Y', $ts );
	}
	if ( ais_is_en() ) {
		return gmdate( 'j M Y', $ts );
	}
	return gmdate( 'd.m.Y', $ts );
}

function ais_strings(): array {
	return array(
		// Allgemein.
		'portal'            => array( 'Schulportal', 'بوابة المدرسة' ),
		'school'            => array( 'Schule Ikrae', 'مدرسة اقرأ' ),
		'portal_lead'       => array( 'Arabisch- und Koranschule der Moschee Al-Ihssan Aachen', 'مدرسة اللغة العربية والقرآن الكريم بمسجد الإحسان في آخن' ),
		'login_title'       => array( 'Anmelden', 'تسجيل الدخول' ),
		'login_lead'        => array( 'Für Schulleitung, Lehrkräfte, Eltern und Schüler. Die Zugangsdaten bekommst Du von der Schulleitung.', 'لإدارة المدرسة والمعلمين وأولياء الأمور والطلاب. تحصل على بيانات الدخول من إدارة المدرسة.' ),
		'user'              => array( 'E-Mail oder Benutzername', 'البريد الإلكتروني أو اسم المستخدم' ),
		'pass'              => array( 'Passwort', 'كلمة المرور' ),
		'remember'          => array( 'Angemeldet bleiben', 'تذكّرني' ),
		'login_btn'         => array( 'Anmelden', 'دخول' ),
		'lost_pass'         => array( 'Passwort vergessen?', 'نسيت كلمة المرور؟' ),
		'login_failed'      => array( 'Anmeldung fehlgeschlagen. Bitte prüfe E-Mail und Passwort.', 'تعذّر تسجيل الدخول. يرجى التحقق من البريد الإلكتروني وكلمة المرور.' ),
		'logout'            => array( 'Abmelden', 'تسجيل الخروج' ),
		'hello'             => array( 'Salam, %s', 'السلام عليكم، %s' ),
		'no_access'         => array( 'Für Dein Konto ist noch keine Rolle im Schulportal hinterlegt. Bitte wende Dich an die Schulleitung.', 'لم يُحدَّد لحسابك دور في بوابة المدرسة بعد. يرجى التواصل مع إدارة المدرسة.' ),
		'forbidden'         => array( 'Dafür hast Du keine Berechtigung.', 'ليست لديك صلاحية لذلك.' ),
		'saved'             => array( 'Gespeichert.', 'تم الحفظ.' ),
		'deleted'           => array( 'Gelöscht.', 'تم الحذف.' ),
		'error'             => array( 'Das hat nicht geklappt. Bitte prüfe die Angaben.', 'لم تنجح العملية. يرجى التحقق من البيانات.' ),
		'save'              => array( 'Speichern', 'حفظ' ),
		'cancel'            => array( 'Abbrechen', 'إلغاء' ),
		'delete'            => array( 'Löschen', 'حذف' ),
		'edit'              => array( 'Bearbeiten', 'تعديل' ),
		'open'              => array( 'Öffnen', 'فتح' ),
		'back'              => array( 'Zurück', 'رجوع' ),
		'none'              => array( 'Noch keine Einträge.', 'لا توجد إدخالات بعد.' ),
		'optional'          => array( 'optional', 'اختياري' ),
		'date'              => array( 'Datum', 'التاريخ' ),
		'note'              => array( 'Bemerkung', 'ملاحظة' ),
		'name'              => array( 'Name', 'الاسم' ),
		'first'             => array( 'Vorname', 'الاسم الأول' ),
		'last'              => array( 'Familienname', 'اسم العائلة' ),
		'email'             => array( 'E-Mail', 'البريد الإلكتروني' ),
		'role'              => array( 'Rolle', 'الدور' ),
		'confirm_delete'    => array( 'Wirklich löschen? Alle zugehörigen Einträge werden ebenfalls gelöscht.', 'هل تريد الحذف فعلًا؟ ستُحذف كل الإدخالات المرتبطة أيضًا.' ),
		'privacy_note'      => array( 'Vertraulich: Diese Daten sind nur für Schulleitung, die zuständige Lehrkraft und die Eltern sichtbar.', 'سرّي: هذه البيانات لا يراها إلا إدارة المدرسة والمعلم المسؤول وولي الأمر.' ),

		// Punkte und Ehrentafel.
		'birth'             => array( 'Geburtsdatum', 'تاريخ الميلاد' ),
		'birth_hint'        => array( 'Mit Geburtsdatum sehen Kinder unter 10 Jahren eine verspielte Punkte-Ansicht, ältere Schüler eine schlichte.', 'مع تاريخ الميلاد يرى الأطفال دون العاشرة عرضًا مرحًا للنقاط، والطلاب الأكبر عرضًا بسيطًا.' ),
		'honor_optout'      => array( 'Nicht auf der Ehrentafel zeigen', 'عدم الإظهار في لوحة الشرف' ),
		'tab_points'        => array( 'Punkte', 'النقاط' ),
		'nav_honor'         => array( 'Ehrentafel', 'لوحة الشرف' ),
		'honor_lead'        => array( 'Die fleißigsten Schüler jeder Klasse. Nur hier im Portal sichtbar, mit Vorname und Initial.', 'أكثر الطلاب اجتهادًا في كل فصل. تظهر هنا في البوابة فقط، بالاسم الأول والحرف الأول من اسم العائلة.' ),
		'honor_month'       => array( 'Diesen Monat', 'هذا الشهر' ),
		'honor_all'         => array( 'Insgesamt', 'الإجمالي' ),
		'milestones'        => array( 'Meilensteine', 'إنجازات' ),
		'milestone_line'    => array( '%1$s hat Dschuz %2$d abgeschlossen', 'أتمّ %1$s حفظ الجزء %2$d' ),
		'points_title'      => array( 'Punkte und Stufe', 'النقاط والمستوى' ),
		'level'             => array( 'Stufe', 'المستوى' ),
		'level_n'           => array( 'Stufe %d', 'المستوى %d' ),
		'points_total'      => array( '%s Punkte', '%s نقطة' ),
		'points_month'      => array( '%s diesen Monat', '%s هذا الشهر' ),
		'points_next'       => array( 'Noch %1$s Punkte bis %2$s', 'باقٍ %1$s نقطة للوصول إلى %2$s' ),
		'points_recent'     => array( 'Zuletzt gesammelt', 'آخر النقاط' ),
		'pr_hifz'           => array( 'Hifz / Wiederholung', 'حفظ / مراجعة' ),
		'pr_att'            => array( 'Anwesenheit', 'الحضور' ),
		'pr_juz'            => array( 'Dschuz %d abgeschlossen', 'إتمام الجزء %d' ),
		'pr_bonus'          => array( 'Bonus', 'مكافأة' ),
		'bonus_title'       => array( 'Bonuspunkte vergeben', 'منح نقاط إضافية' ),
		'bonus_who'         => array( 'Wer?', 'لمن؟' ),
		'bonus_why'         => array( 'Wofür?', 'لماذا؟' ),
		'bonus_points'      => array( 'Wie viele?', 'كم نقطة؟' ),
		'bonus_save'        => array( 'Punkte vergeben', 'منح النقاط' ),
		'points_rules'      => array( 'Automatisch: neuer Abschnitt 4–10 Punkte je nach Bewertung, Wiederholung 2–5, Anwesenheit 2 (verspätet 1), abgeschlossener Dschuz 50.', 'تلقائيًا: حفظ جديد 4–10 نقاط حسب التقدير، مراجعة 2–5، حضور 2 (تأخّر 1)، إتمام جزء 50.' ),

		// Online-Anmeldungen.
		'nav_applications'  => array( 'Anmeldungen', 'طلبات التسجيل' ),
		'apps_new'          => array( '%d neue Anmeldung(en) über die Website', '%d طلب تسجيل جديد عبر الموقع' ),
		'apps_new_hint'     => array( 'Prüfen, Klasse wählen und mit einem Klick aufnehmen.', 'راجعوها واختاروا الفصل ثم اقبلوها بنقرة واحدة.' ),
		'apps_lead'         => array( 'Anmeldungen aus dem Formular auf der Website. Beim Aufnehmen werden die Schüler angelegt und die Eltern bekommen ihren Zugang per E-Mail.', 'طلبات التسجيل من نموذج الموقع. عند القبول يُضاف الطلاب ويصل أولياءَ الأمور حسابُهم بالبريد.' ),
		'apps_form_link'    => array( 'Anmeldeformular ansehen', 'عرض نموذج التسجيل' ),
		'apps_none'         => array( 'Keine neuen Anmeldungen.', 'لا توجد طلبات جديدة.' ),
		'apps_status_new'   => array( 'Neu', 'جديد' ),
		'apps_status_accepted' => array( 'aufgenommen', 'مقبول' ),
		'apps_status_archived' => array( 'archiviert', 'مؤرشف' ),
		'apps_accept'       => array( 'Aufnehmen und Eltern-Zugang senden', 'القبول وإرسال حساب ولي الأمر' ),
		'apps_archive'      => array( 'Archivieren (nicht aufnehmen)', 'أرشفة (دون قبول)' ),
		'apps_done'         => array( 'Erledigte Anmeldungen (%d)', 'الطلبات المعالجة (%d)' ),
		'apps_delete_hint'  => array( 'Datenschutz: Erledigte Anmeldungen enthalten Adresse und Telefon. Bitte löschen, wenn sie nicht mehr gebraucht werden.', 'حماية البيانات: تحتوي الطلبات المعالجة على العنوان والهاتف. يرجى حذفها عند انتفاء الحاجة إليها.' ),
		'app_accepted'      => array( 'Aufgenommen. Die Eltern bekommen ihre Einladung per E-Mail.', 'تم القبول. تصل الدعوة إلى ولي الأمر بالبريد الإلكتروني.' ),
		'rel_mother'        => array( 'Mutter', 'الأم' ),
		'rel_father'        => array( 'Vater', 'الأب' ),
		'rel_guardian'      => array( 'Vormund / andere Person', 'وصيّ / شخص آخر' ),
		'lv_none'           => array( 'keine', 'لا يوجد' ),
		'lv_basic'          => array( 'Grundkenntnisse', 'معرفة أساسية' ),
		'lv_good'           => array( 'gute Kenntnisse', 'معرفة جيدة' ),
		'prior'             => array( 'Arabisch-Vorkenntnisse', 'معرفة سابقة بالعربية' ),
		'phone'             => array( 'Telefon', 'الهاتف' ),
		'address'           => array( 'Adresse', 'العنوان' ),
		'age_years'         => array( '%d Jahre', '%d سنوات' ),
		'g_f'               => array( 'Mädchen', 'بنت' ),
		'g_m'               => array( 'Junge', 'ولد' ),

		// App (PWA).
		'app_title'         => array( 'Schulportal als App aufs Handy', 'بوابة المدرسة كتطبيق على هاتفكم' ),
		'app_lead'          => array( 'Mit einem Fingertipp direkt ins Portal, ganz ohne App-Store und kostenlos.', 'بلمسة واحدة إلى البوابة مباشرة، دون متجر تطبيقات ومجانًا.' ),
		'app_ios_1'         => array( 'In Safari unten auf „Teilen“ %s tippen.', 'اضغطوا في Safari على زر «مشاركة» %s.' ),
		'app_ios_2'         => array( '„Zum Home-Bildschirm“ wählen (eventuell etwas nach unten wischen).', 'اختاروا «إضافة إلى الشاشة الرئيسية» (قد تحتاجون إلى التمرير للأسفل).' ),
		'app_ios_3'         => array( 'Oben rechts auf „Hinzufügen“ tippen. Fertig!', 'اضغطوا على «إضافة» في الأعلى. انتهى!' ),
		'app_and_1'         => array( 'In Chrome oben rechts auf %s tippen.', 'اضغطوا في Chrome على %s أعلى الشاشة.' ),
		'app_and_2'         => array( '„App installieren“ oder „Zum Startbildschirm hinzufügen“ wählen.', 'اختاروا «تثبيت التطبيق» أو «إضافة إلى الشاشة الرئيسية».' ),
		'app_install'       => array( 'App installieren', 'تثبيت التطبيق' ),
		'app_later'         => array( 'Später', 'لاحقًا' ),

		// Rollen.
		'role_ais_leiter'   => array( 'Schulleitung', 'إدارة المدرسة' ),
		'role_ais_lehrer'   => array( 'Lehrkraft', 'معلم' ),
		'role_ais_eltern'   => array( 'Eltern', 'ولي أمر' ),
		'role_ais_schueler' => array( 'Schüler', 'طالب' ),

		// Navigation.
		'nav_home'          => array( 'Übersicht', 'الرئيسية' ),
		'nav_classes'       => array( 'Klassen', 'الحلقات والفصول' ),
		'nav_my_classes'    => array( 'Meine Klassen', 'فصولي' ),
		'nav_students'      => array( 'Schüler', 'الطلاب' ),
		'nav_users'         => array( 'Lehrkräfte & Eltern', 'المعلمون وأولياء الأمور' ),
		'nav_news'          => array( 'Mitteilungen', 'الإعلانات' ),
		'nav_absences'      => array( 'Abwesenheiten', 'طلبات الغياب' ),
		'nav_children'      => array( 'Meine Kinder', 'أبنائي' ),
		'nav_me'            => array( 'Mein Fortschritt', 'تقدّمي' ),

		// Übersicht Leitung.
		'k_students'        => array( 'Schüler', 'طالب' ),
		'k_classes'         => array( 'Klassen', 'فصل' ),
		'k_teachers'        => array( 'Lehrkräfte', 'معلم' ),
		'k_attendance'      => array( 'Anwesenheit (30 Tage)', 'نسبة الحضور (30 يومًا)' ),
		'k_ayat'            => array( 'Neu gelernte Verse (30 Tage)', 'آيات محفوظة جديدة (30 يومًا)' ),
		'k_open_abs'        => array( 'Offene Abwesenheitsmeldungen', 'طلبات غياب مفتوحة' ),
		'recent_hifz'       => array( 'Letzte Hifz-Einträge', 'آخر إدخالات الحفظ' ),
		'top_students'      => array( 'Lernfortschritt nach Schülern', 'تقدّم الطلاب في الحفظ' ),

		// Klassen.
		'class'             => array( 'Klasse', 'الفصل' ),
		'class_new'         => array( 'Neue Klasse anlegen', 'إضافة فصل جديد' ),
		'class_edit'        => array( 'Klasse bearbeiten', 'تعديل الفصل' ),
		'class_name'        => array( 'Name der Klasse', 'اسم الفصل' ),
		'class_type'        => array( 'Art', 'النوع' ),
		'sort_order'        => array( 'Reihenfolge', 'الترتيب' ),
		'sort_order_hint'   => array( 'Kleinere Zahl steht weiter vorn (z. B. Vorbereitung 0, Stufe 1 = 1).', 'الرقم الأصغر يظهر أولًا (مثلًا: التحضيري 0، المستوى الأول 1).' ),
		'order_title'       => array( 'Reihenfolge der Klassen', 'ترتيب الفصول' ),
		'move_up'           => array( 'Nach oben', 'إلى الأعلى' ),
		'move_down'         => array( 'Nach unten', 'إلى الأسفل' ),
		'type_hifz'         => array( 'Koran (Hifz)', 'تحفيظ القرآن' ),
		'type_arabic'       => array( 'Arabisch', 'اللغة العربية' ),
		'type_tajwid'       => array( 'Tadschwid', 'التجويد' ),
		'type_islam'        => array( 'Islamkunde', 'التربية الإسلامية' ),
		'teacher'           => array( 'Lehrkraft', 'المعلم' ),
		'no_teacher'        => array( '– noch keine –', '– لم يُحدَّد بعد –' ),
		'schedule'          => array( 'Unterrichtszeit', 'موعد الدرس' ),
		'schedule_ph'       => array( 'z. B. Samstag 10:00–12:00', 'مثال: السبت 10:00–12:00' ),
		'program'           => array( 'Lernprogramm / Lehrbuch', 'المنهج / الكتاب' ),
		'program_ph'        => array( 'z. B. Al-Arabiyya bayna yadayk, Band 1', 'مثال: العربية بين يديك، الجزء الأول' ),
		'students_count'    => array( '%d Schüler', '%d طالبًا' ),
		'no_classes'        => array( 'Noch keine Klassen. Lege zuerst eine Klasse an.', 'لا توجد فصول بعد. أضف فصلًا أولًا.' ),

		// Schüler.
		'student'           => array( 'Schüler', 'الطالب' ),
		'student_new'       => array( 'Schüler aufnehmen', 'إضافة طالب' ),
		'student_edit'      => array( 'Schüler bearbeiten', 'تعديل بيانات الطالب' ),
		'classes_of'        => array( 'Klassen', 'الفصول' ),
		'parent_email'      => array( 'E-Mail eines Elternteils', 'البريد الإلكتروني لولي الأمر' ),
		'parent_email_hint' => array( 'Gibt es noch kein Eltern-Konto, wird eines angelegt und die Eltern bekommen eine E-Mail zum Festlegen des Passworts.', 'إن لم يكن لولي الأمر حساب، يُنشأ حساب ويصله بريد لتعيين كلمة المرور.' ),
		'parent_name'       => array( 'Name des Elternteils', 'اسم ولي الأمر' ),
		'parents'           => array( 'Eltern', 'أولياء الأمور' ),
		'search'            => array( 'Suchen', 'بحث' ),
		'all_classes'       => array( 'Alle Klassen', 'كل الفصول' ),
		'student_delete_h'  => array( 'Schüler löschen (Recht auf Löschung)', 'حذف الطالب (حق الحذف)' ),

		// Benutzer.
		'user_new'          => array( 'Lehrkraft oder Elternteil hinzufügen', 'إضافة معلم أو ولي أمر' ),
		'my_profile'        => array( 'Mein Profil', 'ملفي الشخصي' ),
		'user_edit'         => array( 'Name bearbeiten', 'تعديل الاسم' ),
		'display_name'      => array( 'Anzeigename', 'الاسم الظاهر' ),
		'display_name_ph'   => array( 'z. B. Abu Moadh oder Ustadh Yusuf', 'مثال: أبو معاذ أو الأستاذ يوسف' ),
		'display_name_hint' => array( 'So erscheint der Name im Portal: in der Begrüßung, bei den Klassen und für die Eltern.', 'هكذا يظهر الاسم في البوابة: في الترحيب وفي الفصول ولأولياء الأمور.' ),
		'pass_change_hint'  => array( 'Passwort ändern:', 'لتغيير كلمة المرور:' ),
		'steps_title'       => array( 'So startest Du in 3 Schritten', 'البدء في 3 خطوات' ),
		'steps_hide'        => array( 'Ausblenden', 'إخفاء' ),
		'steps_done'        => array( 'Erledigt', 'تم' ),
		'step1_t'           => array( 'Lehrkräfte hinzufügen', 'إضافة المعلمين' ),
		'step1_d'           => array( 'Name und E-Mail eingeben. Die Lehrkraft bekommt eine Einladung zum Passwort.', 'أدخلوا الاسم والبريد الإلكتروني، وتصل المعلمَ دعوةٌ لتعيين كلمة المرور.' ),
		'step1_btn'         => array( 'Lehrkraft hinzufügen', 'إضافة معلم' ),
		'step2_t'           => array( 'Klassen anlegen', 'إنشاء الفصول' ),
		'step2_d'           => array( 'Zum Beispiel „Hifz Jungen“ oder „Arabisch Stufe 1“, mit Lehrkraft und Unterrichtszeit.', 'مثل «حلقة البنين» أو «العربية – المستوى الأول»، مع المعلم وموعد الدرس.' ),
		'step3_t'           => array( 'Schüler aufnehmen', 'إضافة الطلاب' ),
		'step3_d'           => array( 'Klasse wählen und die E-Mail der Eltern eintragen. Oder Anmeldungen von der Website mit einem Klick aufnehmen.', 'اختاروا الفصل وأدخلوا بريد ولي الأمر، أو اقبلوا طلبات التسجيل من الموقع بنقرة واحدة.' ),
		'user_new_hint'     => array( 'Die Person bekommt eine E-Mail mit einem Link zum Festlegen des Passworts.', 'يصل الشخص بريد إلكتروني فيه رابط لتعيين كلمة المرور.' ),
		'user_exists'       => array( 'Diese E-Mail hat schon einen Zugang. Die Rolle wurde ergänzt.', 'لهذا البريد حساب مسبقًا، وأُضيف إليه الدور.' ),
		'users_list'        => array( 'Zugänge im Schulportal', 'حسابات بوابة المدرسة' ),
		'remove_role'       => array( 'Zugang entziehen', 'سحب الصلاحية' ),
		'invite_again'      => array( 'Einladung neu senden', 'إعادة إرسال الدعوة' ),
		'invite_sent'       => array( 'Einladung gesendet.', 'أُرسلت الدعوة.' ),
		'invite_spam_hint'  => array( 'Keine E-Mail angekommen? Bitte auch im Spam-Ordner nachsehen oder den Link per WhatsApp schicken („Link erzeugen“).', 'لم تصل الرسالة؟ يرجى التحقق من مجلد الرسائل غير المرغوب فيها، أو إرسال الرابط عبر واتساب («إنشاء رابط»).' ),
		'invite_failed'     => array( 'Die E-Mail konnte nicht versendet werden. Nutze „Link erzeugen“ und schicke den Link per WhatsApp.', 'تعذّر إرسال البريد الإلكتروني. استخدم «إنشاء رابط» وأرسل الرابط عبر واتساب.' ),
		'st_active'         => array( 'Aktiv (Passwort festgelegt)', 'نشِط (عُيّنت كلمة المرور)' ),
		'st_waiting'        => array( 'Wartet auf Passwort', 'بانتظار تعيين كلمة المرور' ),
		'st_sent'           => array( 'Einladung: %s', 'الدعوة: %s' ),
		'st_failed'         => array( 'Versand fehlgeschlagen: %s', 'فشل الإرسال: %s' ),
		'link_copy_btn'     => array( 'Link erzeugen', 'إنشاء رابط' ),
		'link_title'        => array( 'Einladungslink für %s', 'رابط الدعوة لـ %s' ),
		'link_hint'         => array( 'Der Link gilt 24 Stunden und nur für diese Person. Ein neuer Link oder eine neue Einladung macht ihn ungültig. Er wird nur jetzt angezeigt.', 'الرابط صالح 24 ساعة ولهذا الشخص فقط. أيّ رابط أو دعوة جديدة تُبطله. يُعرض الآن فقط.' ),
		'link_copy'         => array( 'Link kopieren', 'نسخ الرابط' ),
		'link_copied'       => array( 'Kopiert ✓', 'تم النسخ ✓' ),
		'link_whatsapp'     => array( 'Per WhatsApp senden', 'إرسال عبر واتساب' ),
		'wa_text'           => array( "Salam %1\$s,\nhier ist Dein Zugang zum Schulportal der Schule Ikrae (Moschee Al-Ihssan Aachen).\n1. Passwort festlegen (Link gilt 24 Stunden):\n%2\$s\n2. Danach anmelden mit Deiner E-Mail-Adresse:\n%3\$s", "السلام عليكم %1\$s،\nهذا رابط حسابكم في بوابة مدرسة اقرأ (مسجد الإحسان في آخن).\n1. عيّنوا كلمة المرور (الرابط صالح 24 ساعة):\n%2\$s\n2. ثم سجّلوا الدخول ببريدكم الإلكتروني:\n%3\$s" ),
		'link_student_user' => array( 'Eigener Schüler-Zugang (für ältere Schüler)', 'حساب خاص بالطالب (للطلاب الأكبر سنًّا)' ),

		// Klasse / Lehrkraft.
		'tab_attendance'    => array( 'Anwesenheit', 'الحضور' ),
		'tab_hifz'          => array( 'Hifz eintragen', 'تسجيل الحفظ' ),
		'tab_lessons'       => array( 'Unterricht', 'سجلّ الدروس' ),
		'tab_students'      => array( 'Schüler', 'الطلاب' ),
		'tab_news'          => array( 'Mitteilung', 'إعلان' ),
		// 0.5.0 Überblick.
		'tab_overview'       => array( 'Überblick', 'نظرة عامة' ),
		'ov_lead'            => array( 'Wer hat was gemacht, wann, und was ist als Nächstes dran. Wer Aufmerksamkeit braucht, steht oben.', 'من أنجز ماذا ومتى، وما المطلوب بعد ذلك. من يحتاج إلى متابعة يظهر أولًا.' ),
		'ov_all'             => array( 'Alle (%d)', 'الكل (%d)' ),
		'ov_need'            => array( 'Braucht Aufmerksamkeit (%d)', 'يحتاج إلى متابعة (%d)' ),
		'ov_none_need'       => array( 'Alle sind auf Kurs. Masha’Allah!', 'الجميع على المسار الصحيح، ما شاء الله!' ),
		'ov_last'            => array( 'Zuletzt', 'آخر نشاط' ),
		'ov_open'            => array( 'Offen', 'المطلوب' ),
		'ov_next'            => array( 'Als Nächstes', 'التالي' ),
		'ov_nothing'         => array( 'Noch nichts eingetragen', 'لم يُسجَّل شيء بعد' ),
		'ov_all_done'        => array( 'Keine offenen Aufgaben', 'لا توجد واجبات مفتوحة' ),
		'ov_more'            => array( '+ %d weitere', '+ %d أخرى' ),
		'ov_add_hifz'        => array( 'Hifz eintragen', 'تسجيل الحفظ' ),
		'ov_profile'         => array( 'Profil', 'الملف' ),
		'kind_new_short'     => array( 'Neu', 'جديد' ),
		'kind_review_short'  => array( 'Wiederholung', 'مراجعة' ),
		'act_task'           => array( 'Aufgabe erledigt: %s', 'أنجز واجبًا: %s' ),
		'act_present'        => array( 'Im Unterricht', 'حضر الدرس' ),
		'ago_today'          => array( 'heute', 'اليوم' ),
		'ago_yesterday'      => array( 'gestern', 'أمس' ),
		'ago_days'           => array( 'vor %d Tagen', 'قبل %d أيام' ),
		'why_late'           => array( '%d Aufgabe(n) überfällig', '%d واجبات متأخرة' ),
		'why_redo'           => array( '%d× nochmal üben', '%d× إعادة تدريب' ),
		'why_absent'         => array( '2× in Folge gefehlt', 'غاب مرتين متتاليتين' ),
		'why_none'           => array( 'Noch keine Einträge', 'لا توجد إدخالات بعد' ),
		'why_quiet'          => array( '%d Tage keine Aktivität', '%d يومًا دون نشاط' ),
		'light_green'        => array( 'Auf Kurs', 'على المسار' ),
		'light_yellow'       => array( 'Im Blick behalten', 'يحتاج إلى متابعة' ),
		'light_red'          => array( 'Jetzt nachfassen', 'يحتاج إلى تدخل الآن' ),
		'next_repeat'        => array( 'Wiederholen', 'إعادة' ),
		'next_hifz_first'    => array( 'Ersten Abschnitt eintragen', 'سجّل أول مقطع' ),
		'next_give_task'     => array( 'Aufgabe geben', 'أعطِ واجبًا' ),
		// 0.4.0 Aufgaben.
		'tab_tasks'          => array( 'Aufgaben', 'الواجبات' ),
		'task_new'           => array( 'Neue Aufgabe geben', 'إضافة واجب جديد' ),
		'task_type'          => array( 'Art der Aufgabe', 'نوع الواجب' ),
		'task_title'         => array( 'Aufgabe', 'الواجب' ),
		'task_title_ph'      => array( 'z. B. Buchstaben ب ت ث je eine Zeile schreiben', 'مثلًا: كتابة الحروف ب ت ث سطرًا لكل حرف' ),
		'task_title_hint'    => array( 'Bei Sure/Versen kann das Feld leer bleiben, der Titel entsteht automatisch.', 'عند اختيار سورة يمكن ترك الحقل فارغًا، فيُنشأ العنوان تلقائيًا.' ),
		'task_details'       => array( 'Erklärung für Eltern und Schüler', 'شرح لأولياء الأمور والطلاب' ),
		'task_details_ph'    => array( 'z. B. Seite 12 im Heft, 3-mal laut lesen', 'مثلًا: صفحة 12 في الدفتر، القراءة بصوت عالٍ 3 مرات' ),
		'task_due'           => array( 'Bis wann?', 'حتى متى؟' ),
		'task_for'           => array( 'Für wen?', 'لمن؟' ),
		'task_for_hint'      => array( 'Niemand ausgewählt = ganze Klasse.', 'إن لم تختر أحدًا = الفصل كله.' ),
		'task_mail'          => array( 'Eltern zusätzlich per E-Mail informieren', 'إبلاغ أولياء الأمور بالبريد الإلكتروني أيضًا' ),
		'task_give'          => array( 'Aufgabe geben', 'إرسال الواجب' ),
		'tasks_none'         => array( 'Noch keine Aufgaben. Gib die erste Aufgabe, Eltern sehen sie sofort im Portal.', 'لا توجد واجبات بعد. أضف أول واجب، وسيراه أولياء الأمور فورًا في البوابة.' ),
		'tasks_list'         => array( 'Alle Aufgaben', 'كل الواجبات' ),
		'task_whole_class'   => array( 'ganze Klasse', 'الفصل كله' ),
		'task_n_students'    => array( '%d Schüler', '%d طالب' ),
		'to_review'          => array( '%d prüfen', '%d للمراجعة' ),
		'tasks_matrix'       => array( 'Wer hat was erledigt?', 'من أنجز ماذا؟' ),
		'quota'              => array( 'Quote', 'نسبة الإنجاز' ),
		'quota_hint'         => array( 'Quote: erledigte von den fälligen Aufgaben der letzten 90 Tage.', 'نسبة الإنجاز: الواجبات المنجزة من الواجبات المستحقة خلال 90 يومًا.' ),
		'quota_line'         => array( '%1$d von %2$d erledigt', 'أُنجز %1$d من %2$d' ),
		'ts_open'            => array( 'Offen', 'لم يُنجز بعد' ),
		'ts_late'            => array( 'Überfällig', 'متأخر' ),
		'ts_done'            => array( 'Erledigt, wird geprüft', 'أُنجز، قيد المراجعة' ),
		'ts_ok'              => array( 'Bestätigt', 'تم التأكيد' ),
		'ts_redo'            => array( 'Nochmal üben', 'يحتاج إلى تدريب' ),
		'due_today'          => array( 'Heute fällig', 'مطلوب اليوم' ),
		'due_tomorrow'       => array( 'Bis morgen', 'حتى الغد' ),
		'due_on'             => array( 'Bis %s', 'حتى %s' ),
		'task_students'      => array( 'Schüler und Status', 'الطلاب والحالة' ),
		'check_all'          => array( 'Alle %d bestätigen', 'تأكيد الكل (%d)' ),
		'verdict_ok'         => array( 'Bestätigen', 'تأكيد' ),
		'verdict_redo'       => array( 'Nochmal üben', 'يعيد التدريب' ),
		'done_by'            => array( 'abgehakt von %1$s am %2$s', 'بواسطة %1$s في %2$s' ),
		'photo_of'           => array( 'Foto von %s', 'صورة من %s' ),
		'task_points_hint'   => array( 'Beim Bestätigen bekommt der Schüler %d Punkte (einmal je Aufgabe).', 'عند التأكيد يحصل الطالب على %d نقاط (مرة واحدة لكل واجب).' ),
		'review_n'           => array( '%1$d erledigte Aufgabe(n) in %2$s warten auf Deine Prüfung', '%1$d واجبات منجزة في %2$s بانتظار مراجعتك' ),
		'review_hint'        => array( 'Bestätigen oder „nochmal üben“ mit einem Tipp.', 'أكِّد أو اطلب «إعادة التدريب» بضغطة واحدة.' ),
		'tasks_family'       => array( 'Aufgaben für zuhause', 'الواجبات المنزلية' ),
		'tasks_family_lead'  => array( 'Hake ab, was erledigt ist. Bei kleinen Kindern machen das die Eltern. Ein Foto (z. B. vom Heft) hilft der Lehrkraft.', 'ضع علامة على ما أُنجز. للأطفال الصغار يقوم بذلك أولياء الأمور. صورة (من الدفتر مثلًا) تساعد المعلم.' ),
		'tasks_all_done'     => array( 'Alles erledigt. Masha’Allah!', 'أُنجز كل شيء، ما شاء الله!' ),
		'tasks_none_kid'     => array( 'Gerade keine Aufgaben.', 'لا توجد واجبات حاليًا.' ),
		'tasks_done_n'       => array( 'Erledigt (%d)', 'المنجزة (%d)' ),
		'redo_msg'           => array( 'Die Lehrkraft bittet: bitte nochmal üben und danach wieder abhaken.', 'يطلب المعلم: يرجى التدريب مرة أخرى ثم وضع العلامة من جديد.' ),
		'add_photo_note'     => array( 'Foto oder Notiz hinzufügen', 'إضافة صورة أو ملاحظة' ),
		'photo'              => array( 'Foto', 'صورة' ),
		'photo_hint'         => array( 'Nur die Lehrkraft und Ihr seht das Foto. Es wird verkleinert und nach %d Tagen gelöscht.', 'لا يرى الصورة إلا المعلم وأنتم. تُصغَّر وتُحذف بعد %d يومًا.' ),
		'done_note_ph'       => array( 'z. B. Hat 3-mal geübt, ب war schwer', 'مثلًا: تدرّب 3 مرات، وكان حرف ب صعبًا' ),
		'mark_done'          => array( 'Erledigt', 'أُنجز' ),
		'wait_check'         => array( 'Abgehakt. Die Lehrkraft prüft es im Unterricht.', 'تم وضع العلامة. سيراجعه المعلم في الدرس.' ),
		'undo'               => array( 'Rückgängig', 'تراجع' ),
		'ok_msg'             => array( 'Von der Lehrkraft bestätigt, +%d Punkte.', 'أكّده المعلم، +%d نقاط.' ),
		'task_saved'         => array( 'Aufgabe gespeichert. Die Eltern sehen sie jetzt im Portal.', 'تم حفظ الواجب. يراه أولياء الأمور الآن في البوابة.' ),
		'task_done'          => array( 'Danke! Als erledigt markiert.', 'شكرًا! تم وضع علامة الإنجاز.' ),
		'photo_bad'          => array( 'Das Foto konnte nicht gespeichert werden (nur JPG, PNG oder WebP, höchstens 12 MB).', 'تعذّر حفظ الصورة (JPG أو PNG أو WebP فقط، بحد أقصى 12 ميغابايت).' ),
		'tasks_by_class'     => array( 'Aufgaben je Klasse (30 Tage)', 'الواجبات حسب الفصل (30 يومًا)' ),
		'tasks_30'           => array( 'Aufgaben', 'الواجبات' ),
		'hw_is_task'         => array( 'Als Aufgabe angelegt', 'أُضيف كواجب' ),
		'pr_task'            => array( 'Aufgabe erledigt', 'واجب منجز' ),
		'mail_task_subj'     => array( 'Schule Ikrae: Neue Aufgabe – %s', 'مدرسة اقرأ: واجب جديد – %s' ),
		'mail_task_body'     => array( 'Salam,

es gibt eine neue Aufgabe: %1$s
%2$s
Bis: %3$s

Bitte im Schulportal abhaken, wenn sie erledigt ist:', 'السلام عليكم،

هناك واجب جديد: %1$s
%2$s
حتى: %3$s

يرجى وضع علامة الإنجاز في بوابة المدرسة عند الانتهاء:' ),
		'att_present'       => array( 'Da', 'حاضر' ),
		'att_late'          => array( 'Spät', 'متأخر' ),
		'att_absent'        => array( 'Fehlt', 'غائب' ),
		'att_excused'       => array( 'Entschuldigt', 'غياب بعذر' ),
		'att_save'          => array( 'Anwesenheit speichern', 'حفظ الحضور' ),
		'att_notify'        => array( 'Eltern bei „Fehlt“ per E-Mail benachrichtigen', 'إشعار ولي الأمر بالبريد عند الغياب' ),
		'att_reported'      => array( 'Abwesenheit gemeldet', 'أُبلغ عن الغياب' ),
		'no_students'       => array( 'In dieser Klasse sind noch keine Schüler.', 'لا يوجد طلاب في هذا الفصل بعد.' ),
		'hifz_kind'         => array( 'Art', 'النوع' ),
		'kind_new'          => array( 'Neuer Abschnitt (Hifz)', 'حفظ جديد' ),
		'kind_review'       => array( 'Wiederholung (Muradscha’a)', 'مراجعة' ),
		'surah'             => array( 'Sure', 'السورة' ),
		'ayah_from'         => array( 'von Vers', 'من الآية' ),
		'ayah_to'           => array( 'bis Vers', 'إلى الآية' ),
		'grade'             => array( 'Bewertung', 'التقدير' ),
		'grade_4'           => array( 'Ausgezeichnet', 'ممتاز' ),
		'grade_3'           => array( 'Sehr gut', 'جيد جدًا' ),
		'grade_2'           => array( 'Gut', 'جيد' ),
		'grade_1'           => array( 'Muss wiederholt werden', 'يحتاج إلى إعادة' ),
		'hifz_save'         => array( 'Eintrag speichern', 'حفظ الإدخال' ),
		'hifz_hint'         => array( '„Muss wiederholt werden“ zählt nicht als auswendig gelernt.', 'التقدير «يحتاج إلى إعادة» لا يُحتسب ضمن المحفوظ.' ),
		'lesson_topic'      => array( 'Was wurde gelernt?', 'ماذا تعلّمنا؟' ),
		'lesson_homework'   => array( 'Hausaufgabe', 'الواجب' ),
		'lesson_save'       => array( 'Unterricht eintragen', 'تسجيل الدرس' ),
		'news_title'        => array( 'Betreff', 'العنوان' ),
		'news_body'         => array( 'Nachricht', 'نص الإعلان' ),
		'news_to'           => array( 'An', 'إلى' ),
		'news_all'          => array( 'Alle (ganze Schule)', 'الجميع (المدرسة كلها)' ),
		'news_send'         => array( 'Mitteilung veröffentlichen', 'نشر الإعلان' ),
		'news_mail'         => array( 'Zusätzlich per E-Mail an die Eltern senden', 'إرساله أيضًا بالبريد إلى أولياء الأمور' ),

		// Fortschritt.
		'progress'          => array( 'Hifz-Fortschritt', 'تقدّم الحفظ' ),
		'memorized'         => array( '%1$s von %2$s Versen', '%1$s من %2$s آية' ),
		'juz_grid'          => array( 'Fortschritt nach Dschuz', 'التقدّم حسب الأجزاء' ),
		'juz'               => array( 'Dschuz %d', 'الجزء %d' ),
		'memorized_label'   => array( 'Auswendig gelernt', 'المحفوظ' ),
		'surahs_done'       => array( 'Vollständige Suren', 'سور مكتملة' ),
		'attendance_rate'   => array( 'Anwesenheit', 'الحضور' ),
		'last_entries'      => array( 'Letzte Einträge', 'آخر الإدخالات' ),
		'lessons_recent'    => array( 'Unterricht und Hausaufgaben', 'الدروس والواجبات' ),
		'news_recent'       => array( 'Mitteilungen der Schule', 'إعلانات المدرسة' ),
		'attendance_hist'   => array( 'Anwesenheit (letzte Termine)', 'الحضور (آخر المواعيد)' ),
		'open_profile'      => array( 'Fortschritt ansehen', 'عرض التقدّم' ),
		'no_children'       => array( 'Mit Deinem Konto ist noch kein Kind verknüpft. Bitte wende Dich an die Schulleitung.', 'لم يُربط أي طالب بحسابك بعد. يرجى التواصل مع إدارة المدرسة.' ),

		// Abwesenheit.
		'abs_report'        => array( 'Abwesenheit melden', 'الإبلاغ عن غياب' ),
		'abs_from'          => array( 'Von', 'من' ),
		'abs_to'            => array( 'Bis', 'إلى' ),
		'abs_reason'        => array( 'Grund', 'السبب' ),
		'abs_send'          => array( 'Meldung senden', 'إرسال' ),
		'abs_sent'          => array( 'Danke, die Abwesenheit wurde gemeldet.', 'شكرًا، تم الإبلاغ عن الغياب.' ),
		'abs_done'          => array( 'Erledigt', 'تمت المعالجة' ),
		'abs_status_open'   => array( 'offen', 'مفتوح' ),
		'abs_status_done'   => array( 'gesehen', 'تمت المعالجة' ),

		// E-Mails.
		'mail_absent_subj'  => array( 'Schule Ikrae: %s fehlte heute', 'مدرسة اقرأ: غياب %s اليوم' ),
		'mail_absent_body'  => array( "Salam,\n\n%1\$s war am %2\$s nicht im Unterricht (%3\$s).\nFalls Ihr das schon wisst, ist alles gut. Abwesenheiten könnt Ihr im Schulportal melden:\n%4\$s\n\nSchule Ikrae – Moschee Al-Ihssan Aachen", "السلام عليكم،\n\nتغيّب %1\$s عن درس %3\$s بتاريخ %2\$s.\nإن كنتم على علم بذلك فلا بأس. يمكنكم الإبلاغ عن الغياب عبر بوابة المدرسة:\n%4\$s\n\nمدرسة اقرأ – مسجد الإحسان في آخن" ),
		'mail_news_subj'    => array( 'Schule Ikrae: %s', 'مدرسة اقرأ: %s' ),
		'mail_abs_subj'     => array( 'Abwesenheitsmeldung: %s', 'إبلاغ عن غياب: %s' ),
		// 0.6.0 Ansicht als / Sprachaufnahmen.
		'viewas_btn'        => array( 'Ansicht als', 'عرض بصفته' ),
		'viewas_banner'     => array( 'Du siehst das Portal als %1$s (%2$s).', 'أنت ترى البوابة بصفة %1$s (%2$s).' ),
		'viewas_hint'       => array( 'Nur Ansicht: Speichern ist gesperrt. Endet automatisch nach 60 Minuten.', 'عرض فقط: الحفظ معطّل. ينتهي تلقائيًا بعد 60 دقيقة.' ),
		'viewas_end'        => array( 'Ansicht beenden', 'إنهاء العرض' ),
		'viewas_parent'     => array( 'Ansicht der Eltern: %s', 'عرض وليّ الأمر: %s' ),
		'viewas_student'    => array( 'Ansicht als Schüler', 'عرض بصفة الطالب' ),
		'viewas_none'       => array( 'Für eine Vorschau braucht dieser Schüler ein Eltern- oder Schülerkonto.', 'للمعاينة يحتاج هذا الطالب إلى حساب وليّ أمر أو حساب طالب.' ),
		'viewas_readonly'   => array( 'In der Vorschau kann nichts gespeichert werden. Beende zuerst die Ansicht.', 'لا يمكن الحفظ أثناء المعاينة. أنهِ العرض أولًا.' ),
		'audio_bad'         => array( 'Die Aufnahme konnte nicht gespeichert werden (Audiodatei, höchstens 25 MB).', 'تعذّر حفظ التسجيل (ملف صوتي، بحد أقصى 25 ميغابايت).' ),
		'audio_of'          => array( 'Aufnahme von %s', 'تسجيل %s' ),
		'audio_sent'        => array( 'Deine Aufnahme', 'تسجيلك' ),
		'audio_last'        => array( 'Letzte Aufnahme', 'آخر تسجيل' ),
		'grade_was'         => array( 'Bewertung: %s.', 'التقدير: %s.' ),
		'grade_hifz_hint'   => array( 'Die Bewertung wird auch ins Hifz-Heft übernommen. „Muss wiederholt werden“ schickt die Aufgabe zum Üben zurück.', 'يُنقل التقدير أيضًا إلى سجل الحفظ. «يحتاج إلى إعادة» يعيد الواجب للتدريب.' ),
		'grade_task_hint'   => array( '„Muss wiederholt werden“ schickt die Aufgabe zum Üben zurück.', '«يحتاج إلى إعادة» يعيد الواجب للتدريب.' ),
		'grade_now'         => array( 'Bewerten', 'تقييم' ),
		'grade_1_short'     => array( 'Wiederholen', 'إعادة' ),
		'hifz_from_task'    => array( 'Über Aufgabe bewertet', 'قُيّم عبر واجب' ),
		'rec_title'         => array( 'Aufnahme für die Lehrkraft', 'تسجيل صوتي للمعلّم' ),
		'rec_hint'          => array( 'Rezitieren, aufnehmen, abschicken. Höchstens 5 Minuten. Wird nach 60 Tagen gelöscht.', 'اقرأ وسجّل وأرسل. بحد أقصى 5 دقائق. يُحذف بعد 60 يومًا.' ),
		'rec_start'         => array( 'Aufnehmen', 'ابدأ التسجيل' ),
		'rec_stop'          => array( 'Stopp', 'إيقاف' ),
		'rec_again'         => array( 'Neu aufnehmen', 'إعادة التسجيل' ),
		'rec_denied'        => array( 'Mikrofon nicht erlaubt. Bitte im Browser erlauben oder unten eine Sprachmemo wählen.', 'الميكروفون غير مسموح. اسمح به في المتصفح أو اختر تسجيلًا صوتيًا بالأسفل.' ),
		'rec_file'          => array( 'oder Datei wählen (z. B. Sprachmemo)', 'أو اختر ملفًا (مثل مذكرة صوتية)' ),
		'dash_waiting'      => array( 'Wartet auf Dich', 'بانتظار إجرائك' ),
		'dash_all_done'     => array( 'Alles erledigt. Nichts wartet auf Dich.', 'كل شيء منجز. لا شيء بانتظارك.' ),
		'dash_today'        => array( 'Klassen heute', 'حلقات اليوم' ),
		'dash_no_class_today' => array( 'Heute ist laut Stundenplan keine Klasse.', 'لا توجد حلقات اليوم حسب الجدول.' ),
		'dash_take_att'     => array( 'Anwesenheit', 'الحضور' ),
		'dash_att'          => array( 'Anwesenheit', 'الحضور' ),
		'dash_30d'          => array( 'letzte 30 Tage', 'آخر 30 يومًا' ),
		'dash_present_short' => array( 'anwesend', 'حاضر' ),
		'dash_week_best'    => array( 'Beste der Woche', 'الأفضل هذا الأسبوع' ),
		'dash_all'          => array( 'Alle', 'الكل' ),
		'dash_pts'          => array( '%s Punkte', '%s نقطة' ),
		'dash_more'         => array( 'Mehr', 'المزيد' ),
		'dash_new_ayat'     => array( 'Neue Verse', 'آيات جديدة' ),
		'dash_to_review'    => array( 'Zu prüfen', 'للمراجعة' ),
		'dash_w_apps'       => array( 'Neue Anmeldungen', 'طلبات تسجيل جديدة' ),
		'dash_w_tasks'      => array( 'Erledigte Aufgaben prüfen', 'واجبات منجزة للمراجعة' ),
		'dash_w_tasks_in'   => array( 'Aufgaben prüfen: %s', 'مراجعة الواجبات: %s' ),
		'dash_w_abs'        => array( 'Offene Entschuldigungen', 'أعذار غياب مفتوحة' ),
		'dash_w_invites'    => array( 'Einladungen ohne Passwort', 'دعوات لم يُعيَّن لها كلمة مرور' ),
		'k_my_students'     => array( 'Meine Schüler', 'طلابي' ),
		'tab_classes'       => array( 'Klassen', 'الحلقات' ),
		'tab_absences'      => array( 'Fehlzeiten', 'الغياب' ),
		'tab_users'         => array( 'Konten', 'الحسابات' ),
		'dash_other_classes' => array( 'Weitere Klassen der Schule', 'فصول المدرسة الأخرى' ),
		'dash_manage_classes' => array( 'Alle verwalten', 'إدارة الكل' ),
		'dash_all_students' => array( 'Alle %s Schüler', 'كل الطلاب (%s)' ),
		'tab_week' => array( 'Woche', 'الأسبوع' ),
		'wk_label' => array( 'KW %s', 'الأسبوع %s' ),
		'wk_prev' => array( 'Vorige Woche', 'الأسبوع السابق' ),
		'wk_next' => array( 'Nächste Woche', 'الأسبوع التالي' ),
		'wk_this' => array( 'Diese Woche', 'هذا الأسبوع' ),
		'wk_past_note' => array( 'Diese Woche ist vorbei und bleibt so gespeichert. Ändern geht nur in der laufenden oder in künftigen Wochen.', 'انتهى هذا الأسبوع ويبقى محفوظًا كما هو. التعديل ممكن فقط في الأسبوع الحالي أو القادم.' ),
		'wk_copy_title' => array( 'Vorwoche übernehmen', 'نسخ واجبات الأسبوع السابق' ),
		'wk_copy_again' => array( 'Fehlende Aufgaben der Vorwoche übernehmen', 'نسخ الواجبات الناقصة من الأسبوع السابق' ),
		'wk_copy_from' => array( 'Aus %1$s: %2$s Aufgaben. Die alte Woche bleibt unverändert.', 'من %1$s: %2$s واجبات. يبقى الأسبوع السابق دون تغيير.' ),
		'wk_copy_page_up' => array( 'Seitenzahlen um 1 erhöhen', 'زيادة أرقام الصفحات بواحد' ),
		'wk_copy_btn' => array( 'Übernehmen', 'نسخ' ),
		'wk_copy_safe' => array( 'Schon übernommene Aufgaben werden nicht doppelt angelegt.', 'الواجبات المنسوخة سابقًا لا تُنسخ مرتين.' ),
		'wk_whole_class' => array( 'Ganze Klasse', 'الفصل كله' ),
		'wk_individual' => array( 'Einzelne Schüler', 'طلاب بعينهم' ),
		'wk_add_all' => array( 'Aufgabe für die ganze Klasse', 'واجب للفصل كله' ),
		'wk_no_tasks' => array( 'Noch keine Aufgaben in dieser Woche.', 'لا توجد واجبات هذا الأسبوع بعد.' ),
		'wk_add' => array( 'Aufgabe hinzufügen', 'إضافة واجب' ),
		'wk_footer_hint' => array( 'Eltern sehen die Aufgaben sofort im Portal, abhaken und Sprachaufnahmen wie gewohnt.', 'يرى أولياء الأمور الواجبات فورًا في البوابة، مع التأشير والتسجيل الصوتي كالمعتاد.' ),
		'wk_all_tasks' => array( 'Alle Aufgaben und Übersicht', 'كل الواجبات والجدول' ),
		'wk_for' => array( 'Für:', 'لـ:' ),
		'wk_done_of' => array( 'erledigt / Schüler', 'منجز / الطلاب' ),
		'wk_page_plus' => array( 'Seite plus 1', 'الصفحة +1' ),
		'wk_page_minus' => array( 'Seite minus 1', 'الصفحة −1' ),
		'wk_page_n' => array( 'Seite %s', 'الصفحة %s' ),
		'wk_per_week_n' => array( '%s× pro Woche', '%s مرات أسبوعيًا' ),
		'wk_once' => array( '1× pro Woche', 'مرة في الأسبوع' ),
		'wk_split' => array( 'Als Abweichung speichern', 'حفظ كاستثناء' ),
		'wk_split_hint' => array( 'Abweichung: Schüler unter „Schüler auswählen“ ankreuzen. Sie bekommen diese geänderte Fassung, alle anderen behalten die bisherige.', 'الاستثناء: اختر الطلاب تحت „اختيار الطلاب“. يحصلون على هذه النسخة المعدلة، ويبقى الباقون على السابقة.' ),
		'wk_assign_all' => array( 'Allen zuweisen', 'تعيين للجميع' ),
		'wk_template' => array( 'Vorlage', 'قالب' ),
		'wk_tpl_quran' => array( 'Sure auswendig lernen und aufnehmen', 'حفظ السورة وتسجيلها صوتيًا' ),
		'wk_tpl_letters' => array( 'Buchstaben in allen Formen schreiben', 'كتابة الحروف بأشكالها' ),
		'wk_tpl_words' => array( 'Wörter lesen', 'قراءة الكلمات' ),
		'wk_tpl_meaning' => array( 'Wörter und Bedeutungen lernen', 'حفظ الكلمات ومعانيها' ),
		'wk_tpl_reading' => array( 'Lesen üben', 'تدريب على القراءة' ),
		'wk_tpl_empty' => array( 'Leer', 'فارغ' ),
		'wk_page' => array( 'Seite', 'الصفحة' ),
		'wk_per_week' => array( 'Wie oft', 'كم مرة' ),
		'wk_letters' => array( 'Buchstaben', 'الحروف' ),
		'wk_letters_hint' => array( 'Antippen fügt hinzu oder entfernt. Reihenfolge wie im Alphabet.', 'اضغط للإضافة أو الحذف. الترتيب حسب الأبجدية.' ),
		'wk_pick_students' => array( 'Schüler auswählen', 'اختيار الطلاب' ),
		'wk_pick_hint' => array( 'Nichts angekreuzt = alle der gewählten Gruppe bzw. Klasse.', 'بدون اختيار = كل طلاب المجموعة أو الفصل.' ),
		'wk_preview' => array( 'Vorschau: Was jedes Kind sieht', 'معاينة: ما يراه كل طالب' ),
		'wk_preview_lead' => array( 'So erscheinen die Aufgaben dieser Woche bei den Eltern.', 'هكذا تظهر واجبات هذا الأسبوع لأولياء الأمور.' ),
		'wk_preview_none' => array( 'Keine Aufgabe in dieser Woche', 'لا واجب هذا الأسبوع' ),
		'wk_groups' => array( 'Schülergruppen', 'مجموعات الطلاب' ),
		'wk_groups_lead' => array( 'Gruppen legst Du einmal an. Sie gelten für alle Wochen, bis Du sie änderst.', 'تُنشأ المجموعات مرة واحدة وتسري على كل الأسابيع حتى تعدلها.' ),
		'wk_without_group' => array( 'Noch ohne Gruppe:', 'بدون مجموعة بعد:' ),
		'wk_group_name' => array( 'Name der Gruppe', 'اسم المجموعة' ),
		'wk_group_new' => array( 'Neue Gruppe', 'مجموعة جديدة' ),
		'wk_group_n' => array( 'Gruppe %s', 'المجموعة %s' ),
		'wk_group_create' => array( 'Gruppe anlegen', 'إنشاء المجموعة' ),
		'wk_group_delete' => array( 'Gruppe löschen', 'حذف المجموعة' ),
		'wk_groups_hint' => array( 'Ein Schüler ist in höchstens einer Gruppe. Änderungen gelten ab dieser Woche, vergangene Wochen bleiben unverändert.', 'الطالب في مجموعة واحدة على الأكثر. تسري التعديلات من هذا الأسبوع، وتبقى الأسابيع الماضية كما هي.' ),
		'wk_reps' => array( '%1$s von %2$s geübt', 'تم التدريب %1$s من %2$s' ),
		'wk_rep_btn' => array( 'Heute geübt', 'تدرّب اليوم' ),
		'wk_dup' => array( 'Diese Aufgabe gibt es in dieser Woche schon. Nichts doppelt gespeichert.', 'هذا الواجب موجود هذا الأسبوع. لم يُحفظ مرتين.' ),
		'wk_past' => array( 'Vergangene Wochen können nicht mehr geändert werden.', 'لا يمكن تعديل الأسابيع الماضية.' ),
		'wk_copied' => array( 'Aufgaben der Vorwoche übernommen. Die alte Woche ist unverändert.', 'تم نسخ واجبات الأسبوع السابق. الأسبوع القديم دون تغيير.' ),
		'wk_nothing' => array( 'Nichts zu übernehmen: alle Aufgaben sind schon da.', 'لا شيء للنسخ: كل الواجبات موجودة.' ),
		'wk_goto_this' => array( 'Zur aktuellen Woche', 'إلى الأسبوع الحالي' ),
		'sur_title' => array( 'Koran-Fortschritt', 'متابعة الحفظ' ),
		'sur_lead' => array( 'Die aktuelle Sure jedes Kindes. Im Unterricht direkt ändern: Sure wählen fügt hinzu, Antippen ändert den Stand.', 'السورة الحالية لكل طالب. تُعدَّل مباشرة أثناء الحصة: اختيار سورة يضيفها، والضغط عليها يغير حالتها.' ),
		'sur_st_doing' => array( 'In Bearbeitung', 'قيد الحفظ' ),
		'sur_st_open' => array( 'Offen', 'لم يبدأ' ),
		'sur_st_done' => array( 'Abgeschlossen', 'تم حفظها' ),
		'sur_tap' => array( 'Antippen zum Ändern', 'اضغط للتغيير' ),
		'sur_none' => array( 'Noch keine Sure', 'لا سورة بعد' ),
		'sur_pick' => array( '+ Sure wählen', '+ اختر سورة' ),
		'sur_juz30' => array( 'Juz ʿAmma (30)', 'جزء عمّ' ),
		'sur_rest' => array( 'Weitere Suren', 'سور أخرى' ),
		'sur_add' => array( 'Hinzufügen', 'إضافة' ),
		'sur_add_for' => array( 'Sure für %s hinzufügen', 'إضافة سورة لـ %s' ),
		'sur_hint' => array( 'Die Aufgabe „Sure auswendig lernen“ zeigt jedem Kind seine Sure. Bewertest Du die Aufnahme, wird sie ins Hifz-Heft eingetragen.', 'واجب „حفظ السورة“ يُظهر لكل طالب سورته. عند تقييم التسجيل تُسجَّل في دفتر الحفظ.' ),
		'sur_yours' => array( 'Deine Sure: %s', 'سورتك: %s' ),
		'imp_surah_each' => array( 'Sure je Kind', 'سورة كل طالب' ),
		'imp_title' => array( 'Aus Text übernehmen', 'إدخال من نص' ),
		'imp_lead' => array( 'Wochenaufgaben und Suren als Text einfügen (z. B. aus WhatsApp). Du siehst erst eine Vorschau, gespeichert wird erst nach „Übernehmen“.', 'الصق واجبات الأسبوع والسور كنص (مثلًا من واتساب). تظهر معاينة أولًا، ولا يُحفظ شيء قبل الضغط على „اعتماد“.' ),
		'imp_text' => array( 'Text', 'النص' ),
		'imp_ph' => array( "الطلاب: أية، أسرى، رياض.\n1) حفظ السورة المقررة وتسجيلها صوتيا.\n2) كتابة الكلمات في الصفحة رقم (59) مرة واحدة في الأسبوع.\n————\nأية: القارعة\nمارية: البينة + العاديات", "الطلاب: أية، أسرى، رياض.\n1) حفظ السورة المقررة وتسجيلها صوتيا.\n2) كتابة الكلمات في الصفحة رقم (59) مرة واحدة في الأسبوع.\n————\nأية: القارعة\nمارية: البينة + العاديات" ),
		'imp_preview_btn' => array( 'Vorschau', 'معاينة' ),
		'imp_rules' => array( 'Erkannt werden: „الطلاب: Namen“ (Gruppe), nummerierte Aufgaben „1) …“, Seitenzahlen, Buchstaben nach „:“, Häufigkeit, und Zeilen „Name: Sure + Sure“. Namen müssen genau stimmen; bei unklaren Namen wird nichts gespeichert.', 'يُتعرَّف على: „الطلاب: الأسماء“ (مجموعة)، والواجبات المرقمة „1) …“، وأرقام الصفحات، والحروف بعد „:“، وعدد المرات، وأسطر „الاسم: سورة + سورة“. يجب أن تكون الأسماء مطابقة تمامًا، وعند وجود اسم غير واضح لا يُحفظ شيء.' ),
		'imp_prev_title' => array( 'Vorschau für %s', 'معاينة لـ %s' ),
		'imp_problems' => array( 'Bitte zuerst korrigieren:', 'يرجى التصحيح أولًا:' ),
		'imp_p_unknown' => array( 'Name nicht in der Klasse: %s', 'الاسم غير موجود في الفصل: %s' ),
		'imp_p_ambiguous' => array( 'Name nicht eindeutig (mehrere Schüler): %s – bitte vollen Namen schreiben', 'الاسم غير واضح (أكثر من طالب): %s – اكتب الاسم كاملًا' ),
		'imp_p_surah' => array( 'Sure nicht erkannt: %s', 'لم يُتعرَّف على السورة: %s' ),
		'imp_fix' => array( 'Text unten anpassen und erneut „Vorschau“ drücken. Gespeichert wurde nichts.', 'عدّل النص بالأسفل واضغط „معاينة“ مرة أخرى. لم يُحفظ شيء.' ),
		'imp_nothing' => array( 'Im Text wurden keine Schüler, Aufgaben oder Suren erkannt.', 'لم يُتعرَّف في النص على طلاب أو واجبات أو سور.' ),
		'imp_new_group' => array( 'Neue Gruppe (wird angelegt)', 'مجموعة جديدة (ستُنشأ)' ),
		'imp_ignored' => array( '%s Zeilen nicht verwendet', '%s أسطر لم تُستخدم' ),
		'imp_apply' => array( 'Übernehmen', 'اعتماد' ),
		'imp_apply_hint' => array( 'Schon vorhandene gleiche Aufgaben werden nicht doppelt angelegt. Weitere Suren der Kinder bleiben unverändert.', 'الواجبات الموجودة لا تُكرر. السور الأخرى للطلاب تبقى كما هي.' ),
		'imp_done' => array( 'Aus dem Text übernommen.', 'تم الإدخال من النص.' ),
		'imp_blocked' => array( 'Nicht gespeichert: Im Text gibt es noch unklare Namen oder Suren.', 'لم يُحفظ: في النص أسماء أو سور غير واضحة.' ),
		'imp_map_lead' => array( 'Wer ist gemeint? Wähle für jeden unklaren Namen das richtige Kind. Das merkt sich das Portal für die nächsten Wochen.', 'من المقصود؟ اختر الطالب الصحيح لكل اسم غير واضح. ستحفظ البوابة ذلك للأسابيع القادمة.' ),
		'imp_map_who' => array( '„%s“ ist:', '«%s» هو:' ),
		'imp_map_btn' => array( 'Zuordnen und neue Vorschau', 'ربط ومعاينة جديدة' ),
		'imp_map_hint' => array( 'Es wird nur zugeordnet, was Du hier auswählst. Das Portal rät keine Namen.', 'يُربط فقط ما تختاره هنا. البوابة لا تخمّن الأسماء.' ),
		'imp_aliases' => array( 'Gemerkte Namens-Zuordnungen (%s)', 'ربط الأسماء المحفوظ (%s)' ),
	);
}
