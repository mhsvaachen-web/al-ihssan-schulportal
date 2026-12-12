<?php
/**
 * 0.6.3 Auto-Update: neue Versionen kommen aus einem privaten GitHub-Repository (Releases mit Zip).
 * Öffentliches Repository: kein Schlüssel nötig. Privates Repository: einmalig ein Lese-Schlüssel (Fine-grained Token,
 * nur „Contents: Read-only“ für dieses eine Repository) unter WP-Admin → Einstellungen → Schulportal-Updates. Danach erscheint jede neue Version als normales
 * Plugin-Update (auf Wunsch automatisch). Der Schlüssel liegt nur in der Datenbank, nie im Code.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const AIS_GH_REPO = 'mhsvaachen-web/al-ihssan-schulportal';

function ais_gh_token(): string {
	return trim( (string) get_option( 'ais_gh_token', '' ) );
}

/** Anfrage-Kopfzeilen; den Schlüssel nur senden, wenn einer hinterlegt ist. */
function ais_gh_headers( string $accept ): array {
	$h = array(
		'Accept'               => $accept,
		'X-GitHub-Api-Version' => '2022-11-28',
		'User-Agent'           => 'al-ihssan-schulportal',
	);
	if ( '' !== ais_gh_token() ) {
		$h['Authorization'] = 'Bearer ' . ais_gh_token();
	}
	return $h;
}

function ais_gh_basename(): string {
	return plugin_basename( AIS_FILE );
}

/**
 * Neueste Version = Versionsnummer im Plugin-Kopf auf dem Zweig „main“ (6 Stunden zwischengespeichert).
 * Paket = Zip des Zweigs „main“. Auf „main“ landen nur fertige, geprüfte Versionen.
 * Rückgabe: ['version','zip','notes','url'] oder null.
 */
function ais_gh_latest( bool $fresh = false ): ?array {
	$token  = ais_gh_token();
	$cached = get_site_transient( 'ais_gh_latest' );
	if ( ! $fresh && is_array( $cached ) ) {
		return $cached['version'] ? $cached : null;
	}
	$base = 'https://api.github.com/repos/' . AIS_GH_REPO;
	$res  = wp_remote_get( $base . '/contents/al-ihssan-schulportal.php?ref=main', array( 'timeout' => 15, 'headers' => ais_gh_headers( 'application/vnd.github.raw' ) ) );
	$code = (int) wp_remote_retrieve_response_code( $res );
	$out  = array( 'version' => '', 'zip' => '', 'notes' => '', 'url' => 'https://github.com/' . AIS_GH_REPO, 'error' => '' );
	if ( is_wp_error( $res ) ) {
		$out['error'] = $res->get_error_message();
	} elseif ( 200 !== $code ) {
		$out['error'] = 'HTTP ' . $code . ( 404 === $code && '' === $token ? ' (privates Repository? Dann Schlüssel eintragen)' : '' );
	} elseif ( preg_match( '/^[ \t\/*#@]*Version:\s*([0-9][0-9.]*)/mi', (string) wp_remote_retrieve_body( $res ), $m ) ) {
		$out['version'] = $m[1];
		$out['zip']     = $base . '/zipball/main';
		$log            = wp_remote_get( $base . '/contents/LIES-MICH.txt?ref=main', array( 'timeout' => 15, 'headers' => ais_gh_headers( 'application/vnd.github.raw' ) ) );
		if ( 200 === (int) wp_remote_retrieve_response_code( $log ) && preg_match( '/^' . preg_quote( $m[1], '/' ) . ' –.*?(?=^\d+\.\d+\.\d+ –|\z)/msu', (string) wp_remote_retrieve_body( $log ), $n ) ) {
			$out['notes'] = trim( $n[0] );
		}
	} else {
		$out['error'] = 'Version nicht gefunden';
	}
	update_option( 'ais_gh_status', array( 'time' => time(), 'error' => $out['error'], 'version' => $out['version'] ), false );
	set_site_transient( 'ais_gh_latest', $out, $out['error'] ? HOUR_IN_SECONDS : 6 * HOUR_IN_SECONDS );
	return $out['version'] ? $out : null;
}

