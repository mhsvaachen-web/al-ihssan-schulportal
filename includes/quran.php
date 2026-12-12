<?php
/**
 * Koran-Grunddaten: 114 Suren (Name AR/DE, Versanzahl), Dschuz-Grenzen, globale Versnummer 1–6236.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ais_ayah_counts(): array {
	return array( 7, 286, 200, 176, 120, 165, 206, 75, 129, 109, 123, 111, 43, 52, 99, 128, 111, 110, 98, 135, 112, 78, 118, 64, 77, 227, 93, 88, 69, 60, 34, 30, 73, 54, 45, 83, 182, 88, 75, 85, 54, 53, 89, 59, 37, 35, 38, 29, 18, 45, 60, 49, 62, 55, 78, 96, 29, 22, 24, 13, 14, 11, 11, 18, 12, 12, 30, 52, 52, 44, 28, 28, 20, 56, 40, 31, 50, 40, 46, 42, 29, 19, 36, 25, 22, 17, 19, 26, 30, 20, 15, 21, 11, 8, 8, 19, 5, 8, 8, 11, 11, 8, 3, 9, 5, 4, 7, 3, 6, 3, 5, 4, 5, 6 );
}

function ais_surah_names_ar(): array {
	return array( 'الفاتحة', 'البقرة', 'آل عمران', 'النساء', 'المائدة', 'الأنعام', 'الأعراف', 'الأنفال', 'التوبة', 'يونس', 'هود', 'يوسف', 'الرعد', 'إبراهيم', 'الحجر', 'النحل', 'الإسراء', 'الكهف', 'مريم', 'طه', 'الأنبياء', 'الحج', 'المؤمنون', 'النور', 'الفرقان', 'الشعراء', 'النمل', 'القصص', 'العنكبوت', 'الروم', 'لقمان', 'السجدة', 'الأحزاب', 'سبأ', 'فاطر', 'يس', 'الصافات', 'ص', 'الزمر', 'غافر', 'فصلت', 'الشورى', 'الزخرف', 'الدخان', 'الجاثية', 'الأحقاف', 'محمد', 'الفتح', 'الحجرات', 'ق', 'الذاريات', 'الطور', 'النجم', 'القمر', 'الرحمن', 'الواقعة', 'الحديد', 'المجادلة', 'الحشر', 'الممتحنة', 'الصف', 'الجمعة', 'المنافقون', 'التغابن', 'الطلاق', 'التحريم', 'الملك', 'القلم', 'الحاقة', 'المعارج', 'نوح', 'الجن', 'المزمل', 'المدثر', 'القيامة', 'الإنسان', 'المرسلات', 'النبأ', 'النازعات', 'عبس', 'التكوير', 'الانفطار', 'المطففين', 'الانشقاق', 'البروج', 'الطارق', 'الأعلى', 'الغاشية', 'الفجر', 'البلد', 'الشمس', 'الليل', 'الضحى', 'الشرح', 'التين', 'العلق', 'القدر', 'البينة', 'الزلزلة', 'العاديات', 'القارعة', 'التكاثر', 'العصر', 'الهمزة', 'الفيل', 'قريش', 'الماعون', 'الكوثر', 'الكافرون', 'النصر', 'المسد', 'الإخلاص', 'الفلق', 'الناس' );
}

function ais_surah_names_de(): array {
	return array( 'Al-Fatiha', 'Al-Baqara', 'Al Imran', 'An-Nisa', 'Al-Maida', 'Al-Anam', 'Al-Araf', 'Al-Anfal', 'At-Tauba', 'Yunus', 'Hud', 'Yusuf', 'Ar-Rad', 'Ibrahim', 'Al-Hidschr', 'An-Nahl', 'Al-Isra', 'Al-Kahf', 'Maryam', 'Ta-Ha', 'Al-Anbiya', 'Al-Haddsch', 'Al-Muminun', 'An-Nur', 'Al-Furqan', 'Asch-Schuara', 'An-Naml', 'Al-Qasas', 'Al-Ankabut', 'Ar-Rum', 'Luqman', 'As-Sadschda', 'Al-Ahzab', 'Saba', 'Fatir', 'Ya-Sin', 'As-Saffat', 'Sad', 'Az-Zumar', 'Ghafir', 'Fussilat', 'Asch-Schura', 'Az-Zuchruf', 'Ad-Duchan', 'Al-Dschathiya', 'Al-Ahqaf', 'Muhammad', 'Al-Fath', 'Al-Hudschurat', 'Qaf', 'Adh-Dhariyat', 'At-Tur', 'An-Nadschm', 'Al-Qamar', 'Ar-Rahman', 'Al-Waqia', 'Al-Hadid', 'Al-Mudschadala', 'Al-Haschr', 'Al-Mumtahana', 'As-Saff', 'Al-Dschumua', 'Al-Munafiqun', 'At-Taghabun', 'At-Talaq', 'At-Tahrim', 'Al-Mulk', 'Al-Qalam', 'Al-Haqqa', 'Al-Maaridsch', 'Nuh', 'Al-Dschinn', 'Al-Muzzammil', 'Al-Muddaththir', 'Al-Qiyama', 'Al-Insan', 'Al-Mursalat', 'An-Naba', 'An-Naziat', 'Abasa', 'At-Takwir', 'Al-Infitar', 'Al-Mutaffifin', 'Al-Inschiqaq', 'Al-Burudsch', 'At-Tariq', 'Al-Ala', 'Al-Ghaschiya', 'Al-Fadschr', 'Al-Balad', 'Asch-Schams', 'Al-Lail', 'Ad-Duha', 'Asch-Scharh', 'At-Tin', 'Al-Alaq', 'Al-Qadr', 'Al-Bayyina', 'Az-Zalzala', 'Al-Adiyat', 'Al-Qaria', 'At-Takathur', 'Al-Asr', 'Al-Humaza', 'Al-Fil', 'Quraisch', 'Al-Maun', 'Al-Kauthar', 'Al-Kafirun', 'An-Nasr', 'Al-Masad', 'Al-Ichlas', 'Al-Falaq', 'An-Nas' );
}

/** Name der Sure (1–114) in der aktuellen Sprache; Deutsch mit Nummer. */
function ais_surah_name( int $s ): string {
	if ( $s < 1 || $s > 114 ) {
		return '';
	}
	if ( ais_is_ar() ) {
		return ais_surah_names_ar()[ $s - 1 ];
	}
	$n = ais_surah_names_de()[ $s - 1 ];
	if ( ais_is_en() ) {
		// Englische Umschrift aus der deutschen: Dsch → J, Sch → Sh, ch → kh (Al-Ichlas → Al-Ikhlas).
		$n = str_replace( array( 'ddsch', 'Dsch', 'dsch', 'Sch', 'sch', 'ch' ), array( 'jj', 'J', 'j', 'Sh', 'sh', 'kh' ), $n );
	}
	return $s . '. ' . $n;
}

