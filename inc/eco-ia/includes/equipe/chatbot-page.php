<?php
/**
 * Chatbot d'une équipe : la page de secours, code court [eco_ia_chatbot].
 *
 * Même script que la démo (assets/commun/eco-ia.js), avec les textes et la FAQ de l'équipe.
 * La conversation reste dans le navigateur du visiteur (sessionStorage), jamais sur le serveur.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * La FAQ à boutons : catégories dans l'ordre de leur première fiche, fiches dans l'ordre de la base.
 *
 * @return array[] [ { titre, questions: [ { id, question, reponse, precaution, page, url, bouton, actif } ] } ]
 */
function eco_ia_eq_chatbot_categories() {
	$categories = array();
	foreach ( eco_ia_eq_chatbot_fiches( true ) as $f ) {
		if ( empty( $f['bouton'] ) ) {
			continue; // fiche utilisée par l'IA seulement
		}
		$nom  = '' !== $f['categorie'] ? $f['categorie'] : 'Questions fréquentes';
		$page = eco_ia_eq_chatbot_page( $f );
		if ( ! isset( $categories[ $nom ] ) ) {
			$categories[ $nom ] = array( 'titre' => $nom, 'questions' => array() );
		}
		$categories[ $nom ]['questions'][] = array(
			'id'         => (string) $f['id'],
			'question'   => (string) $f['titre'],
			'reponse'    => (string) $f['description'],
			'precaution' => (string) $f['precaution'],
			'page'       => array( 'titre' => $page ? $page['titre'] : '' ),
			'url'        => $page ? $page['url'] : '',
			'bouton'     => true,
			'actif'      => true,
		);
	}
	return array_values( $categories );
}

/**
 * Les textes donnés au script de la page.
 *
 * @return array
 */
function eco_ia_eq_chatbot_textes() {
	$r       = eco_ia_eq_chatbot_reglages();
	$contact = eco_ia_eq_chatbot_page( array( 'page' => $r['contact_page'], 'titre_page' => $r['contact_titre'] ) );
	return array(
		'question_entree'       => 'De quoi voulez-vous parler ?',
		'categories'            => eco_ia_eq_chatbot_categories(),
		'sortie'                => array(
			'libelle' => (string) $r['sortie_libelle'],
			'reponse' => (string) $r['hors_base'],
			'page'    => array( 'titre' => $contact ? $contact['titre'] : '' ),
			'url'     => $contact ? $contact['url'] : '',
		),
		'avertissement_hauteur' => '',
		'champ'                 => array( 'bouton_retour' => '← Retour' ),
		'etiquettes'            => array(
			'ia'        => '✦ Réponse générée par une IA (Claude)',
			'simule'    => '⚙ Version simulée : sans IA',
			'voir_page' => 'Voir la page : ',
			'prudence'  => 'Je peux me tromper : vérifiez sur la page indiquée.',
		),
		'messages'              => array(
			'vide'                => 'Écrivez une question avant d\'envoyer.',
			'attente'             => 'Je cherche dans les fiches…',
			'erreur'              => 'La réponse tarde à venir. Vérifiez votre connexion, puis réessayez.',
			'erreur_bouton'       => 'Réessayer',
			'trop_demandes'       => 'Trop de questions en peu de temps. Patientez quelques minutes, puis réessayez.',
			'page_expiree'        => 'La page a expiré. Rechargez-la pour continuer.',
			'page_expiree_bouton' => 'Recharger la page',
			'plan_b'              => 'L\'IA n\'est pas disponible : voici les questions fréquentes.',
			'donnee_perso'        => 'Votre question contient une donnée personnelle (e-mail, numéro de téléphone ou lien) : retirez-la. Elle est envoyée à une intelligence artificielle.',
		),
	);
}

/**
 * La mention de transparence.
 *
 * @return string
 */
function eco_ia_eq_chatbot_mention() {
	if ( 'ia' !== eco_ia_mode() ) {
		return 'Version simulée : rien n\'est envoyé à une intelligence artificielle.';
	}
	return 'Vos questions, avec les 3 derniers échanges de la conversation, sont envoyées à une intelligence artificielle (Claude, de l\'entreprise Anthropic). Elle répond à partir des fiches du site'
		. ( 'ouvert' === eco_ia_eq_chatbot_prompt()['preset'] ? ' et, si besoin, de ses connaissances générales (toujours signalées)' : '' )
		. '. Ces échanges restent dans votre navigateur, pas sur notre serveur ; « Nouvelle conversation » les efface. N\'écrivez ni votre nom, ni votre adresse, ni d\'information sur votre santé.';
}

/**
 * Code court [eco_ia_chatbot].
 *
 * @return string
 */
function eco_ia_eq_page_chatbot() {
	if ( ! eco_ia_eq_chatbot_pret() ) {
		return current_user_can( 'manage_options' )
			? '<p>' . eco_ia_eco_html( 'Le Chatbot n\'est pas encore prêt : importez votre FAQ dans Réglages › Eco IA.' ) . '</p>'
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
			'typesTheme'   => eco_ia_eq_theme_sert_chatbot() ? array( 'chatbot' ) : array(),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'mode'         => eco_ia_mode(),
			'bascule'      => eco_ia_eco_bascule_visible(),
			'hauteur'      => '',
			'textes'       => eco_ia_eco_typo( array( 'chatbot' => eco_ia_eq_chatbot_textes() ) ),
		)
	);
	$r       = eco_ia_eq_chatbot_reglages();
	$version = 'ia' === eco_ia_mode() ? 'Version connectée (Claude)' : 'Version simulée (sans IA)';
	return '<div class="ecologis" data-ecologis="chatbot">'
		. '<p class="ecologis__version">' . eco_ia_eco_html( $version ) . '</p>'
		. eco_ia_eq_bascule()
		. '<h2 class="ecologis__titre">' . eco_ia_eco_html( $r['titre'] ) . '</h2>'
		. '<p class="ecologis__accroche">' . eco_ia_eco_html( $r['accroche'] ) . '</p>'
		. '<p class="ecologis__mention">' . eco_ia_eco_html( eco_ia_eq_chatbot_mention() ) . eco_ia_lien_donnees() . '</p>'
		. '<div class="ecologis__conversation" aria-live="polite"></div>'
		. '<div class="ecologis__faq"></div>'
		. '<form class="ecologis__formulaire ecologis__question-libre" novalidate hidden>'
		. '<label class="ecologis__champ">' . eco_ia_eco_html( 'Écrivez votre question…' )
		. '<textarea name="question" maxlength="' . ECO_IA_EQ_QUESTION_MAX . '" rows="2"></textarea>'
		. '<span class="ecologis__compteur">0 / ' . ECO_IA_EQ_QUESTION_MAX . '</span>'
		. '<span class="ecologis__rappel">' . eco_ia_eco_html( 'N\'écrivez pas de données personnelles (nom, adresse, santé).' ) . '</span></label>'
		. '<div class="ecologis__erreurs" aria-live="polite"></div>'
		. '<p><button type="submit">' . eco_ia_eco_html( 'Envoyer' ) . '</button> '
		. '<button type="button" class="ecologis__secondaire" data-action="nouvelle">' . eco_ia_eco_html( 'Nouvelle conversation' ) . '</button></p></form>'
		. '<div class="ecologis__messages" aria-live="polite"></div></div>';
}
add_shortcode( 'eco_ia_chatbot', 'eco_ia_eq_page_chatbot' );
