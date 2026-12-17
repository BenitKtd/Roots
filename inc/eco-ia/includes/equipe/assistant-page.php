<?php
/**
 * Assistant d'une équipe : la page de secours, code court [eco_ia_assistant].
 *
 * Même script que la démo (assets/commun/eco-ia.js, fonction « assistant-equipe »),
 * avec le formulaire, les textes et les catégories de l'équipe.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Les textes et réglages donnés au script de la page.
 *
 * @return array
 */
function eco_ia_eq_assistant_textes() {
	$r = eco_ia_eq_assistant_reglages();
	return array(
		'min'          => $r['min'],
		'max'          => $r['max'],
		'titre_actif'  => (bool) $r['titre_actif'],
		'champs'       => array_map(
			function ( $c ) {
				return array( 'nom' => $c['nom'], 'libelle' => $c['libelle'], 'type' => $c['type'], 'obligatoire' => $c['obligatoire'] );
			},
			eco_ia_eq_assistant_champs()
		),
		'confirmation' => (string) $r['confirmation'],
		'etiquettes'   => array(
			'ia'        => '✦ Suggestion de l\'IA (Claude) : relisez-la et modifiez-la',
			'simule'    => '⚙ Version simulée : sans IA',
			'prudence'  => 'L\'assistant peut se tromper : vérifiez que le texte dit bien ce que vous vouliez dire.',
			'categorie' => $r['libelle_categorie'] . ' proposée : ',
			'choisir'   => 'La cocher dans la liste',
			'aucune'    => 'Pas de suggestion de texte sans IA : votre texte est gardé tel quel.',
		),
		'boutons'      => array(
			'utiliser' => 'Utiliser la suggestion',
			'garder'   => 'Garder mon texte',
		),
		'messages'     => array(
			'trop_court'          => 'Votre texte est trop court : ' . $r['min'] . ' caractères au minimum.',
			'trop_long'           => 'raccourcissez votre texte.',
			'donnee_perso_texte'  => 'Votre texte contient une donnée personnelle (e-mail, numéro de téléphone ou lien) : retirez-la.',
			'donnee_perso_titre'  => 'Votre titre contient une donnée personnelle (e-mail, numéro de téléphone ou lien) : retirez-la.',
			'donnee_perso_champ'  => 'Ce champ contient une donnée personnelle (e-mail, numéro de téléphone ou lien) : retirez-la.',
			'obligatoire'         => 'Remplissez le champ « {champ} ».',
			'date_invalide'       => '« {champ} » : choisissez une date valide, aujourd\'hui ou avant.',
			'hors_sujet'          => (string) $r['hors_sujet'],
			'attente'             => 'L\'assistant relit votre texte…',
			'erreur'              => 'La réponse tarde à venir. Vérifiez votre connexion, puis réessayez.',
			'erreur_bouton'       => 'Réessayer',
			'trop_demandes'       => 'Trop de demandes en peu de temps. Patientez quelques minutes, puis réessayez.',
			'page_expiree'        => 'La page a expiré. Rechargez-la pour continuer. Votre texte est gardé.',
			'page_expiree_bouton' => 'Recharger la page',
			'plan_b'              => 'L\'assistant n\'est pas disponible : voici une aide sans IA. Vous pouvez aussi publier sans aide.',
		),
	);
}

/**
 * La mention de transparence, au-dessus du formulaire.
 *
 * @return string
 */
function eco_ia_eq_assistant_mention() {
	$r = eco_ia_eq_assistant_reglages();
	if ( 'ia' !== eco_ia_mode() ) {
		return 'Version simulée : rien n\'est envoyé à une intelligence artificielle. Avant d\'être publié, votre texte est relu par l\'équipe.';
	}
	return 'Si vous cliquez sur « ' . $r['bouton_aider'] . ' », votre texte' . ( $r['titre_actif'] ? ' et son titre sont envoyés' : ' est envoyé' )
		. ' à une intelligence artificielle (Claude, de l\'entreprise Anthropic), qui vous propose une version plus claire et une catégorie. Vous choisissez de l\'utiliser ou non.'
		. ( eco_ia_eq_assistant_champs() ? ' Les autres champs ne lui sont pas envoyés.' : '' )
		. ' Avant d\'être publié, votre texte est relu par l\'équipe.';
}

/**
 * Code court [eco_ia_assistant].
 *
 * @return string
 */
