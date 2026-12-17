<?php
/**
 * Coach d'une équipe : les deux chemins vers le moteur commun.
 *
 * 1. Route commune du thème 1.3.0 (POST /wp-json/eco/v1/ia, type « coach ») :
 *    filtres eco_ia_entrees et eco_ia_reponse, priorité 5, avant la démo du cours.
 *    Entrées du contrat : { reponses: { q1: …, q2: … }, precisions }.
 * 2. Route de secours de l'extension (POST /wp-json/eco-ia/v1/equipe), quand le thème
 *    ne sert pas encore le Coach : { fonction: "coach", entrees: { q1: …, precisions }, mode }.
 * Les deux donnent la même réponse : { resultat, source: ia|simule|plan-b, avertissement }.
 *
 * Tant que l'équipe n'a pas importé ses deux tableurs, rien ici ne s'active.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function eco_ia_eq_route() {
	register_rest_route(
		'eco-ia/v1',
		'/equipe',
		array(
			'methods'             => 'POST',
			'callback'            => 'eco_ia_eq_repondre',
			'permission_callback' => 'eco_ia_eco_jeton',
		)
	);
}
add_action( 'rest_api_init', 'eco_ia_eq_route' );

/**
 * Route de secours.
 *
 * @param WP_REST_Request $requete La requête.
 * @return WP_REST_Response|WP_Error
 */
function eco_ia_eq_repondre( $requete ) {
	$fonction = eco_ia_eco_choix( $requete->get_param( 'fonction' ), array( 'coach', 'chatbot', 'assistant', 'contribution', 'camera' ) );
	if ( null === $fonction ) {
		return new WP_Error( 'eco_entrees', 'Fonctionnalité inconnue.', array( 'status' => 400 ) );
	}
	$pret = array(
		'coach'        => 'eco_ia_eq_coach_pret',
		'chatbot'      => 'eco_ia_eq_chatbot_pret',
		'assistant'    => 'eco_ia_eq_assistant_pret',
		'contribution' => 'eco_ia_eq_assistant_pret',
		'camera'       => 'eco_ia_eq_camera_pret',
	);
	if ( ! call_user_func( $pret[ $fonction ] ) ) {
		return new WP_Error( 'eco_absent', 'Cette fonctionnalité est indisponible pour le moment.', array( 'status' => 404 ) );
	}
	// La limite d'appels n'est comptée que pour une demande qui part vers l'IA (0.6.2) :
	// voir eco_ia_eco_quota(), juste avant chaque appel possible.
	$brut = $requete->get_param( 'entrees' );
	$brut = is_array( $brut ) ? $brut : array();
	if ( 'camera' === $fonction ) {
		return eco_ia_eq_repondre_camera( $requete, $brut );
	}
	if ( 'assistant' === $fonction || 'contribution' === $fonction ) {
		return eco_ia_eq_repondre_assistant( $fonction, $brut, $requete->get_param( 'mode' ) );
	}
	$entrees = 'coach' === $fonction ? eco_ia_eq_coach_entrees( $brut ) : eco_ia_eq_chatbot_entrees( $brut );
	if ( is_string( $entrees ) ) {
		return new WP_Error( 'eco_entrees', eco_ia_eco_typo( $entrees ), array( 'status' => 400 ) );
	}
	$mode = in_array( $requete->get_param( 'mode' ), array( 'simule', 'panne' ), true ) ? $requete->get_param( 'mode' ) : 'ia';
	$trop = eco_ia_eco_quota( $mode );
	if ( $trop ) {
		return $trop;
	}
	$sortie = 'coach' === $fonction ? eco_ia_eq_coach_traiter( $entrees, $mode ) : eco_ia_eq_chatbot_traiter( $entrees, $mode );
	$avert  = 'coach' === $fonction
		? eco_ia_eq_coach_avertissement( $sortie['source'], $sortie['preset'], $sortie['resultat'] )
		: eco_ia_eq_chatbot_avertissement( $sortie['source'], $sortie['preset'], $sortie['resultat'] );
	return rest_ensure_response(
		array(
			'fonction'      => $fonction,
			'resultat'      => eco_ia_eco_typo( $sortie['resultat'] ),
			'source'        => $sortie['source'],
			'preset'        => $sortie['preset'],
			'avertissement' => eco_ia_eco_typo( $avert ),
		)
	);
}

/**
 * Le thème sert-il le Coach (thème 1.3.0, integration_ia contient « coach ») ?
 *
 * @return bool
 */
