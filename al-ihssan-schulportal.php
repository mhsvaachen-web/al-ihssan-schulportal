<?php
/**
 * Plugin Name: Al-Ihssan Schulportal
 * Description: Schulportal der Schule Ikrae (Arabisch- und Koranschule) der Moschee Al-Ihssan Aachen: Schulleitung, Lehrer, Schüler und Eltern mit eigenem Login. Klassen, Hifz-Fortschritt, Anwesenheit, Unterrichtstagebuch, Mitteilungen. Deutsch und Arabisch.
 * Version: 0.9.0
 * Author: MHSV Aachen e.V.
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Text Domain: ais
 * Update URI: https://github.com/mhsvaachen-web/al-ihssan-schulportal
 *
 * Datenschutz: Alle Daten bleiben in der eigenen WordPress-Datenbank (Server in Deutschland).
 * Keine externen Dienste, keine Tracking-Skripte. Seite ist noindex. Einzige Ausnahme: Update-Prüfung
 * bei GitHub (alle 6 Stunden, nur Versionsnummer abfragen), ohne Personendaten.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AIS_VERSION', '0.9.0' );
define( 'AIS_DB_VERSION', '8' );
define( 'AIS_FILE', __FILE__ );
define( 'AIS_DIR', __DIR__ );
define( 'AIS_URL', plugin_dir_url( __FILE__ ) );
define( 'AIS_SLUG', 'schulportal' );

require_once AIS_DIR . '/includes/i18n.php';
require_once AIS_DIR . '/includes/i18n-en.php';
require_once AIS_DIR . '/includes/quran.php';
require_once AIS_DIR . '/includes/install.php';
require_once AIS_DIR . '/includes/data.php';
require_once AIS_DIR . '/includes/mail.php';
require_once AIS_DIR . '/includes/invite-tools.php';
require_once AIS_DIR . '/includes/viewas.php';
require_once AIS_DIR . '/includes/pwa.php';
require_once AIS_DIR . '/includes/points.php';
require_once AIS_DIR . '/includes/applications.php';
require_once AIS_DIR . '/includes/tasks.php';
require_once AIS_DIR . '/includes/week.php';
require_once AIS_DIR . '/includes/surahs.php';
require_once AIS_DIR . '/includes/import.php';
require_once AIS_DIR . '/includes/dashboard.php';
require_once AIS_DIR . '/includes/overview.php';
require_once AIS_DIR . '/includes/profile.php';
require_once AIS_DIR . '/includes/actions.php';
require_once AIS_DIR . '/includes/views.php';
require_once AIS_DIR . '/includes/portal.php';
require_once AIS_DIR . '/includes/updater.php';

register_activation_hook( __FILE__, 'ais_activate' );
