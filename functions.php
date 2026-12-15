<?php
// Version = date de modification du fichier : le navigateur recharge dès que le fichier change
function roots_version( $fichier ) {
	return filemtime( get_stylesheet_directory() . $fichier );
}

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'eco-style', get_stylesheet_uri(),
		array(), roots_version( '/style.css' ) );
	wp_enqueue_script( 'eco-main',
		get_stylesheet_directory_uri() . '/assets/js/main.js',
		array(), roots_version( '/assets/js/main.js' ),
		array( 'strategy' => 'defer' ) );
} );

// Charger aussi style.css dans l'éditeur, pour voir le même rendu en modifiant les pages
add_action( 'after_setup_theme', function () {
  add_editor_style( 'style.css' );
} );

// Charger un CSS spécial pour les pages de connexion / inscription
add_action( 'login_enqueue_scripts', function () {
	wp_enqueue_style( 'roots-login',
		get_stylesheet_directory_uri() . '/assets/css/login.css',
		array(), roots_version( '/assets/css/login.css' ) );
} );

// Le logo renvoie vers l'accueil du site (et plus vers wordpress.org)
add_filter( 'login_headerurl', fn() => home_url() );
add_filter( 'login_headertext', fn() => get_bloginfo( 'name' ) );

// Traduit les textes de Profile Builder qui n'ont pas de version française
add_filter( 'gettext', function ( $traduction, $texte, $domaine ) {
	if ( 'profile-builder' !== $domaine ) {
		return $traduction;
	}
	$textes = array(
		'Register'                                            => 'Créer mon compte',
		'There was an error in the submitted form'            => 'Le formulaire contient une erreur.',
		'This field is required'                              => 'Ce champ est obligatoire.',
		'This email is already in use.'                       => 'Cette adresse e-mail est déjà utilisée.',
		'Please try a different one!'                         => 'Essaie avec une autre adresse.',
		'You must enter a valid email address.'               => 'Entre une adresse e-mail valide.',
		'The email you entered is not a valid email address.' => 'Cette adresse e-mail n\'est pas valide.',
	);
	return $textes[ $texte ] ?? $traduction; // le texte traduit s'il est dans la liste, sinon l'original
}, 10, 3 );

// Pop-up : on se connecte par e-mail, donc le libellé le dit simplement
add_filter( 'login_form_defaults', function ( $args ) {
	$args['label_username'] = 'Adresse e-mail';
	return $args;
} );

// La barre d'administration est réservée à l'équipe : les visiteurs inscrits ne la voient pas
add_filter( 'show_admin_bar', function ( $afficher ) {
	return current_user_can( 'edit_posts' ) ? $afficher : false;
} );

// Le quiz : code court [roots_quiz] (voir inc/quiz.php)
require get_stylesheet_directory() . '/inc/quiz.php';

// La page profil : codes courts [roots_arbre], [roots_stade], [roots_progression], [roots_mois] (voir inc/profil.php)
require get_stylesheet_directory() . '/inc/profil.php';
