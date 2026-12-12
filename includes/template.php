<?php
/**
 * Seitenvorlage des Schulportals: Kopf und Fuß kommen vom Theme, der Inhalt vom Plugin.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
get_header();
?>
<main id="main" class="page ais">
	<div class="page__head ais-head">
		<div class="wrap">
			<p class="page__eyebrow"><?php ais_e( 'school' ); ?></p>
			<h1><?php ais_e( 'portal' ); ?></h1>
			<p class="ais-head__lead"><?php ais_e( 'portal_lead' ); ?></p>
		</div>
	</div>
	<div class="wrap ais-wrap">
		<?php ais_render(); ?>
	</div>
</main>
<?php
get_footer();
