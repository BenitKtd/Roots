<?php
/* ===== Page profil : l'arbre pousse avec les quiz réussis du mois =====
   Codes courts à placer dans la page Profil (bloc « Code court » ou directement dans un titre) :
     [roots_stade]        le nom du stade (ex. « Jeune pousse »)
     [roots_arbre]        l'arbre dessiné, à mettre dans le grand groupe vert
     [roots_progression]  « 1 / 6 quiz réussis », la barre et le prochain stade
     [roots_mois]         le mois en cours (ex. « janvier »), pour « Biomes de [roots_mois] »
   Classes à ajouter dans l'éditeur (Avancé > Classe(s) CSS supplémentaire(s)) :
     sur le titre du stade : roots-stade (le texte du titre est remplacé, pas besoin de crochets)
     sur le titre des biomes : roots-mois (devient « Biomes de décembre », etc.)
     sur chaque image de biome : roots-biome roots-biome--amazonie (ou --borneo, etc.)
     sur le bouton Continuer : roots-continuer
   Pour tester un stade sans faire les quiz (équipe connectée seulement) : ajouter ?etape=3 à l'adresse.
*/

// Au cas où functions.php ne l'a pas : la version d'un fichier = sa date de modification
if ( ! function_exists( 'roots_version' ) ) {
	function roots_version( $fichier ) {
		return filemtime( get_stylesheet_directory() . $fichier );
	}
}

// Les 6 biomes, dans l'ordre de la page. La clé = le nom du fichier assets/quiz/<clé>.json
function roots_biomes() {
	return array(
		'amazonie'         => 'Amazonie',
		'borneo'           => 'Bornéo',
		'nouvelle-guinee'  => 'Nouvelle-Guinée',
		'taiga-siberienne' => 'Taïga Sibérienne',
		'mangroves'        => 'Mangroves',
		'bassin-du-congo'  => 'Bassin du Congo',
	);
}

// Un stade par nombre de quiz réussis (0 à 6)
function roots_stades() {
	return array( 'Graine', 'Jeune pousse', 'Pousse', 'Arbrisseau', 'Arbre intermédiaire', 'Grand arbre', 'Arbre complet' );
}

// Les biomes réussis ce mois-ci par le membre connecté, dans l'ordre où il les a réussis
function roots_reussis() {
	static $reussis = null; // calculé une seule fois par page
	if ( null !== $reussis ) {
		return $reussis;
	}

	// Mode test pour l'équipe : ?etape=3 fait comme si les 3 premiers biomes étaient réussis
	if ( isset( $_GET['etape'] ) && current_user_can( 'edit_posts' ) ) {
		$n = max( 0, min( 6, (int) $_GET['etape'] ) );
		return $reussis = array_slice( array_keys( roots_biomes() ), 0, $n );
	}

	if ( ! is_user_logged_in() ) {
		return $reussis = array();
	}
	$tout = get_user_meta( get_current_user_id(), 'roots_reussites', true );
	$mois = is_array( $tout ) ? ( $tout[ wp_date( 'Y-m' ) ] ?? array() ) : array();
	return $reussis = array_values( array_intersect( $mois, array_keys( roots_biomes() ) ) );
}

// L'adresse de la page du quiz d'un biome : la page qui contient [roots_quiz foret="<clé>"]
function roots_lien_quiz( $foret ) {
	static $liens = array();
	if ( ! isset( $liens[ $foret ] ) ) {
		global $wpdb;
		$id = $wpdb->get_var( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND post_content LIKE %s LIMIT 1",
			'%' . $wpdb->esc_like( 'foret="' . $foret . '"' ) . '%'
		) );
		$liens[ $foret ] = $id ? get_permalink( $id ) : home_url( '/quiz/' );
	}
	return $liens[ $foret ];
}

// L'adresse de la page Profil : la page qui contient [roots_arbre] (pour le bouton « Voir mon arbre » du quiz)
function roots_lien_profil() {
	global $wpdb;
	$id = $wpdb->get_var( $wpdb->prepare(
		"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND post_content LIKE %s LIMIT 1",
		'%' . $wpdb->esc_like( 'roots_arbre' ) . '%'
	) );
	return $id ? get_permalink( $id ) : home_url( '/profil/' );
}