function eco_ia_eq_theme_sert_coach() {
	return function_exists( 'eco_integrations' ) && function_exists( 'eco_lire_reponse_extension' )
		&& in_array( 'coach', (array) eco_integrations(), true );
}

/**
 * Route du thème → entrées du moteur : { reponses, precisions } → { q1…, precisions }.
 *
 * @param array $entrees Entrées du thème.
 * @return array
 */
function eco_ia_eq_theme_brut( $entrees ) {
	$brut = (array) ( $entrees['reponses'] ?? array() );
	if ( isset( $entrees['precisions'] ) ) {
		$brut['precisions'] = $entrees['precisions'];
	}
	return $brut;
}

/**
 * Filtre eco_ia_entrees (Coach de l'équipe) : contrôle les réponses et ajoute
 * le réglage de l'IA à la clé du cache du thème (24 h), pour qu'un prompt
 * modifié donne une nouvelle réponse au même formulaire.
 *
 * @param array  $entrees Entrées déjà nettoyées par le thème.
 * @param string $type    coach, chatbot, assistant ou camera.
 * @param array  $brutes  Entrées reçues.
 * @return array|WP_Error
 */
function eco_ia_eq_theme_entrees( $entrees, $type, $brutes = array() ) {
	if ( 'coach' !== $type || ! is_array( $entrees ) || ! eco_ia_eq_coach_pret() ) {
		return $entrees;
	}
	$propres = eco_ia_eq_coach_entrees( eco_ia_eq_theme_brut( $entrees ) );
	if ( is_string( $propres ) ) {
		return new WP_Error( 'eco_entrees', eco_ia_eco_typo( $propres ), array( 'status' => 400 ) );
	}
	$prompt              = eco_ia_eq_coach_prompt();
	$entrees['_reglage'] = 'equipe-' . $prompt['preset'] . '-' . md5( $prompt['texte'] . wp_json_encode( eco_ia_eq_coach() ) . wp_json_encode( eco_ia_eq_reglages() ) );
	return $entrees;
}
add_filter( 'eco_ia_entrees', 'eco_ia_eq_theme_entrees', 5, 3 );

/**
 * Filtre eco_ia_reponse (Coach de l'équipe) : l'enveloppe du contrat commun.
 * En mode « simule », jamais d'appel à l'IA.
 *
 * @param mixed  $resultat Réponse déjà fournie, sinon null.
 * @param string $type     coach, chatbot, assistant ou camera.
 * @param array  $entrees  Entrées contrôlées.
 * @param string $mode     ia ou simule.
 * @return array|null
 */
function eco_ia_eq_theme_reponse( $resultat, $type, $entrees, $mode = 'ia' ) {
	if ( 'coach' !== $type || ( is_array( $resultat ) && ! empty( $resultat ) ) || ! eco_ia_eq_coach_pret() ) {
		return $resultat;
	}
	$propres = eco_ia_eq_coach_entrees( eco_ia_eq_theme_brut( (array) $entrees ) );
	if ( is_string( $propres ) ) {
		return null;
	}
	$sortie = eco_ia_eq_coach_traiter( $propres, 'simule' === $mode ? 'simule' : 'ia' );
	return array(
		'resultat'      => eco_ia_eco_typo( $sortie['resultat'] ),
		'source'        => $sortie['source'],
		'avertissement' => eco_ia_eco_typo( eco_ia_eq_coach_avertissement( $sortie['source'], $sortie['preset'], $sortie['resultat'] ) ),
	);
}
add_filter( 'eco_ia_reponse', 'eco_ia_eq_theme_reponse', 5, 4 );

/**
 * Le thème sert-il le Chatbot (thème 1.3.0, integration_ia contient « chatbot ») ?
 *
 * @return bool
 */
function eco_ia_eq_theme_sert_chatbot() {
	return function_exists( 'eco_integrations' ) && function_exists( 'eco_lire_reponse_extension' )
		&& in_array( 'chatbot', (array) eco_integrations(), true );
}

/**
 * Filtre eco_ia_entrees (Chatbot de l'équipe) : même contrôle que la route de secours ;
 * le réglage de l'IA et la base entrent dans la clé du cache du thème.
 *
 * @param array  $entrees Entrées déjà nettoyées par le thème.
 * @param string $type    Type.
 * @param array  $brutes  Entrées reçues.
 * @return array|WP_Error
 */
