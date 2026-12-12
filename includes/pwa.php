<?php
/**
 * Web-App (PWA): Das Schulportal lässt sich auf iPhone und Android wie eine App auf den Home-Bildschirm legen.
 * - Manifest je Sprache: /?ais_pwa=manifest&lang=de|ar|en
 * - Service Worker: /?ais_pwa=sw (nur Offline-Hinweis, speichert KEINE Portaldaten auf dem Gerät)
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Pfad der Portalseite in einer Sprache, z. B. /schulportal/ bzw. /ar/schulportal/. */
function ais_portal_path( string $lang ): string {
	$p = (string) wp_parse_url( ais_portal_url_lang( $lang ), PHP_URL_PATH );
	return '' !== $p ? trailingslashit( $p ) : '/';
}

add_action(
	'init',
	static function () {
		$what = isset( $_GET['ais_pwa'] ) ? sanitize_key( $_GET['ais_pwa'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'manifest' === $what ) {
			$l = isset( $_GET['lang'] ) ? sanitize_key( $_GET['lang'] ) : 'de'; // phpcs:ignore WordPress.Security.NonceVerification
			ais_pwa_manifest( in_array( $l, array( 'ar', 'en' ), true ) ? $l : 'de' );
		} elseif ( 'sw' === $what ) {
			ais_pwa_sw();
		}
	},
	1
);

function ais_pwa_manifest( string $lang ): void {
	$ar    = 'ar' === $lang;
	$en    = 'en' === $lang;
	$path  = ais_portal_path( $lang );
	$icons = AIS_URL . 'assets/icons/';
	$m     = array(
		'id'               => $path,
		'name'             => $ar ? 'مدرسة اقرأ – بوابة المدرسة' : ( $en ? 'Ikrae School – School portal' : 'Schule Ikrae – Schulportal' ),
		'short_name'       => $ar ? 'مدرسة اقرأ' : ( $en ? 'Ikrae School' : 'Schule Ikrae' ),
		'description'      => $ar ? 'بوابة مدرسة اقرأ بمسجد الإحسان في آخن: الحضور والحفظ والواجبات.' : ( $en ? 'School portal of Ikrae School, Al-Ihssan Mosque Aachen: attendance, Hifz and homework.' : 'Schulportal der Schule Ikrae, Moschee Al-Ihssan Aachen: Anwesenheit, Hifz und Hausaufgaben.' ),
		'lang'             => $lang,
		'dir'              => $ar ? 'rtl' : 'ltr',
		'start_url'        => $path . '?app=1',
		'scope'            => $path,
		'display'          => 'standalone',
		'orientation'      => 'portrait',
		'background_color' => '#fafaf7',
		'theme_color'      => '#16355a',
		'icons'            => array(
			array( 'src' => $icons . 'icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any' ),
			array( 'src' => $icons . 'icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any' ),
			array( 'src' => $icons . 'icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable' ),
		),
	);
	nocache_headers();
	header( 'Content-Type: application/manifest+json; charset=utf-8' );
	echo wp_json_encode( $m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
	exit;
}

function ais_pwa_sw(): void {
	$offline = '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline</title>'
		. '<style>body{margin:0;font-family:system-ui,sans-serif;background:#fafaf7;color:#172230;display:grid;place-items:center;min-height:100vh;text-align:center}main{padding:32px;max-width:420px}h1{color:#16355a;font-size:1.4rem}p{line-height:1.6}button{margin-top:12px;min-height:48px;padding:0 28px;border-radius:999px;border:0;background:#16355a;color:#fff;font-weight:700;font-size:1rem}hr{border:0;border-top:1px solid #dce2ea;margin:24px 0}</style></head><body><main>'
		. '<h1>Keine Internetverbindung</h1><p>Das Schulportal braucht Internet. Bitte prüfe Deine Verbindung und versuche es noch einmal.</p><hr>'
		. '<h1 lang="en">No internet connection</h1><p lang="en">The school portal needs the internet. Please check your connection and try again.</p><hr>'
		. '<h1 dir="rtl" lang="ar">لا يوجد اتصال بالإنترنت</h1><p dir="rtl" lang="ar">تحتاج بوابة المدرسة إلى الإنترنت. يرجى التحقق من الاتصال والمحاولة مرة أخرى.</p>'
		. '<button onclick="location.reload()">Erneut versuchen · Try again · إعادة المحاولة</button></main></body></html>';
	nocache_headers();
	header( 'Content-Type: application/javascript; charset=utf-8' );
	header( 'Service-Worker-Allowed: /' );
	?>
/* Al-Ihssan Schulportal – Service Worker <?php echo esc_js( AIS_VERSION ); ?>. Speichert keine Seiten (Datenschutz), zeigt nur offline einen Hinweis. */
const OFFLINE = <?php echo wp_json_encode( $offline, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); ?>;
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', (e) => {
	if (e.request.mode !== 'navigate') { return; }
	e.respondWith(fetch(e.request).catch(() => new Response(OFFLINE, { headers: { 'Content-Type': 'text/html; charset=utf-8' } })));
});
	<?php
	exit;
}

