<?php
/**
 * Appel au modèle, par le client IA de WordPress (7.0 et suivants).
 *
 * La clé d'API est gérée par WordPress dans Réglages › Connecteurs : ce code
 * ne la voit jamais. Toute panne (pas de fournisseur, quota, réseau) renvoie
 * null, et le thème sert alors son plan B.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Envoie une consigne au modèle et renvoie son texte.
 *
 * @param string $systeme    Rôle et règles du modèle.
 * @param string $consigne   Demande, avec les données à traiter.
 * @param int    $max_tokens Longueur maximale de la réponse.
 * @param array  $options    Facultatif : 'image' (data URI d'une photo déjà
 *                           contrôlée), 'delai' (secondes avant abandon),
 *                           'modele' (identifiant préféré), 'options_modele'
 *                           (options envoyées telles quelles au fournisseur,
 *                           par exemple pour couper la réflexion).
 * @return string|null Le texte, ou null si l'IA n'a pas répondu.
 */
function eco_ia_appeler( $systeme, $consigne, $max_tokens = 400, $options = array() ) {
	if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
		return null;
	}

	try {
		$prompt = wp_ai_client_prompt( $consigne )
			->using_system_instruction( $systeme )
			->using_max_tokens( (int) $max_tokens );

		if ( ! empty( $options['image'] ) ) {
			$prompt = $prompt->with_file( (string) $options['image'] );
		}

		// Au-delà du délai, on abandonne : la page sert le plan B.
		if ( ! empty( $options['delai'] ) && class_exists( 'WordPress\AiClient\Providers\Http\DTO\RequestOptions' ) ) {
			$requete = new WordPress\AiClient\Providers\Http\DTO\RequestOptions();
			$requete->setTimeout( (float) $options['delai'] );
			$prompt = $prompt->using_request_options( $requete );
		}

		if ( ! empty( $options['modele'] ) ) {
			$prompt = $prompt->using_model_preference( (string) $options['modele'] );
		}
		if ( ! empty( $options['options_modele'] ) && class_exists( 'WordPress\AiClient\Providers\Models\DTO\ModelConfig' ) ) {
			$config = new WordPress\AiClient\Providers\Models\DTO\ModelConfig();
			$config->setCustomOptions( (array) $options['options_modele'] );
			$prompt = $prompt->using_model_config( $config );
		}

		if ( ! $prompt->is_supported_for_text_generation() ) {
			return null;
		}

		$texte = $prompt->generate_text();
	} catch ( Throwable $e ) {
		return null;
	}

	if ( is_wp_error( $texte ) || '' === trim( (string) $texte ) ) {
		return null;
	}

	return (string) $texte;
}