function eco_ia_eq_theme_entrees_chatbot( $entrees, $type, $brutes = array() ) {
	if ( 'chatbot' !== $type || ! is_array( $entrees ) || ! eco_ia_eq_chatbot_pret() ) {
		return $entrees;
	}
	$propres = eco_ia_eq_chatbot_entrees( $entrees );
	if ( is_string( $propres ) ) {
		return new WP_Error( 'eco_entrees', eco_ia_eco_typo( $propres ), array( 'status' => 400 ) );
	}
	$prompt              = eco_ia_eq_chatbot_prompt();
	$entrees['_reglage'] = 'equipe-' . $prompt['preset'] . '-' . md5( $prompt['texte'] . wp_json_encode( eco_ia_eq_chatbot() ) . wp_json_encode( eco_ia_eq_chatbot_reglages() ) );
	return $entrees;
}
add_filter( 'eco_ia_entrees', 'eco_ia_eq_theme_entrees_chatbot', 5, 3 );

/**
 * Filtre eco_ia_reponse (Chatbot de l'équipe).
 *
 * @param mixed  $resultat Réponse déjà fournie, sinon null.
 * @param string $type     Type.
 * @param array  $entrees  Entrées contrôlées.
 * @param string $mode     ia ou simule.
 * @return array|null
 */
function eco_ia_eq_theme_reponse_chatbot( $resultat, $type, $entrees, $mode = 'ia' ) {
	if ( 'chatbot' !== $type || ( is_array( $resultat ) && ! empty( $resultat ) ) || ! eco_ia_eq_chatbot_pret() ) {
		return $resultat;
	}
	$propres = eco_ia_eq_chatbot_entrees( (array) $entrees );
	if ( is_string( $propres ) ) {
		return null;
	}
	$sortie = eco_ia_eq_chatbot_traiter( $propres, 'simule' === $mode ? 'simule' : 'ia' );
	return array(
		'resultat'      => eco_ia_eco_typo( $sortie['resultat'] ),
		'source'        => $sortie['source'],
		'avertissement' => eco_ia_eco_typo( eco_ia_eq_chatbot_avertissement( $sortie['source'], $sortie['preset'], $sortie['resultat'] ) ),
	);
}
add_filter( 'eco_ia_reponse', 'eco_ia_eq_theme_reponse_chatbot', 5, 4 );

/**
 * Route de secours, Assistant de l'équipe : l'aide à la rédaction (« assistant »)
 * et la publication en attente de relecture (« contribution »).
 *
 * @param string $fonction assistant ou contribution.
 * @param array  $brut     Entrées reçues.
 * @param mixed  $mode     ia, simule ou panne.
 * @return WP_REST_Response|WP_Error
 */
function eco_ia_eq_repondre_assistant( $fonction, $brut, $mode ) {
	$entrees = eco_ia_eq_assistant_entrees( $brut, 'contribution' === $fonction );
	if ( is_string( $entrees ) ) {
		return new WP_Error( 'eco_entrees', eco_ia_eco_typo( $entrees ), array( 'status' => 400 ) );
	}
	if ( 'contribution' === $fonction ) {
		$trop = eco_ia_eco_quota( 'ecriture' );
		if ( $trop ) {
			return $trop;
		}
		return rest_ensure_response( array( 'fonction' => 'contribution', 'resultat' => array( 'publie' => eco_ia_eq_assistant_publier( $entrees ) ) ) );
	}
	$mode = in_array( $mode, array( 'simule', 'panne' ), true ) ? $mode : 'ia';
	$trop = eco_ia_eco_quota( $mode );
	if ( $trop ) {
		return $trop;
	}
	$sortie = eco_ia_eq_assistant_traiter( $entrees, $mode );
	return rest_ensure_response(
		array(
			'fonction'      => 'assistant',
			'resultat'      => eco_ia_eco_typo( $sortie['resultat'] ),
			'source'        => $sortie['source'],
			'preset'        => $sortie['preset'],
			'avertissement' => eco_ia_eco_typo( eco_ia_eq_assistant_avertissement( $sortie['source'], $sortie['preset'], $sortie['resultat'] ) ),
		)
	);
}

/**
 * Le thème sert-il l'Assistant (thème 1.3.0, integration_ia contient « assistant ») ?
 *
 * @return bool
 */
function eco_ia_eq_theme_sert_assistant() {
	return function_exists( 'eco_integrations' ) && function_exists( 'eco_lire_reponse_extension' )
		&& in_array( 'assistant', (array) eco_integrations(), true );
}