/** Globale Versnummer (1–6236) zu Sure:Vers. */
function ais_global_ayah( int $surah, int $ayah ): int {
	static $offsets = null;
	if ( null === $offsets ) {
		$offsets = array();
		$sum     = 0;
		foreach ( ais_ayah_counts() as $i => $c ) {
			$offsets[ $i + 1 ] = $sum;
			$sum              += $c;
		}
	}
	return ( $offsets[ $surah ] ?? 0 ) + $ayah;
}

function ais_total_ayat(): int {
	return 6236;
}

/** Dschuz-Anfänge als [Sure, Vers]. */
function ais_juz_starts(): array {
	return array( array( 1, 1 ), array( 2, 142 ), array( 2, 253 ), array( 3, 93 ), array( 4, 24 ), array( 4, 148 ), array( 5, 82 ), array( 6, 111 ), array( 7, 88 ), array( 8, 41 ), array( 9, 93 ), array( 11, 6 ), array( 12, 53 ), array( 15, 1 ), array( 17, 1 ), array( 18, 75 ), array( 21, 1 ), array( 23, 1 ), array( 25, 21 ), array( 27, 56 ), array( 29, 46 ), array( 33, 31 ), array( 36, 28 ), array( 39, 32 ), array( 41, 47 ), array( 46, 1 ), array( 51, 31 ), array( 58, 1 ), array( 67, 1 ), array( 78, 1 ) );
}

/** Dschuz-Bereiche als [erste, letzte] globale Versnummer, Schlüssel 1–30. */
function ais_juz_ranges(): array {
	$starts = array();
	foreach ( ais_juz_starts() as $st ) {
		$starts[] = ais_global_ayah( $st[0], $st[1] );
	}
	$r = array();
	foreach ( $starts as $i => $g ) {
		$r[ $i + 1 ] = array( $g, isset( $starts[ $i + 1 ] ) ? $starts[ $i + 1 ] - 1 : ais_total_ayat() );
	}
	return $r;
}

/**
 * Bereiche [von, bis] zusammenführen und als sortierte, überschneidungsfreie Liste zurückgeben.
 */
function ais_merge_ranges( array $ranges ): array {
	usort(
		$ranges,
		static function ( $a, $b ) {
			return $a[0] <=> $b[0];
		}
	);
	$out = array();
	foreach ( $ranges as $r ) {
		if ( $out && $r[0] <= $out[ count( $out ) - 1 ][1] + 1 ) {
			$out[ count( $out ) - 1 ][1] = max( $out[ count( $out ) - 1 ][1], $r[1] );
		} else {
			$out[] = $r;
		}
	}
	return $out;
}

/** Anzahl der Verse aus zusammengeführten Bereichen innerhalb [lo, hi]. */
function ais_count_in( array $merged, int $lo, int $hi ): int {
	$n = 0;
	foreach ( $merged as $r ) {
		$a = max( $r[0], $lo );
		$b = min( $r[1], $hi );
		if ( $b >= $a ) {
			$n += $b - $a + 1;
		}
	}
	return $n;
}
