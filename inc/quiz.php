<?php
// Le code court [roots_quiz foret="amazonie"] : place le quiz dans la page
add_shortcode( 'roots_quiz', function ( $atts ) {
	$atts  = shortcode_atts( array( 'foret' => 'amazonie' ), $atts );
	$foret = sanitize_key( $atts['foret'] );

	// Si le fichier de questions n'existe pas, on n'affiche rien
	$fichier = '/assets/quiz/' . $foret . '.json';
	if ( ! file_exists( get_stylesheet_directory() . $fichier ) ) {
		return '';
	}

	// Le JS et le CSS du quiz sont chargés seulement sur cette page
	wp_enqueue_style( 'roots-quiz', get_stylesheet_directory_uri() . '/assets/css/quiz.css',
		array(), roots_version( '/assets/css/quiz.css' ) );
	wp_enqueue_script( 'roots-quiz', get_stylesheet_directory_uri() . '/assets/js/quiz.js',
		array(), roots_version( '/assets/js/quiz.js' ), array( 'strategy' => 'defer' ) );

	// Membre connecté : un quiz réussi est enregistré pour faire pousser son arbre (voir inc/profil.php)
	if ( is_user_logged_in() ) {
		wp_enqueue_script( 'roots-reussite', get_stylesheet_directory_uri() . '/assets/js/reussite.js',
			array(), roots_version( '/assets/js/reussite.js' ), array( 'strategy' => 'defer' ) );
		wp_add_inline_script( 'roots-reussite', 'window.rootsReussite = ' . wp_json_encode( array(
			'url'    => rest_url( 'roots/v1/reussite' ),
			'nonce'  => wp_create_nonce( 'wp_rest' ), // prouve que la demande vient bien du membre connecté
			'profil' => roots_lien_profil(),          // la page où l'arbre pousse (bouton « Voir mon arbre »)
		) ) . ';', 'before' );
	}

	// La boîte vide, avec l'adresse du fichier de questions et le nom de la forêt
	$url = get_stylesheet_directory_uri() . $fichier . '?ver=' . roots_version( $fichier );
	return '<div class="roots-quiz" data-foret="' . esc_attr( $foret ) . '" data-questions="' . esc_url( $url ) . '"></div>';
} );
