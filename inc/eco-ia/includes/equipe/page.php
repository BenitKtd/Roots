<?php
/**
 * Coach d'une équipe : la page de secours, code court [eco_ia_coach].
 *
 * Le contrat commun prévoit que la page vienne du thème (cours Front-end). Cette page
 * de secours permet de tester le Coach de l'équipe en attendant : elle est fabriquée
 * à partir du tableur des questions, et elle utilise le même script que la démo
 * (assets/commun/eco-ia.js), avec les textes de l'équipe.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Les textes donnés au script de la page.
 *
 * @return array
 */
function eco_ia_eq_coach_textes() {
	$r      = eco_ia_eq_reglages();
	$bouton = (string) $r['bouton'];
	return array(
		'questions'      => array_map(
			function ( $q ) {
				return array(
					'cle'      => $q['cle'],
					'question' => $q['question'],
					'choix'    => $q['choix'],
				);
			},
			eco_ia_eq_coach()['questions']
		),
		'titre_resultat' => (string) $r['titre_resultat'],
		'lien_fiche'     => (string) $r['lien_fiche'],
		'etiquettes'     => array(
			'ia'             => '✦ Choisi et rédigé avec une IA (Claude)',
			'simule'         => '⚙ Version simulée : sans IA',
			'message_ia'     => 'Message écrit par l\'IA',
			'prudence'       => 'L\'IA peut se tromper : si une proposition ne vous convient pas, ignorez-la ou changez vos réponses.',
			'carte_allergie' => '', // vide : la carte affiche la précaution de la fiche telle quelle
		),
		'messages'       => array(
			'manque_une'           => 'Il manque 1 réponse. Répondez à la question {liste}',
			'manque_plusieurs'     => 'Il manque {nb} réponses. Répondez aux questions {liste}',
			'et_precisions'        => ' et retirez la donnée personnelle de vos précisions',
			'seulement_precisions' => 'Vos précisions contiennent une donnée personnelle. Retirez-la',
			'puis_recliquer'       => ', puis cliquez à nouveau sur « ' . $bouton . ' ».',
			'precisions_champ'     => 'Aucune donnée personnelle dans ce champ (e-mail, numéro de téléphone, lien, nom, adresse) : ce texte est envoyé à une intelligence artificielle.',
			'bouton_attente'       => 'Recherche en cours…',
			'attente'              => 'Le coach prépare vos propositions. Cela prend quelques secondes. Ne fermez pas la page.',
			'erreur'               => 'La réponse tarde à venir. Vérifiez votre connexion internet, puis réessayez.',
			'erreur_bouton'        => 'Réessayer',
			'trop_demandes'        => 'Trop de demandes en peu de temps. Patientez quelques minutes, puis réessayez. Vos réponses sont gardées.',
			'page_expiree'         => 'La page a expiré. Rechargez-la pour recommencer.',
			'page_expiree_bouton'  => 'Recharger la page',
			'plan_b'               => 'Propositions choisies sans IA. L\'IA n\'est pas disponible : voici des propositions choisies par des règles fixes.',
			'aucun_resultat'       => 'Aucune proposition ne correspond à vos réponses.',
			'precisions_perso'     => eco_ia_eq_message( 'precisions_perso' ),
		),
	);
}

/**
 * Charge le CSS et le script de la démo, avec les textes et la route de l'équipe.
 */
function eco_ia_eq_scripts() {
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
			'typesTheme'   => eco_ia_eq_theme_sert_coach() ? array( 'coach' ) : array(),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'mode'         => eco_ia_mode(),
			'bascule'      => eco_ia_eco_bascule_visible(),
			'hauteur'      => '',
			'textes'       => eco_ia_eco_typo( array( 'coach' => eco_ia_eq_coach_textes() ) ),
		)
	);
}

/**
 * La mention de transparence, au-dessus du formulaire.
 *
 * @return string
 */
