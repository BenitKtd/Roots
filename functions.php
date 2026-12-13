<?php
add_action( 'wp_enqueue_scripts', function () {
  wp_enqueue_style( 'eco-style', get_stylesheet_uri(),
    array(), wp_get_theme()->get( 'Version' ) );
  wp_enqueue_script( 'eco-main',
    get_stylesheet_directory_uri() . '/assets/js/main.js',
    array(), wp_get_theme()->get( 'Version' ),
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
    array(), wp_get_theme()->get( 'Version' ) );
} );

// Le logo renvoie vers l'accueil du site (et plus vers wordpress.org)
add_filter( 'login_headerurl', fn() => home_url() );
add_filter( 'login_headertext', fn() => get_bloginfo( 'name' ) );