function eco_ia_eq_page_assistant() {
	if ( ! eco_ia_eq_assistant_pret() ) {
		return current_user_can( 'manage_options' )
			? '<p>' . eco_ia_eco_html( 'L\'Assistant n\'est pas encore prêt : importez vos catégories dans Réglages › Eco IA.' ) . '</p>'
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
			'typesTheme'   => eco_ia_eq_theme_sert_assistant() ? array( 'assistant' ) : array(),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'mode'         => eco_ia_mode(),
			'bascule'      => eco_ia_eco_bascule_visible(),
			'hauteur'      => '',
			'textes'       => eco_ia_eco_typo( array( 'assistant_equipe' => eco_ia_eq_assistant_textes() ) ),
		)
	);
	$r       = eco_ia_eq_assistant_reglages();
	$version = 'ia' === eco_ia_mode() ? 'Version connectée (Claude)' : 'Version simulée (sans IA)';
	$html    = '<div class="ecologis" data-ecologis="assistant-equipe">'
		. '<p class="ecologis__version">' . eco_ia_eco_html( $version ) . '</p>'
		. eco_ia_eq_bascule()
		. '<h2 class="ecologis__titre">' . eco_ia_eco_html( $r['titre'] ) . '</h2>'
		. '<p class="ecologis__accroche">' . eco_ia_eco_html( $r['accroche'] ) . '</p>'
		. '<p class="ecologis__mention">' . eco_ia_eco_html( eco_ia_eq_assistant_mention() ) . eco_ia_lien_donnees() . '</p>'
		. '<form class="ecologis__formulaire" novalidate>';
	if ( $r['titre_actif'] ) {
		$html .= '<label class="ecologis__champ">' . eco_ia_eco_html( $r['libelle_titre'] ) . '<input type="text" name="titre" maxlength="80" /></label>';
	}
	$html .= '<label class="ecologis__champ">' . eco_ia_eco_html( $r['libelle_texte'] )
		. '<textarea name="texte" rows="5" maxlength="' . (int) $r['max'] . '" placeholder="' . esc_attr( eco_ia_eco_typo( $r['aide_texte'] ) ) . '"></textarea>'
		. '<span class="ecologis__compteur">0 / ' . (int) $r['max'] . '</span>'
		. '<span class="ecologis__rappel">' . eco_ia_eco_html( $r['rappel'] ) . '</span></label>';
	foreach ( eco_ia_eq_assistant_champs() as $c ) {
		$libelle = $c['libelle'] . ( $c['obligatoire'] ? '' : ' (facultatif)' );
		if ( 'liste' === $c['type'] ) {
			$options = '<option value="">' . eco_ia_eco_html( 'Choisissez dans la liste' ) . '</option>';
			foreach ( $c['valeurs'] as $v ) {
				$options .= '<option value="' . esc_attr( $v ) . '">' . eco_ia_eco_html( $v ) . '</option>';
			}
			$html .= '<label class="ecologis__champ">' . eco_ia_eco_html( $libelle ) . '<select name="' . esc_attr( $c['nom'] ) . '">' . $options . '</select></label>';
		} elseif ( 'date' === $c['type'] ) {
			$html .= '<label class="ecologis__champ">' . eco_ia_eco_html( $libelle ) . '<input type="date" name="' . esc_attr( $c['nom'] ) . '" max="' . esc_attr( gmdate( 'Y-m-d' ) ) . '" /></label>';
		} else {
			$html .= '<label class="ecologis__champ">' . eco_ia_eco_html( $libelle ) . '<input type="text" name="' . esc_attr( $c['nom'] ) . '" maxlength="80" /></label>';
		}
	}
	$categories = '<label><input type="radio" name="categorie" value="" checked /> ' . eco_ia_eco_html( $r['libelle_incertain'] ) . '</label>';
	foreach ( eco_ia_eq_assistant_fiches( true ) as $id => $f ) {
		$categories .= '<label><input type="radio" name="categorie" value="' . esc_attr( $id ) . '" /> ' . eco_ia_eco_html( $f['titre'] ) . '</label>';
	}
	return $html . '<fieldset class="ecologis__question"><legend>' . eco_ia_eco_html( $r['libelle_categorie'] ) . '</legend>' . $categories . '</fieldset>'
		. '<div class="ecologis__messages" aria-live="polite"></div>'
		. '<div class="ecologis__resultat"></div>'
		. '<p><button type="button" data-action="aider">' . eco_ia_eco_html( $r['bouton_aider'] ) . '</button> '
		. '<button type="submit">' . eco_ia_eco_html( $r['bouton_publier'] ) . '</button></p>'
		. '</form></div>';
}
add_shortcode( 'eco_ia_assistant', 'eco_ia_eq_page_assistant' );
