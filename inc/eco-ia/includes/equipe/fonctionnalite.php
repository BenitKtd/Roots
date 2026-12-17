<?php
/**
 * La fonctionnalité du binôme (0.6.0), tout en haut de Réglages › Eco IA.
 *
 * Coach sans champ libre, Coach avec champ libre, Chatbot, Assistant ou Caméra.
 * Le choix crée SEULEMENT ce qui sert à cette fonctionnalité, rien d'autre :
 *   - sa page, en brouillon, avec son code court (si aucune page ne le contient déjà) ;
 *   - pour l'Assistant : le menu des textes reçus et la page publique des textes relus (en brouillon).
 * Les blocs d'import et de réglage des autres fonctionnalités sont masqués.
 * Rien n'est supprimé quand on change d'avis : les pages créées restent.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Les 5 fonctionnalités possibles, avec leurs pages.
 *
 * @return array[] clé => { nom, bloc (fonctionnalité des réglages), pages : [ [ titre, adresse, code court ] ] }
 */
function eco_ia_eq_fonctionnalites() {
	$coach = array( array( 'Coach', 'coach', '[eco_ia_coach]' ) );
	return array(
		'coach'       => array( 'nom' => 'Coach sans champ libre', 'bloc' => 'coach', 'pages' => $coach ),
		'coach-libre' => array( 'nom' => 'Coach avec champ libre', 'bloc' => 'coach', 'pages' => $coach ),
		'chatbot'     => array( 'nom' => 'Chatbot', 'bloc' => 'chatbot', 'pages' => array( array( 'Chatbot', 'chatbot', '[eco_ia_chatbot]' ) ) ),
		'assistant'   => array(
			'nom'   => 'Assistant',
			'bloc'  => 'assistant',
			'pages' => array(
				array( 'Partager un contenu', 'partager-un-contenu', '[eco_ia_assistant]' ),
				array( 'Contenus partagés', 'contenus-partages', '[eco_ia_contributions lien="/partager-un-contenu"]' ),
			),
		),
		'camera'      => array( 'nom' => 'Caméra', 'bloc' => 'camera', 'pages' => array( array( 'Caméra', 'camera', '[eco_ia_camera]' ) ) ),
	);
}

/**
 * La fonctionnalité choisie par le binôme.
 * Pour le Coach, la case « Champ libre » de ses réglages fait foi (avec ou sans).
 *
 * @return string '' (pas encore choisie), coach, coach-libre, chatbot, assistant ou camera.
 */
function eco_ia_eq_fonctionnalite() {
	$choix = (string) get_option( 'eco_ia_fonctionnalite', '' );
	if ( 'coach' === $choix || 'coach-libre' === $choix ) {
		return ! empty( eco_ia_eq_reglages()['champ_libre'] ) ? 'coach-libre' : 'coach';
	}
	return isset( eco_ia_eq_fonctionnalites()[ $choix ] ) ? $choix : '';
}

/**
 * La page du site qui contient déjà ce code court (hors corbeille), s'il y en a une.
 *
 * @param string $code Code court, ex. « [eco_ia_coach] ».
 * @return int Identifiant de la page, 0 si aucune.
 */
function eco_ia_eq_page_avec_code( $code ) {
	global $wpdb;
	$debut = strtok( $code, ' ]' ); // « [eco_ia_contributions lien=… ] » → « [eco_ia_contributions »
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND ( post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID LIMIT 1",
			'%' . $wpdb->esc_like( $debut . ']' ) . '%',
			'%' . $wpdb->esc_like( $debut . ' ' ) . '%'
		)
	);
}

/**
 * Crée les pages de la fonctionnalité qui manquent, en brouillon.
 *
 * @param string $choix Fonctionnalité.
 * @return array[] Les pages : { id, titre, creee (bool) }.
 */
function eco_ia_eq_creer_pages( $choix ) {
	$f = eco_ia_eq_fonctionnalites()[ $choix ] ?? null;
	if ( ! $f ) {
		return array();
	}
	$pages = array();
	foreach ( $f['pages'] as $p ) {
		list( $titre, $adresse, $code ) = $p;
		$id    = eco_ia_eq_page_avec_code( $code );
		$creee = false;
		if ( ! $id ) {
			$id    = (int) wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => $titre,
					'post_name'    => $adresse,
					'post_content' => "<!-- wp:shortcode -->\n" . $code . "\n<!-- /wp:shortcode -->",
				)
			);
			$creee = $id > 0;
		}
		if ( $id > 0 ) {
			$pages[] = array( 'id' => $id, 'titre' => get_the_title( $id ), 'creee' => $creee );
		}
	}
	return $pages;
}

