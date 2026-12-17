<?php
/**
 * Caméra d'une équipe : la page de secours, code court [eco_ia_camera].
 *
 * Même script que la démo (assets/commun/eco-ia.js, fonction « camera »), avec le questionnaire,
 * les catégories et les textes de l'équipe. La photo n'est jamais enregistrée.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Les textes donnés au script de la page (mêmes clés que la démo).
 *
 * @return array
 */
function eco_ia_eq_camera_textes() {
	$r   = eco_ia_eq_camera_reglages();
	$nb  = count( eco_ia_eq_camera()['questions'] );
	$aux = 'Répondre aux ' . $nb . ' questions';
	return array(
		'boutons'            => array(
			'voir_fiche'         => 'Voir la fiche',
			'pas_ca'             => 'Ce n\'est pas ça ? ' . $aux,
			'reprendre_photo'    => 'Reprendre une photo',
			'repondre_questions' => $aux,
		),
		'confiance'          => array( 'plutot_sur' => 'Plutôt sûr', 'pas_sur' => 'Pas sûr' ),
		'etiquette_resultat' => array(
			'ia'     => '✦ Reconnu par une IA (Claude)',
			'simule' => '⚙ Version simulée : questionnaire d\'observation, sans IA',
		),
		'encadre_securite'   => array( 'famille' => '', 'texte' => '' ), // la précaution vient de la fiche
		'messages'           => array(
			'poids_refuse'        => 'Cette photo dépasse 4 Mo. Choisissez une photo plus légère.',
			'format_refuse'       => 'Ce format n\'est pas accepté. Choisissez une photo JPEG ou PNG.',
			'photo_refusee'       => 'Votre photo n\'a pas pu être envoyée. Essayez avec une autre photo.',
			'attente'             => 'L\'IA regarde votre photo…',
			'erreur'              => 'La réponse tarde à venir. Réessayez, ou répondez aux questions.',
			'erreur_bouton'       => 'Réessayer',
			'trop_demandes'       => 'Trop de photos en peu de temps. Patientez quelques minutes, ou répondez aux questions.',
			'page_expiree'        => 'La page a expiré. Rechargez-la pour continuer.',
			'page_expiree_bouton' => 'Recharger la page',
			'plan_b'              => 'L\'IA n\'est pas disponible : répondez aux questions pour trouver la ' . $r['nom_categorie'] . '.',
			'refus_visage'        => (string) $r['refus_visage'],
			'refus_personne'      => (string) $r['refus_personne'],
			'floue'               => (string) $r['floue'],
			'hors_sujet'          => (string) $r['hors_sujet'],
			'aucune'              => (string) $r['aucune'],
			'manque_une'          => 'Il manque 1 réponse. Répondez à la question {liste}, puis cliquez à nouveau sur « ' . $r['bouton_trouver'] . ' ».',
			'manque_plusieurs'    => 'Il manque {nb} réponses. Répondez aux questions {liste}, puis cliquez à nouveau sur « ' . $r['bouton_trouver'] . ' ».',
			'confiance_faible'    => 'Je ne suis pas sûr : comparez avec la fiche, ou répondez aux questions.',
		),
	);
}

/**
 * Code court [eco_ia_camera].
 *
 * @return string
 */