function eco_ia_eq_mention() {
	if ( 'ia' !== eco_ia_mode() ) {
		return 'Version simulée : rien n\'est envoyé à une intelligence artificielle.';
	}
	$r = eco_ia_eq_reglages();
	return 'Vos réponses' . ( ! empty( $r['champ_libre'] ) ? ', et vos précisions si vous en écrivez,' : '' )
		. ' sont envoyées à une intelligence artificielle (Claude, de l\'entreprise Anthropic). Elle choisit 3 propositions dans nos fiches'
		. ( 'ouvert' === eco_ia_eq_coach_prompt()['preset'] ? ' et peut ajouter ses propres connaissances (toujours signalées)' : '' )
		. '. Nous n\'envoyons ni votre nom, ni votre adresse e-mail.';
}

/**
 * Le bouton de démonstration (personnes connectées seulement), sans lien vers la démo du cours.
 *
 * @return string
 */
function eco_ia_eq_bascule() {
	if ( ! eco_ia_eco_bascule_visible() ) {
		return '';
	}
	$choix = array(
		'ia'     => 'Avec l’IA',
		'simule' => 'Sans IA (version simulée)',
		'panne'  => 'IA en panne (plan B)',
	);
	$html = '<fieldset class="ecologis__bascule"><legend>' . eco_ia_eco_html( 'Démonstration : comment la page répond' ) . '</legend>';
	foreach ( $choix as $valeur => $libelle ) {
		$html .= '<label><input type="radio" name="ecologis-mode" value="' . esc_attr( $valeur ) . '" /> ' . eco_ia_eco_html( $libelle ) . '</label>';
	}
	return $html . '<p class="ecologis__petit">' . eco_ia_eco_html( 'Visible seulement pour les personnes connectées. Le choix vaut pour cet onglet et ne change aucun réglage du site.' ) . '</p></fieldset>';
}

/**
 * Code court [eco_ia_coach].
 *
 * @return string
 */
function eco_ia_eq_page_coach() {
	if ( ! eco_ia_eq_coach_pret() ) {
		return current_user_can( 'manage_options' )
			? '<p>' . eco_ia_eco_html( 'Le Coach n\'est pas encore prêt : importez vos deux tableurs dans Réglages › Eco IA.' ) . '</p>'
			: '<p>' . eco_ia_eco_html( 'Cette fonctionnalité est indisponible pour le moment.' ) . '</p>';
	}
	eco_ia_eq_scripts();
	$r       = eco_ia_eq_reglages();
	$version = 'ia' === eco_ia_mode() ? 'Version connectée (Claude)' : 'Version simulée (sans IA)';
	$html    = '<div class="ecologis" data-ecologis="coach">'
		. '<p class="ecologis__version">' . eco_ia_eco_html( $version ) . '</p>'
		. eco_ia_eq_bascule()
		. '<h2 class="ecologis__titre">' . eco_ia_eco_html( $r['titre'] ) . '</h2>'
		. '<p class="ecologis__accroche">' . eco_ia_eco_html( $r['chapeau'] ) . '</p>'
		. '<p class="ecologis__mention">' . eco_ia_eco_html( eco_ia_eq_mention() ) . eco_ia_lien_donnees() . '</p>'
		. '<form class="ecologis__formulaire" novalidate>';
	foreach ( eco_ia_eq_coach()['questions'] as $q ) {
		$html .= eco_ia_eco_radios( $q );
	}
	if ( ! empty( $r['champ_libre'] ) && 'ia' === eco_ia_mode() ) {
		$max   = eco_ia_eq_precisions_max( $r );
		$html .= '<label class="ecologis__champ">' . eco_ia_eco_html( $r['champ_libre_titre'] )
			. '<textarea name="precisions" maxlength="' . $max . '" rows="2"></textarea>'
			. '<span class="ecologis__rappel">' . eco_ia_eco_html( 'Aucune donnée personnelle (nom, adresse, e-mail, téléphone, lien) : ce texte est envoyé à une IA. ' . $max . ' caractères maximum.' ) . '</span></label>';
	}
	$html .= '<div class="ecologis__erreurs" aria-live="polite"></div>'
		. '<p><button type="submit">' . eco_ia_eco_html( $r['bouton'] ) . '</button></p></form>'
		. '<div class="ecologis__messages" aria-live="polite"></div><div class="ecologis__resultat"></div></div>';
	return $html;
}
add_shortcode( 'eco_ia_coach', 'eco_ia_eq_page_coach' );