/** Kopfzeilen für App-Symbol, Farbe und Manifest – nur auf der Portalseite. */
add_action(
	'wp_head',
	static function () {
		if ( ! ais_is_portal() ) {
			return;
		}
		$lang = ais_lang();
		echo '<link rel="manifest" href="' . esc_url( home_url( '/?ais_pwa=manifest&lang=' . $lang ) ) . '">' . "\n";
		echo '<meta name="theme-color" content="#16355a">' . "\n";
		echo '<meta name="mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-status-bar-style" content="default">' . "\n";
		echo '<meta name="apple-mobile-web-app-title" content="' . esc_attr( ais_t( 'school' ) ) . '">' . "\n";
		echo '<link rel="apple-touch-icon" href="' . esc_url( AIS_URL . 'assets/icons/apple-touch-icon.png' ) . '">' . "\n";
	},
	2
);

/** Hinweis „Als App installieren“ (per Skript eingeblendet, nur wenn noch nicht als App geöffnet). */
function ais_install_hint(): void {
	$share = '<svg class="ais-ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M8 7l4-4 4 4"/><path d="M6 11H5a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-8a1 1 0 0 0-1-1h-1"/></svg>';
	$dots  = '<b aria-hidden="true">⋮</b>';
	?>
	<section class="ais-card ais-install" data-ais-install hidden aria-labelledby="ais-install-h">
		<img class="ais-install__icon" src="<?php echo esc_url( AIS_URL . 'assets/icons/icon-192.png' ); ?>" alt="" width="56" height="56">
		<div class="ais-install__body">
			<h2 id="ais-install-h"><?php ais_e( 'app_title' ); ?></h2>
			<p class="ais-muted"><?php ais_e( 'app_lead' ); ?></p>
		</div>
		<ol class="ais-install__steps" data-os="ios" hidden>
			<li><span><?php echo sprintf( esc_html( ais_t( 'app_ios_1' ) ), $share ); // phpcs:ignore WordPress.Security.EscapeOutput -- Text escaped, SVG fest im Code. ?></span></li>
			<li><span><?php ais_e( 'app_ios_2' ); ?></span></li>
			<li><span><?php ais_e( 'app_ios_3' ); ?></span></li>
		</ol>
		<ol class="ais-install__steps" data-os="android" hidden>
			<li><span><?php echo sprintf( esc_html( ais_t( 'app_and_1' ) ), $dots ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span></li>
			<li><span><?php ais_e( 'app_and_2' ); ?></span></li>
		</ol>
		<div class="ais-actions ais-install__actions">
			<button type="button" class="btn btn--petrol btn--sm" data-ais-install-btn hidden><?php ais_e( 'app_install' ); ?></button>
			<button type="button" class="ais-link" data-ais-install-later><?php ais_e( 'app_later' ); ?></button>
		</div>
	</section>
	<?php
}