/** Update in die normale WordPress-Update-Liste eintragen. */
add_filter(
	'pre_set_site_transient_update_plugins',
	static function ( $t ) {
		if ( ! is_object( $t ) ) {
			return $t;
		}
		$r = ais_gh_latest();
		if ( ! $r ) {
			return $t;
		}
		$item = (object) array(
			'id'          => AIS_GH_REPO,
			'slug'        => 'al-ihssan-schulportal',
			'plugin'      => ais_gh_basename(),
			'new_version' => $r['version'],
			'url'         => home_url( '/schulportal/' ),
			'package'     => $r['zip'],
			'icons'       => array(),
			'tested'      => get_bloginfo( 'version' ),
		);
		if ( version_compare( $r['version'], AIS_VERSION, '>' ) ) {
			$t->response[ ais_gh_basename() ] = $item;
		} else {
			unset( $t->response[ ais_gh_basename() ] );
			$t->no_update[ ais_gh_basename() ] = $item;
		}
		return $t;
	}
);

/** Zip selbst laden: erst (ggf. mit Schlüssel) die Weiterleitung holen, dann ohne Schlüssel herunterladen. */
add_filter(
	'upgrader_pre_download',
	static function ( $reply, $package ) {
		if ( ! is_string( $package ) || 'https://api.github.com/repos/' . AIS_GH_REPO . '/zipball/main' !== $package ) {
			return $reply;
		}
		$res = wp_remote_get(
			$package,
			array(
				'timeout'     => 30,
				'redirection' => 0,
				'headers'     => ais_gh_headers( 'application/vnd.github+json' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$loc = wp_remote_retrieve_header( $res, 'location' );
		if ( ! $loc ) {
			return new WP_Error( 'ais_gh', 'GitHub-Download fehlgeschlagen (HTTP ' . (int) wp_remote_retrieve_response_code( $res ) . '). Schlüssel prüfen.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		return download_url( is_array( $loc ) ? end( $loc ) : $loc, 300 );
	},
	10,
	2
);

/** GitHub-Zip enthält den Ordner „inhaber-repo-abc123“ → in „al-ihssan-schulportal“ umbenennen, sonst entstünde ein zweites Plugin. */
add_filter(
	'upgrader_source_selection',
	static function ( $source, $remote_source, $upgrader, $extra = array() ) {
		if ( is_wp_error( $source ) || ( $extra['plugin'] ?? '' ) !== ais_gh_basename() ) {
			return $source;
		}
		$want = trailingslashit( $remote_source ) . 'al-ihssan-schulportal/';
		if ( untrailingslashit( $source ) === untrailingslashit( $want ) ) {
			return $source;
		}
		if ( ! file_exists( trailingslashit( $source ) . 'al-ihssan-schulportal.php' ) ) {
			return new WP_Error( 'ais_gh_pkg', 'Update-Paket unvollständig.' );
		}
		global $wp_filesystem;
		return $wp_filesystem && $wp_filesystem->move( $source, $want, true ) ? $want : new WP_Error( 'ais_gh_move', 'Update-Ordner konnte nicht umbenannt werden.' );
	},
	10,
	4
);

/** Fenster „Details ansehen“ in der Plugin-Liste. */
add_filter(
	'plugins_api',
	static function ( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || 'al-ihssan-schulportal' !== ( $args->slug ?? '' ) ) {
			return $res;
		}
		$r = ais_gh_latest();
		return (object) array(
			'name'          => 'Al-Ihssan Schulportal',
			'slug'          => 'al-ihssan-schulportal',
			'version'       => $r ? $r['version'] : AIS_VERSION,
			'author'        => 'MHSV Aachen e.V.',
			'requires'      => '6.0',
			'tested'        => get_bloginfo( 'version' ),
			'sections'      => array( 'changelog' => $r ? nl2br( esc_html( $r['notes'] ) ) : '' ),
			'download_link' => $r ? $r['zip'] : '',
		);
	},
	10,
	3
);

/* ---------- Einstellungsseite (nur Admins) ---------- */

add_action(
	'admin_menu',
	static function () {
		add_options_page( 'Schulportal-Updates', 'Schulportal-Updates', 'manage_options', 'ais-updates', 'ais_gh_settings_page' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( AIS_FILE ),
	static function ( $links ) {
		$links[] = '<a href="' . esc_url( admin_url( 'options-general.php?page=ais-updates' ) ) . '">Updates</a>';
		return $links;
	},
	20
);

add_action(
	'admin_post_ais_gh_save',
	static function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'ais_gh_save' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		if ( isset( $_POST['ais_gh_token'] ) && '' !== trim( (string) wp_unslash( $_POST['ais_gh_token'] ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			update_option( 'ais_gh_token', preg_replace( '/[^A-Za-z0-9_]/', '', (string) wp_unslash( $_POST['ais_gh_token'] ) ), false ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}
		if ( ! empty( $_POST['ais_gh_delete'] ) ) {
			delete_option( 'ais_gh_token' );
		}
		delete_site_transient( 'ais_gh_latest' );
		ais_gh_latest( true );
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		wp_safe_redirect( admin_url( 'options-general.php?page=ais-updates&done=1' ) );
		exit;
	}
);

function ais_gh_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$has = '' !== ais_gh_token();
	$st  = (array) get_option( 'ais_gh_status', array() );
	echo '<div class="wrap"><h1>Schulportal-Updates</h1>';
	echo '<p>Installiert: <strong>' . esc_html( AIS_VERSION ) . '</strong>';
	if ( ! empty( $st['time'] ) ) {
		echo ' · Zuletzt geprüft: ' . esc_html( wp_date( 'd.m.Y H:i', (int) $st['time'] ) );
		if ( ! empty( $st['error'] ) ) {
			echo ' · <span style="color:#b3261e">Fehler: ' . esc_html( $st['error'] ) . ( false !== strpos( (string) $st['error'], '401' ) || false !== strpos( (string) $st['error'], '404' ) ? ' (Schlüssel falsch, abgelaufen oder ohne Zugriff auf das Repository)' : '' ) . '</span>';
		} elseif ( ! empty( $st['version'] ) ) {
			echo ' · Neueste Version: <strong>' . esc_html( $st['version'] ) . '</strong>';
			echo version_compare( (string) $st['version'], AIS_VERSION, '>' ) ? ' → <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">jetzt unter Plugins aktualisieren</a>' : ' ✓ aktuell';
		}
	}
	echo '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ais_gh_save">';
	wp_nonce_field( 'ais_gh_save' );
	echo '<table class="form-table"><tr><th scope="row"><label for="ais_gh_token">GitHub-Schlüssel</label></th><td>';
	echo '<input type="password" id="ais_gh_token" name="ais_gh_token" class="regular-text" autocomplete="off" placeholder="' . ( $has ? '•••••••• (gespeichert)' : 'github_pat_…' ) . '">';
	echo '<p class="description">Nur nötig, wenn das Repository ' . esc_html( AIS_GH_REPO ) . ' privat ist. Nur lesen, nur für dieses Repository. Der Schlüssel wird nie angezeigt.</p>';
	if ( $has ) {
		echo '<p><label><input type="checkbox" name="ais_gh_delete" value="1"> Schlüssel löschen</label></p>';
	}
	echo '</td></tr></table>';
	submit_button( $has ? 'Speichern und jetzt nach Updates suchen' : 'Speichern' );
	echo '</form>';
	echo '<p>Automatisch aktualisieren: WP-Admin → Plugins → bei „Al-Ihssan Schulportal“ rechts auf „Enable auto-updates“ (Automatische Aktualisierungen aktivieren) klicken.</p></div>';
}