/**
 * Enregistre le choix (formulaire séparé, en haut de Réglages › Eco IA).
 */
function eco_ia_eq_fonctionnalite_action() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Accès refusé.' );
	}
	check_admin_referer( 'eco_ia_eq_fonctionnalite' );
	$choix = sanitize_key( (string) ( $_POST['fonctionnalite'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( '' === $choix && ECO_IA_AVEC_DEMO ) {
		delete_option( 'eco_ia_fonctionnalite' ); // version de démonstration : tous les blocs
	} elseif ( isset( eco_ia_eq_fonctionnalites()[ $choix ] ) ) {
		update_option( 'eco_ia_fonctionnalite', $choix, false );
		if ( 'coach' === $choix || 'coach-libre' === $choix ) {
			$r                = get_option( 'eco_ia_eq_coach_reglages', array() );
			$r                = is_array( $r ) ? $r : array();
			$r['champ_libre'] = 'coach-libre' === $choix;
			update_option( 'eco_ia_eq_coach_reglages', $r );
		}
		set_transient( 'eco_ia_eq_pages_' . get_current_user_id(), eco_ia_eq_creer_pages( $choix ), 10 * MINUTE_IN_SECONDS );
	}
	wp_safe_redirect( admin_url( 'options-general.php?page=eco-ia' ) );
	exit;
}
add_action( 'admin_post_eco_ia_eq_fonctionnalite', 'eco_ia_eq_fonctionnalite_action' );

/**
 * À l'activation de l'extension : si le binôme avait déjà choisi (réinstallation),
 * on recrée la page qui manque. Sinon, rien : l'extension attend le choix.
 */
function eco_ia_eq_activation() {
	$choix = eco_ia_eq_fonctionnalite();
	if ( '' !== $choix ) {
		eco_ia_eq_creer_pages( $choix );
	}
}

/**
 * Les blocs (import et réglages) à afficher : ceux de la fonctionnalité choisie.
 * Rien de choisi : aucun bloc dans le ZIP des étudiant·es (on choisit d'abord),
 * tous les blocs dans la version de démonstration.
 *
 * @return string[] coach, chatbot, assistant, camera.
 */
function eco_ia_eq_blocs_visibles() {
	$tous  = array( 'coach', 'chatbot', 'assistant', 'camera' );
	$choix = eco_ia_eq_fonctionnalite();
	if ( '' !== $choix ) {
		return array( eco_ia_eq_fonctionnalites()[ $choix ]['bloc'] );
	}
	return ECO_IA_AVEC_DEMO ? $tous : array();
}

/**
 * Masque les blocs des autres fonctionnalités, avant l'affichage de Réglages › Eco IA.
 */
function eco_ia_eq_masquer_blocs() {
	$blocs   = array(
		'coach'     => array( array( 'eco_ia_reglages_avant', 'eco_ia_eq_reglages_import', 10 ), array( 'eco_ia_reglages_champs', 'eco_ia_eq_reglages_champs', 5 ) ),
		'chatbot'   => array( array( 'eco_ia_reglages_avant', 'eco_ia_eq_chatbot_reglages_import', 20 ), array( 'eco_ia_reglages_champs', 'eco_ia_eq_chatbot_reglages_champs', 6 ) ),
		'assistant' => array( array( 'eco_ia_reglages_avant', 'eco_ia_eq_assistant_reglages_import', 30 ), array( 'eco_ia_reglages_champs', 'eco_ia_eq_assistant_reglages_champs', 7 ) ),
		'camera'    => array( array( 'eco_ia_reglages_avant', 'eco_ia_eq_camera_reglages_import', 40 ), array( 'eco_ia_reglages_champs', 'eco_ia_eq_camera_reglages_champs', 8 ) ),
	);
	$visibles = eco_ia_eq_blocs_visibles();
	foreach ( $blocs as $bloc => $crochets ) {
		if ( ! in_array( $bloc, $visibles, true ) ) {
			foreach ( $crochets as $c ) {
				remove_action( $c[0], $c[1], $c[2] );
			}
		}
	}
}
add_action( 'load-settings_page_eco-ia', 'eco_ia_eq_masquer_blocs' );

/**
 * Le bloc « Votre fonctionnalité », tout en haut de Réglages › Eco IA.
 */
function eco_ia_eq_fonctionnalite_bloc() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$choix = eco_ia_eq_fonctionnalite();
	$cle   = 'eco_ia_eq_pages_' . get_current_user_id();
	$pages = get_transient( $cle );
	delete_transient( $cle );
	?>
	<h2 id="fonctionnalite">Votre fonctionnalité</h2>
	<?php if ( is_array( $pages ) ) : ?>
		<?php foreach ( $pages as $p ) : ?>
			<div class="notice notice-success inline"><p>
				<?php echo $p['creee'] ? 'Page créée en brouillon : ' : 'Page déjà présente : '; ?>
				<a href="<?php echo esc_url( get_edit_post_link( $p['id'] ) ); ?>"><?php echo esc_html( $p['titre'] ); ?></a>
				(<?php echo esc_html( get_post_status( $p['id'] ) === 'publish' ? 'publiée' : 'brouillon' ); ?>).
			</p></div>
		<?php endforeach; ?>
	<?php endif; ?>
	<p>Choisissez la fonctionnalité de votre binôme. L'extension crée <strong>seulement</strong> sa page (en brouillon, avec le code court)<?php echo '' === $choix || 'assistant' === $choix ? ' et, pour l\'Assistant, le menu des textes reçus' : ''; ?>. Seuls les réglages de cette fonctionnalité s'affichent ensuite.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:1em 0;padding:1em;border:1px solid #c3c4c7;background:#fff;">
		<input type="hidden" name="action" value="eco_ia_eq_fonctionnalite" />
		<?php wp_nonce_field( 'eco_ia_eq_fonctionnalite' ); ?>
		<?php foreach ( eco_ia_eq_fonctionnalites() as $valeur => $f ) : ?>
			<label style="display:block;margin:.3em 0;"><input type="radio" name="fonctionnalite" value="<?php echo esc_attr( $valeur ); ?>" <?php checked( $choix, $valeur ); ?> required /> <?php echo esc_html( $f['nom'] ); ?></label>
		<?php endforeach; ?>
		<?php if ( ECO_IA_AVEC_DEMO ) : ?>
			<label style="display:block;margin:.3em 0;"><input type="radio" name="fonctionnalite" value="" <?php checked( $choix, '' ); ?> /> Toutes (version de démonstration du cours : tous les blocs affichés)</label>
		<?php endif; ?>
		<p><button type="submit" class="button button-primary">Enregistrer ce choix</button></p>
		<?php if ( '' !== $choix ) : ?>
			<p class="description">Vous changez d'avis ? Choisissez une autre fonctionnalité : la page déjà créée reste (supprimez-la dans Pages si elle ne sert plus).</p>
		<?php endif; ?>
	</form>
	<?php if ( '' !== $choix ) : ?>
		<p>Votre fonctionnalité : <strong><?php echo esc_html( eco_ia_eq_fonctionnalites()[ $choix ]['nom'] ); ?></strong>.
			<?php foreach ( eco_ia_eq_fonctionnalites()[ $choix ]['pages'] as $p ) : ?>
				<?php $id = eco_ia_eq_page_avec_code( $p[2] ); ?>
				<?php if ( $id ) : ?>
					Page <a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>"><?php echo esc_html( get_the_title( $id ) ); ?></a> (<?php echo esc_html( 'publish' === get_post_status( $id ) ? 'publiée' : 'brouillon : publiez-la quand elle est prête' ); ?>).
				<?php else : ?>
					Aucune page ne contient <code><?php echo esc_html( $p[2] ); ?></code> : enregistrez à nouveau votre choix pour la recréer.
				<?php endif; ?>
			<?php endforeach; ?>
		</p>
	<?php elseif ( ! ECO_IA_AVEC_DEMO ) : ?>
		<p><strong>Étape suivante :</strong> choisissez votre fonctionnalité ci-dessus. L'import de vos tableurs s'affiche ensuite.</p>
	<?php endif; ?>
	<?php
}
add_action( 'eco_ia_reglages_avant', 'eco_ia_eq_fonctionnalite_bloc', 0 );

/**
 * Tant que rien n'est choisi (ZIP des étudiant·es), un rappel sur les autres écrans d'administration.
 */
function eco_ia_eq_fonctionnalite_rappel() {
	if ( ECO_IA_AVEC_DEMO || '' !== eco_ia_eq_fonctionnalite() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$ecran = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $ecran && 'settings_page_eco-ia' === $ecran->id ) {
		return;
	}
	echo '<div class="notice notice-info"><p>Eco IA est activée. Étape suivante : <a href="' . esc_url( admin_url( 'options-general.php?page=eco-ia' ) ) . '">choisissez votre fonctionnalité dans Réglages › Eco IA</a>.</p></div>';
}
add_action( 'admin_notices', 'eco_ia_eq_fonctionnalite_rappel' );