/**
 * Filtre eco_ia_entrees (Assistant de l'équipe). Contrat commun : { titre, texte, categories }.
 * Les champs en plus et la catégorie choisie ne servent qu'à la publication (route de secours).
 *
 * @param array  $entrees Entrées déjà nettoyées par le thème.
 * @param string $type    Type.
 * @param array  $brutes  Entrées reçues.
 * @return array|WP_Error
 */
function eco_ia_eq_theme_entrees_assistant( $entrees, $type, $brutes = array() ) {
	if ( 'assistant' !== $type || ! is_array( $entrees ) || ! eco_ia_eq_assistant_pret() ) {
		return $entrees;
	}
	$propres = eco_ia_eq_assistant_entrees( array( 'titre' => $entrees['titre'] ?? '', 'texte' => $entrees['texte'] ?? '' ) );
	if ( is_string( $propres ) ) {
		return new WP_Error( 'eco_entrees', eco_ia_eco_typo( $propres ), array( 'status' => 400 ) );
	}
	$prompt              = eco_ia_eq_assistant_prompt();
	$entrees['_reglage'] = 'equipe-' . $prompt['preset'] . '-' . md5( $prompt['texte'] . wp_json_encode( eco_ia_eq_assistant() ) . wp_json_encode( eco_ia_eq_assistant_reglages() ) );
	return $entrees;
}
add_filter( 'eco_ia_entrees', 'eco_ia_eq_theme_entrees_assistant', 5, 3 );

/**
 * Filtre eco_ia_reponse (Assistant de l'équipe).
 *
 * @param mixed  $resultat Réponse déjà fournie, sinon null.
 * @param string $type     Type.
 * @param array  $entrees  Entrées contrôlées.
 * @param string $mode     ia ou simule.
 * @return array|null
 */
function eco_ia_eq_theme_reponse_assistant( $resultat, $type, $entrees, $mode = 'ia' ) {
	if ( 'assistant' !== $type || ( is_array( $resultat ) && ! empty( $resultat ) ) || ! eco_ia_eq_assistant_pret() ) {
		return $resultat;
	}
	$entrees = (array) $entrees;
	$propres = eco_ia_eq_assistant_entrees( array( 'titre' => $entrees['titre'] ?? '', 'texte' => $entrees['texte'] ?? '' ) );
	if ( is_string( $propres ) ) {
		return null;
	}
	$sortie = eco_ia_eq_assistant_traiter( $propres, 'simule' === $mode ? 'simule' : 'ia' );
	return array(
		'resultat'      => eco_ia_eco_typo( $sortie['resultat'] ),
		'source'        => $sortie['source'],
		'avertissement' => eco_ia_eco_typo( eco_ia_eq_assistant_avertissement( $sortie['source'], $sortie['preset'], $sortie['resultat'] ) ),
	);
}
add_filter( 'eco_ia_reponse', 'eco_ia_eq_theme_reponse_assistant', 5, 4 );

/**
 * Route de secours, Caméra de l'équipe : une photo (multipart/form-data, champ « photo »)
 * ou le questionnaire d'observation (JSON, entrees.questionnaire, toujours sans IA).
 * La photo est contrôlée (type réel, 4 Mo, informations cachées retirées) et jamais enregistrée.
 *
 * @param WP_REST_Request $requete La requête.
 * @param array           $brut    Entrées reçues.
 * @return WP_REST_Response|WP_Error
 */
