<?php
/**
 * Page publique des textes relus par l'équipe (0.6.0) : code court [eco_ia_contributions].
 *
 * L'Assistant enregistre chaque texte « en attente de relecture » dans le menu
 * des textes reçus (nom réglable : Contributions, Annonces, Avis…). Seuls les
 * textes que l'équipe a relus et publiés apparaissent sur cette page.
 *
 * Attributs : nombre (30 par défaut, 100 au maximum), lien (adresse de la page
 * de rédaction, ex. « /deposer-une-annonce » : un bouton y mène).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Code court [eco_ia_contributions].
 *
 * @param array|string $atts Attributs du code court.
 * @return string
 */
function eco_ia_eq_page_contributions( $atts = array() ) {
	$atts   = shortcode_atts( array( 'nombre' => 30, 'lien' => '' ), (array) $atts, 'eco_ia_contributions' );
	$nombre = max( 1, min( 100, (int) $atts['nombre'] ) );
	$r      = eco_ia_eq_assistant_reglages();
	$nom    = (string) $r['nom_contributions'];
	wp_enqueue_style( 'eco-ia-ecologis', plugin_dir_url( ECO_IA_DIR . 'eco-ia.php' ) . 'assets/commun/eco-ia.css', array(), (string) filemtime( ECO_IA_DIR . 'assets/commun/eco-ia.css' ) );

	$html = '<div class="ecologis ecologis--fiches">';

	$lien = trim( (string) $atts['lien'] );
	if ( preg_match( '#^(https?://|/)#i', $lien ) ) {
		$url   = '/' === $lien[0] ? home_url( $lien ) : $lien;
		$html .= '<p><a class="ecologis__lien" href="' . esc_url( $url ) . '">' . eco_ia_eco_html( $r['titre'] ) . '</a></p>';
	}

	// Pour l'équipe (personnes qui peuvent relire) : où valider les textes en attente.
	if ( post_type_exists( eco_ia_eq_type_textes() ) && current_user_can( 'edit_others_posts' ) ) {
		$attente = (int) ( wp_count_posts( eco_ia_eq_type_textes() )->pending ?? 0 );
		$html   .= '<p class="ecologis__message ecologis__message--info">' . eco_ia_eco_html( 'Pour l’équipe : ' . $attente . ' texte(s) en attente de relecture. ' )
			. '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . eco_ia_eq_type_textes() . '&post_status=pending' ) ) . '">' . eco_ia_eco_html( 'Relire et publier' ) . '</a></p>';
	}

	$textes = get_posts(
		array(
			'post_type'   => eco_ia_eq_type_textes(),
			'post_status' => 'publish',
			'numberposts' => $nombre,
			'orderby'     => 'date',
			'order'       => 'DESC',
		)
	);
	if ( ! $textes ) {
		return $html . '<p>' . eco_ia_eco_html( 'Rien n’est publié pour le moment. Les textes apparaissent ici après la relecture de l’équipe.' ) . '</p></div>';
	}
	$html .= '<div class="ecologis__cartes">';
	foreach ( $textes as $t ) {
		$html .= '<article class="ecologis__carte"><h3>' . eco_ia_eco_html( get_the_title( $t ) ) . '</h3>'
			. '<p>' . nl2br( esc_html( wp_strip_all_tags( $t->post_content ) ) ) . '</p>'
			. '<p class="ecologis__petit">' . eco_ia_eco_html( 'Publié le ' . get_the_date( 'd/m/Y', $t ) . ' · relu par l’équipe' ) . '</p></article>';
	}
	return $html . '</div></div>';
}
add_shortcode( 'eco_ia_contributions', 'eco_ia_eq_page_contributions' );
