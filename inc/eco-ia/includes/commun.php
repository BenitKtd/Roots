<?php
/**
 * Outils communs aux fonctionnalités des équipes (et à la démo du cours, quand elle est présente).
 *
 * Typographie française, texte sûr pour le HTML, dates à la belge, boutons radio,
 * jeton des pages du site, messages de photo refusée. Les noms commencent par
 * eco_ia_eco_ pour des raisons historiques : ces fonctions viennent de la démo.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Typographie française : espace insécable avant : ; ! ? et à l'intérieur
 * des guillemets « ».
 *
 * @param mixed $valeur Texte, ou tableau de textes.
 * @return mixed
 */
function eco_ia_eco_typo( $valeur ) {
	if ( is_array( $valeur ) ) {
		return array_map( 'eco_ia_eco_typo', $valeur );
	}
	if ( ! is_string( $valeur ) ) {
		return $valeur;
	}
	return strtr(
		$valeur,
		array(
			' :' => "\u{00A0}:",
			' ;' => "\u{202F};",
			' !' => "\u{202F}!",
			' ?' => "\u{202F}?",
			'« ' => "«\u{00A0}",
			' »' => "\u{00A0}»",
		)
	);
}

/**
 * Texte sûr pour le HTML, avec la typographie française.
 *
 * @param string $texte Texte.
 * @return string
 */
function eco_ia_eco_html( $texte ) {
	return esc_html( eco_ia_eco_typo( (string) $texte ) );
}

/**
 * Dates à la belge pour l'affichage : 2026-11-12 devient 12/11/2026.
 * Seules les dates valides sont changées ; le reste du texte ne bouge pas.
 * Sert aussi aux observations déjà enregistrées avec la date au format 2026-11-12.
 *
 * @param string $texte Texte qui peut contenir des dates AAAA-MM-JJ.
 * @return string
 */
function eco_ia_eco_date_fr( $texte ) {
	return (string) preg_replace_callback(
		'/(?<![\d-])(\d{4})-(\d{2})-(\d{2})(?![\d-])/',
		function ( $m ) {
			return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $m[3] . '/' . $m[2] . '/' . $m[1] : $m[0];
		},
		(string) $texte
	);
}

/**
 * Une série de boutons radio pour une question fermée.
 *
 * @param array $question { cle, question, choix }.
 * @return string
 */
function eco_ia_eco_radios( $question ) {
	$html = '<fieldset class="ecologis__question"><legend>' . eco_ia_eco_html( $question['question'] ) . '</legend>';
	foreach ( $question['choix'] as $choix ) {
		$html .= '<label><input type="radio" name="' . esc_attr( $question['cle'] ) . '" value="' . esc_attr( $choix['valeur'] ) . '" required /> '
			. eco_ia_eco_html( $choix['libelle'] ) . '</label>';
	}
	return $html . '</fieldset>';
}

/**
 * Qui voit le bouton de démonstration ? Les personnes connectées seulement,
 * comme le bouton « Avec l'IA / Sans IA » du contrat commun : le visiteur
 * ordinaire n'a pas à choisir. (Le filtre eco_ia_eco_bascule_visible sert aux tests.)
 *
 * @return bool
 */
function eco_ia_eco_bascule_visible() {
	$visible = function_exists( 'is_user_logged_in' ) && is_user_logged_in();
	return (bool) ( function_exists( 'apply_filters' ) ? apply_filters( 'eco_ia_eco_bascule_visible', $visible ) : $visible );
}

/**
 * Seule une page du site (qui a reçu le jeton) peut appeler la route.
 *
 * @param WP_REST_Request $requete La requête.
 * @return true|WP_Error
 */
function eco_ia_eco_jeton( $requete ) {
	if ( wp_verify_nonce( (string) $requete->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
		return true;
	}
	return new WP_Error( 'eco_page_expiree', 'La page a expiré. Rechargez-la pour continuer.', array( 'status' => 403 ) );
}

/**
 * Photo refusée : un code et un message par cause, pour que la personne
 * sache pourquoi et quoi faire (contrat IA commun, § 7).
 *
 * @param string $cause absente, trop_lourde ou format.
 * @return WP_Error
 */
function eco_ia_eco_erreur_photo( $cause ) {
	// Les messages de la démo, quand elle est présente ; sinon les textes par défaut ci-dessous.
	$messages = function_exists( 'eco_ia_eco_donnees' ) ? (array) ( eco_ia_eco_donnees( 'camera' )['messages'] ?? array() ) : array();
	$causes   = array(
		'trop_lourde' => array( 'eco_photo_poids', 'poids_refuse', 'Cette photo dépasse 4 Mo. Choisissez une photo plus légère.' ),
		'format'      => array( 'eco_photo_format', 'format_refuse', 'Ce format n\'est pas accepté. Choisissez une photo JPEG ou PNG.' ),
		'absente'     => array( 'eco_photo_absente', 'photo_refusee', 'Votre photo n\'a pas pu être envoyée. Essayez avec une autre photo.' ),
	);
	list( $code, $cle, $defaut ) = $causes[ $cause ] ?? $causes['absente'];
	return new WP_Error( $code, eco_ia_eco_typo( (string) ( $messages[ $cle ] ?? $defaut ) ), array( 'status' => 400 ) );
}