function eco_ia_eq_repondre_camera( $requete, $brut ) {
	$fichier = $requete->get_file_params()['photo'] ?? null;
	if ( ! is_array( $fichier ) && empty( $brut['questionnaire'] ) ) {
		return eco_ia_eco_erreur_photo( 'absente' );
	}
	if ( ! is_array( $fichier ) ) {
		$reponses = eco_ia_eq_camera_questionnaire_entrees( (array) $brut['questionnaire'] );
		if ( is_string( $reponses ) ) {
			return new WP_Error( 'eco_entrees', eco_ia_eco_typo( $reponses ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'fonction' => 'camera', 'resultat' => eco_ia_eco_typo( eco_ia_eq_camera_simule( $reponses ) ), 'source' => 'simule', 'preset' => '' ) );
	}
	if ( in_array( (int) ( $fichier['error'] ?? 0 ), array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
		return eco_ia_eco_erreur_photo( 'trop_lourde' );
	}
	$image = eco_ia_eco_photo( (string) ( $fichier['tmp_name'] ?? '' ), (int) ( $fichier['size'] ?? 0 ) );
	if ( is_array( $image ) ) {
		return eco_ia_eco_erreur_photo( (string) ( $image['erreur'] ?? 'absente' ) );
	}
	$mode = in_array( $requete->get_param( 'mode' ), array( 'simule', 'panne' ), true ) ? $requete->get_param( 'mode' ) : 'ia';
	$trop = eco_ia_eco_quota( $mode );
	if ( $trop ) {
		return $trop;
	}
	$sortie = eco_ia_eq_camera_photo( $image, $mode );
	unset( $image ); // la photo ne survit pas à la demande.
	return rest_ensure_response(
		array(
			'fonction'      => 'camera',
			'resultat'      => eco_ia_eco_typo( $sortie['resultat'] ),
			'source'        => $sortie['source'],
			'preset'        => $sortie['preset'],
			'avertissement' => eco_ia_eco_typo( eco_ia_eq_camera_avertissement( $sortie['source'], $sortie['preset'], $sortie['resultat'] ) ),
		)
	);
}

/**
 * Le thème sert-il la Caméra (thème 1.3.0, integration_ia contient « camera ») ?
 *
 * @return bool
 */
function eco_ia_eq_theme_sert_camera() {
	return function_exists( 'eco_integrations' ) && function_exists( 'eco_lire_reponse_extension' )
		&& in_array( 'camera', (array) eco_integrations(), true );
}

/**
 * Filtre eco_ia_entrees (Caméra de l'équipe). Avec photo : déjà contrôlée par le thème, jamais mise en cache.
 * Sans photo : le questionnaire de l'équipe.
 *
 * @param array  $entrees Entrées déjà nettoyées par le thème.
 * @param string $type    Type.
 * @param array  $brutes  Entrées reçues.
 * @return array|WP_Error
 */
function eco_ia_eq_theme_entrees_camera( $entrees, $type, $brutes = array() ) {
	if ( 'camera' !== $type || ! is_array( $entrees ) || ! eco_ia_eq_camera_pret() || isset( $entrees['photo'] ) ) {
		return $entrees;
	}
	$reponses = eco_ia_eq_camera_questionnaire_entrees( (array) ( $entrees['questionnaire'] ?? array() ) );
	if ( is_string( $reponses ) ) {
		return new WP_Error( 'eco_entrees', eco_ia_eco_typo( $reponses ), array( 'status' => 400 ) );
	}
	$entrees['_reglage'] = 'equipe-camera-' . md5( wp_json_encode( eco_ia_eq_camera() ) . wp_json_encode( eco_ia_eq_camera_reglages() ) );
	return $entrees;
}
add_filter( 'eco_ia_entrees', 'eco_ia_eq_theme_entrees_camera', 5, 3 );

/**
 * Filtre eco_ia_reponse (Caméra de l'équipe).
 *
 * @param mixed  $resultat Réponse déjà fournie, sinon null.
 * @param string $type     Type.
 * @param array  $entrees  Entrées contrôlées.
 * @param string $mode     ia ou simule.
 * @return array|null
 */
function eco_ia_eq_theme_reponse_camera( $resultat, $type, $entrees, $mode = 'ia' ) {
	if ( 'camera' !== $type || ( is_array( $resultat ) && ! empty( $resultat ) ) || ! eco_ia_eq_camera_pret() ) {
		return $resultat;
	}
	$entrees = (array) $entrees;
	if ( isset( $entrees['photo'] ) ) {
		$image = eco_ia_eco_photo( (string) ( $entrees['photo']['tmp_name'] ?? '' ), (int) ( $entrees['photo']['size'] ?? 0 ) );
		if ( is_array( $image ) ) {
			return null;
		}
		$sortie = eco_ia_eq_camera_photo( $image, 'simule' === $mode ? 'simule' : 'ia' );
		unset( $image );
		return array(
			'resultat'      => eco_ia_eco_typo( $sortie['resultat'] ),
			'source'        => $sortie['source'],
			'avertissement' => eco_ia_eco_typo( eco_ia_eq_camera_avertissement( $sortie['source'], $sortie['preset'], $sortie['resultat'] ) ),
		);
	}
	$reponses = eco_ia_eq_camera_questionnaire_entrees( (array) ( $entrees['questionnaire'] ?? array() ) );
	if ( is_string( $reponses ) ) {
		return null;
	}
	return array( 'resultat' => eco_ia_eco_typo( eco_ia_eq_camera_simule( $reponses ) ), 'source' => 'simule' );
}
add_filter( 'eco_ia_reponse', 'eco_ia_eq_theme_reponse_camera', 5, 4 );
