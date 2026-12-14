<?php
/**
 * Title: Roots – À propos
 * Slug: roots/a-propos
 * Categories: text, featured
 * Description: Carte verte « qui, quoi et comment ? » qui chevauche une photo de forêt.
 */
?>
<!-- wp:group {"className":"roots-apropos","layout":{"type":"default"}} -->
<div class="wp-block-group roots-apropos">

	<!-- wp:image {"sizeSlug":"large","className":"roots-apropos__photo"} -->
	<figure class="wp-block-image size-large roots-apropos__photo"><img src="<?php echo esc_url( get_theme_file_uri( 'assets/img/foret.jpg' ) ); ?>" alt="Forêt de pins"/></figure>
	<!-- /wp:image -->

	<!-- wp:group {"className":"roots-apropos__carte","layout":{"type":"default"}} -->
	<div class="wp-block-group roots-apropos__carte">
		<!-- wp:heading -->
		<h2 class="wp-block-heading">Roots : qui, quoi et comment ?</h2>
		<!-- /wp:heading -->

		<!-- wp:paragraph -->
		<p>Nous sommes deux étudiants de l'ISFSC. Pour un projet scolaire, on a voulu rendre la déforestation mondiale plus facile à comprendre. En Belgique, environ 1 personne sur 10 se dit fortement touchée par l'éco-anxiété (UCLouvain, 2021) : Roots parle donc de la forêt autrement, sans menaces ni longs textes. Chaque mois, 6 nouveaux quiz t'attendent. Dès que tu en termines un, un arbre pousse sur ta page profil, et tu peux partager ton score sur les réseaux.</p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->

</div>
<!-- /wp:group -->
