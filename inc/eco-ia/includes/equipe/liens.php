<?php
/**
 * Contrôle des liens vers les pages du site (0.6.0).
 *
 * Les tableurs importés (colonne « page » du Coach, du Chatbot et de la Caméra),
 * la page Contact du Chatbot et la page Données personnelles renvoient vers des
 * pages du site. En haut de Réglages › Eco IA, on signale chaque adresse qui ne
 * mène à aucune page existante : le visiteur tomberait sur une erreur 404.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Une adresse mène-t-elle à une page de CE site ?
 *
 * @param string $adresse « /ma-page » ou « https://… ».
 * @return bool|null true : page trouvée ; false : introuvable ; null : lien externe, non vérifié.
 */
function eco_ia_eq_lien_existe( $adresse ) {
	$adresse = trim( (string) $adresse );
	if ( '' === $adresse ) {
		return null;
	}
	if ( '/' === $adresse[0] ) {
		$url = home_url( $adresse );
	} else {
		$hote = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( wp_parse_url( $adresse, PHP_URL_HOST ) !== $hote ) {
			return null; // autre site : on ne vérifie pas
		}
		$url = $adresse;
	}
	$chemin = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
	$base   = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	if ( $chemin === $base ) {
		return true; // page d'accueil
	}
	return url_to_postid( $url ) > 0;
}

/**
 * Les liens à vérifier, avec d'où ils viennent.
 *
 * @return array[] { origine, adresse }
 */
function eco_ia_eq_liens_a_verifier() {
	$liens  = array();
	$sources = array(
		'votre tableur « base » du Coach'          => eco_ia_eq_coach()['fiches'],
		'votre tableur « FAQ » du Chatbot'         => eco_ia_eq_chatbot()['fiches'],
		'votre tableur « catégories » de la Caméra' => eco_ia_eq_camera()['fiches'],
	);
	foreach ( $sources as $origine => $fiches ) {
		foreach ( (array) $fiches as $f ) {
			if ( ! empty( $f['actif'] ) && '' !== trim( (string) ( $f['page'] ?? '' ) ) ) {
				$titre   = trim( (string) ( $f['titre'] ?? '' ) );
				$liens[] = array(
					'origine' => 'colonne « page » de ' . $origine . ', fiche « ' . $f['id'] . ' »' . ( '' !== $titre ? ' (' . $titre . ')' : '' ),
					'adresse' => (string) $f['page'],
				);
			}
		}
	}
	if ( eco_ia_eq_chatbot()['fiches'] ) {
		$liens[] = array( 'origine' => 'votre réglage « page Contact » du Chatbot', 'adresse' => (string) eco_ia_eq_chatbot_reglages()['contact_page'] );
	}
	$liens[] = array( 'origine' => 'votre réglage « Page Données personnelles »', 'adresse' => (string) get_option( 'eco_ia_page_donnees', '' ) );
	return $liens;
}

/**
 * Le bloc « Liens vers vos pages », en haut de Réglages › Eco IA.
 */
function eco_ia_eq_liens_bloc() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$manquants = array();
	foreach ( eco_ia_eq_liens_a_verifier() as $l ) {
		if ( false === eco_ia_eq_lien_existe( $l['adresse'] ) ) {
			$manquants[] = $l;
		}
	}
	if ( ! $manquants ) {
		return;
	}
	?>
	<div class="notice notice-warning inline">
		<p><strong>Pages de votre site à créer (d'après vos tableurs et vos réglages)</strong></p>
		<p>Vos tableurs importés et vos réglages renvoient vers ces adresses, mais aucune page de votre site n'y répond encore : le visiteur tomberait sur une erreur 404. Pour chaque ligne, créez la page avec exactement cette adresse, ou corrigez votre tableur puis importez-le à nouveau.</p>
		<ul style="list-style: disc; margin-left: 2em;">
			<?php foreach ( $manquants as $l ) : ?>
				<li><code><?php echo esc_html( $l['adresse'] ); ?></code> · vient de <?php echo esc_html( $l['origine'] ); ?></li>
			<?php endforeach; ?>
		</ul>
		<p>Vérifiez aussi Réglages › Permaliens : « Titre de la publication ».</p>
	</div>
	<?php
}
add_action( 'eco_ia_reglages_avant', 'eco_ia_eq_liens_bloc', 1 );