// Le CSS et le JS du profil, chargés seulement quand la page en a besoin
function roots_profil_assets() {
	wp_enqueue_style( 'roots-profil', get_stylesheet_directory_uri() . '/assets/css/profil.css',
		array(), roots_version( '/assets/css/profil.css' ) );
	wp_enqueue_script( 'roots-profil', get_stylesheet_directory_uri() . '/assets/js/profil.js',
		array(), roots_version( '/assets/js/profil.js' ), array( 'strategy' => 'defer' ) );
}

/* ---------- Les codes courts ---------- */

add_shortcode( 'roots_stade', function () {
	return esc_html( roots_stades()[ count( roots_reussis() ) ] );
} );

add_shortcode( 'roots_mois', function () {
	return esc_html( wp_date( 'F' ) ); // en français si le site est en français
} );

add_shortcode( 'roots_arbre', function () {
	roots_profil_assets();
	$n     = count( roots_reussis() );
	$stade = roots_stades()[ $n ];
	// La boîte vide : profil.js y dessine l'arbre du bon stade
	$html  = '<div class="roots-arbre-profil" data-etape="' . $n . '" role="img" aria-label="' . esc_attr( 'Ton arbre, stade ' . $stade ) . '">';
	if ( $n > 0 ) {
		$html .= '<span class="roots-arbre-profil__badge" aria-hidden="true">ÉTAPE<b>' . $n . '/6</b></span>';
	}
	return $html . '</div>';
} );

add_shortcode( 'roots_progression', function () {
	roots_profil_assets();
	$n      = count( roots_reussis() );
	$stades = roots_stades();
	$suite  = $n < 6
		? 'Prochain stade : <b>' . esc_html( $stades[ $n + 1 ] ) . '</b>'
		: '<b>Ton arbre est complet !</b> Rendez-vous le mois prochain.';
	return '<div class="roots-progression">'
		. '<div class="roots-progression__barre" role="progressbar" aria-label="Quiz réussis ce mois-ci" aria-valuemin="0" aria-valuemax="6" aria-valuenow="' . $n . '">'
		. '<span style="width:' . round( $n / 6 * 100, 1 ) . '%"></span></div>'
		. '<p class="roots-progression__texte"><span><b>' . $n . '</b> / 6 quiz réussis</span><span>' . $suite . '</span></p>'
		. '</div>';
} );

/* ---------- Les blocs posés dans l'éditeur ---------- */

add_filter( 'render_block', function ( $html, $bloc ) {
	$classes = $bloc['attrs']['className'] ?? '';

	// Les images de biome : coche si réussi, pointillés si pas encore fait
	if ( 'core/image' === $bloc['blockName'] && preg_match( '/roots-biome--([a-z-]+)/', $classes, $m ) ) {
		$foret = $m[1];
		if ( ! isset( roots_biomes()[ $foret ] ) ) {
			return $html;
		}
		roots_profil_assets();
		$reussis = roots_reussis();
		$fait    = in_array( $foret, $reussis, true );
		$nouveau = $fait && end( $reussis ) === $foret; // le dernier réussi a droit à l'animation

		$p = new WP_HTML_Tag_Processor( $html );
		if ( $p->next_tag( 'figure' ) ) {
			$p->add_class( $fait ? 'is-fait' : 'is-a-faire' );
			if ( $nouveau ) {
				$p->add_class( 'is-nouveau' );
			}
			$html = $p->get_updated_html();
		}

		// On entoure l'image pour poser la coche dans son coin (et un lien vers le quiz s'il n'y en a pas)
		$coche = $fait ? '<span class="roots-biome__coche" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>' : '';
		$etat  = '<span class="screen-reader-text">' . ( $fait ? ' (réussi)' : ' (à faire)' ) . '</span>';
		$avant = '<span class="roots-biome__media">';
		$apres = $coche . '</span>';
		if ( false === strpos( $html, '<a ' ) ) {
			$avant = '<a class="roots-biome__media" href="' . esc_url( roots_lien_quiz( $foret ) ) . '">';
			$apres = $coche . $etat . '</a>';
		}
		return preg_replace( '/(<img[^>]*>)/', $avant . '$1' . $apres, $html, 1 );
	}

	// Les titres remplis tout seuls (sans crochets) : classe roots-stade ou roots-mois sur un titre
	if ( 'core/heading' === $bloc['blockName'] && preg_match( '/\broots-(stade|mois)\b/', $classes, $m ) ) {
		if ( 'stade' === $m[1] ) {
			$texte = roots_stades()[ count( roots_reussis() ) ];  // ex. « Jeune pousse »
		} else {
			$texte = 'Biomes de ' . wp_date( 'F' );                // ex. « Biomes de décembre »
		}
		return preg_replace( '/(<h[1-6][^>]*>).*?(<\/h[1-6]>)/s', '${1}' . esc_html( $texte ) . '${2}', $html, 1 );
	}

	// Le bouton Continuer : il mène au premier biome pas encore réussi
	if ( 'core/button' === $bloc['blockName'] && str_contains( $classes, 'roots-continuer' ) ) {
		$restants = array_diff( array_keys( roots_biomes() ), roots_reussis() );
		$p        = new WP_HTML_Tag_Processor( $html );
		if ( $p->next_tag( 'a' ) ) {
			$p->set_attribute( 'href', $restants ? roots_lien_quiz( reset( $restants ) ) : home_url( '/quiz/' ) );
			$html = $p->get_updated_html();
		}
	}

	return $html;
}, 10, 2 );