function eco_ia_eq_page_camera() {
	if ( ! eco_ia_eq_camera_pret() ) {
		return current_user_can( 'manage_options' )
			? '<p>' . eco_ia_eco_html( 'La Caméra n\'est pas encore prête : importez vos deux tableurs dans Réglages › Eco IA.' ) . '</p>'
			: '<p>' . eco_ia_eco_html( 'Cette fonctionnalité est indisponible pour le moment.' ) . '</p>';
	}
	$url = plugin_dir_url( ECO_IA_DIR . 'eco-ia.php' ) . 'assets/commun/';
	$dir = ECO_IA_DIR . 'assets/commun/';
	wp_enqueue_style( 'eco-ia-ecologis', $url . 'eco-ia.css', array(), (string) filemtime( $dir . 'eco-ia.css' ) );
	wp_enqueue_script( 'eco-ia-ecologis', $url . 'eco-ia.js', array(), (string) filemtime( $dir . 'eco-ia.js' ), array( 'strategy' => 'defer' ) );
	wp_localize_script(
		'eco-ia-ecologis',
		'ECOLOGIS',
		array(
			'route'        => esc_url_raw( rest_url( 'eco-ia/v1/equipe' ) ),
			'routeCommune' => esc_url_raw( rest_url( 'eco/v1/ia' ) ),
			'typesTheme'   => eco_ia_eq_theme_sert_camera() ? array( 'camera' ) : array(),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'mode'         => eco_ia_mode(),
			'bascule'      => eco_ia_eco_bascule_visible(),
			'hauteur'      => '',
			'textes'       => eco_ia_eco_typo( array( 'camera' => eco_ia_eq_camera_textes() ) ),
		)
	);
	$r       = eco_ia_eq_camera_reglages();
	$nb      = count( eco_ia_eq_camera()['questions'] );
	$ia      = 'ia' === eco_ia_mode();
	$version = $ia ? 'Version connectée (Claude)' : 'Version simulée (sans IA)';
	$html    = '<div class="ecologis" data-ecologis="camera">'
		. '<p class="ecologis__version">' . eco_ia_eco_html( $version ) . '</p>'
		. eco_ia_eq_bascule()
		. '<h2 class="ecologis__titre">' . eco_ia_eco_html( $r['titre'] ) . '</h2>'
		. '<p class="ecologis__mention">' . eco_ia_eco_html(
			$ia ? 'Votre photo est envoyée à une intelligence artificielle (Claude, de l\'entreprise Anthropic) pour reconnaître la ' . $r['nom_categorie'] . '. Nous retirons ses informations cachées (lieu, date, appareil) et nous ne la gardons pas.'
				: 'Version simulée : rien n\'est envoyé à une intelligence artificielle. Répondez aux questions.'
		) . eco_ia_lien_donnees() . '</p>';
	$html .= '<ul class="ecologis__consignes">';
	foreach ( eco_ia_eq_camera_consignes() as $consigne ) {
		$html .= '<li>' . eco_ia_eco_html( $consigne ) . '</li>';
	}
	$html .= '</ul>';
	if ( $ia ) {
		$html .= '<div class="ecologis__photo">'
			. '<label class="ecologis__bouton">' . eco_ia_eco_html( 'Prendre une photo' ) . '<input type="file" name="photo" accept="image/jpeg,image/png" capture="environment" hidden /></label> '
			. '<label class="ecologis__bouton">' . eco_ia_eco_html( 'Choisir une photo' ) . '<input type="file" name="photo" accept="image/jpeg,image/png" hidden /></label>'
			. '<p class="ecologis__rappel">' . eco_ia_eco_html( 'JPEG ou PNG, 4 Mo maximum' ) . '</p>'
			. '<figure class="ecologis__apercu" hidden><img alt="' . esc_attr( 'Aperçu de votre photo' ) . '" /></figure>'
			. '<p class="ecologis__actions-photo" hidden><button type="button" data-action="reconnaitre">' . eco_ia_eco_html( 'Reconnaître' ) . '</button> '
			. '<button type="button" class="ecologis__secondaire" data-action="reprendre">' . eco_ia_eco_html( 'Reprendre' ) . '</button></p>'
			. '</div>'
			. '<p><button type="button" class="ecologis__lien" data-action="questionnaire">' . eco_ia_eco_html( 'Pas d\'appareil photo ? Répondre aux ' . $nb . ' questions' ) . '</button></p>';
	}
	$html .= '<form class="ecologis__formulaire ecologis__questionnaire" novalidate' . ( $ia ? ' hidden' : '' ) . '>'
		. '<p class="ecologis__surtitre">' . eco_ia_eco_html( 'Questionnaire d\'observation' ) . '</p>';
	foreach ( eco_ia_eq_camera()['questions'] as $q ) {
		$html .= eco_ia_eco_radios( $q );
	}
	return $html . '<div class="ecologis__erreurs" aria-live="polite"></div>'
		. '<p><button type="submit">' . eco_ia_eco_html( $r['bouton_trouver'] ) . '</button></p></form>'
		. '<div class="ecologis__messages" aria-live="polite"></div><div class="ecologis__resultat"></div></div>';
}
add_shortcode( 'eco_ia_camera', 'eco_ia_eq_page_camera' );
