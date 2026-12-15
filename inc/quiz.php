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

	// La boîte vide, avec l'adresse du fichier de questions
	$url = get_stylesheet_directory_uri() . $fichier . '?ver=' . roots_version( $fichier );
	return '<div class="roots-quiz" data-questions="' . esc_url( $url ) . '"></div>';
} );