/* ---------- Enregistrer un quiz réussi ---------- */

// Sur une page de quiz ([roots_quiz] de Benit), un membre connecté reçoit reussite.js,
// qui repère l'écran de fin du quiz et envoie le biome réussi. Les fichiers du quiz ne sont pas modifiés.
add_filter( 'do_shortcode_tag', function ( $html, $code ) {
	if ( 'roots_quiz' === $code && '' !== $html && is_user_logged_in() ) {
		wp_enqueue_script( 'roots-reussite', get_stylesheet_directory_uri() . '/assets/js/reussite.js',
			array(), roots_version( '/assets/js/reussite.js' ), array( 'strategy' => 'defer' ) );
		if ( ! wp_scripts()->get_data( 'roots-reussite', 'before' ) ) {
			wp_add_inline_script( 'roots-reussite', 'window.rootsReussite = ' . wp_json_encode( array(
				'url'    => rest_url( 'roots/v1/reussite' ),
				'nonce'  => wp_create_nonce( 'wp_rest' ), // prouve que la demande vient bien du membre connecté
				'profil' => roots_lien_profil(),          // la page où l'arbre pousse (bouton « Voir mon arbre »)
			) ) . ';', 'before' );
		}
	}
	return $html;
}, 10, 2 );

// Adresse appelée par le quiz à la fin : POST /wp-json/roots/v1/reussite avec { foret: "amazonie" }
add_action( 'rest_api_init', function () {
	register_rest_route( 'roots/v1', '/reussite', array(
		'methods'             => 'POST',
		'permission_callback' => 'is_user_logged_in', // seulement un membre connecté
		'args'                => array(
			'foret' => array( 'required' => true, 'sanitize_callback' => 'sanitize_key' ),
		),
		'callback'            => function ( WP_REST_Request $requete ) {
			$foret = $requete['foret'];
			if ( ! isset( roots_biomes()[ $foret ] ) ) {
				return new WP_Error( 'roots_foret', 'Biome inconnu.', array( 'status' => 400 ) );
			}
			$id   = get_current_user_id();
			$tout = get_user_meta( $id, 'roots_reussites', true );
			$tout = is_array( $tout ) ? $tout : array();
			$mois = wp_date( 'Y-m' ); // un nouveau mois = un nouvel arbre
			$tout[ $mois ] = $tout[ $mois ] ?? array();
			if ( ! in_array( $foret, $tout[ $mois ], true ) ) {
				$tout[ $mois ][] = $foret;
				update_user_meta( $id, 'roots_reussites', $tout );
			}
			return array( 'reussis' => count( $tout[ $mois ] ) );
		},
	) );
} );
