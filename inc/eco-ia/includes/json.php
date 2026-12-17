<?php
/**
 * Lecture du JSON renvoyé par le modèle.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extrait un objet JSON d'une réponse du modèle, même entourée de texte ou
 * de balises ```json.
 *
 * @param string $texte Réponse brute du modèle.
 * @return array|null Le tableau décodé, ou null si ce n'est pas du JSON valide.
 */
function eco_ia_extraire_json( $texte ) {
	$debut = strpos( $texte, '{' );
	$fin   = strrpos( $texte, '}' );
	if ( false === $debut || false === $fin || $fin <= $debut ) {
		return null;
	}
	$donnees = json_decode( substr( $texte, $debut, $fin - $debut + 1 ), true );
	return is_array( $donnees ) ? $donnees : null;
}
