<?php
/**
 * Réglage unique : version simulée ou version connectée à l'IA.
 *
 * Utile en démonstration : on bascule d'une version à l'autre sans toucher au
 * code, et on montre aux étudiant·es ce que change la connexion à l'IA.
 *
 * Priorité : constante ECO_IA_MODE (wp-config.php) > option > 'ia'.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Le mode actif.
 *
 * @return string 'ia' (connecté à Claude) ou 'simule' (plan B du thème).
 */
function eco_ia_mode() {
	// Version simulée par défaut (0.6.0) : un site neuf ne tente aucun appel à l'IA
	// tant que la version connectée n'a pas été choisie dans Réglages › Eco IA.
	$mode = defined( 'ECO_IA_MODE' ) ? ECO_IA_MODE : get_option( 'eco_ia_mode', 'simule' );
	return 'ia' === $mode ? 'ia' : 'simule';
}

/**
 * La démo du cours est-elle active sur ce site ?
 *
 * - ZIP des étudiant·es : la démo n'y est pas (dossier de la démo absent) : jamais.
 * - Version de démonstration (dépôt GitHub) : active dès l'installation, avec son
 *   menu « Observations » ; elle se coupe dans Réglages › Eco IA.
 *
 * @return bool
 */
function eco_ia_demo_active() {
	if ( ! defined( 'ECO_IA_AVEC_DEMO' ) || ! ECO_IA_AVEC_DEMO ) {
		return false;
	}
	return 'non' !== get_option( 'eco_ia_demo', 'oui' );
}

function eco_ia_reglages_init() {
	register_setting(
		'eco_ia',
		'eco_ia_mode',
		array(
			'type'              => 'string',
			'default'           => 'simule',
			'sanitize_callback' => function ( $valeur ) {
				return 'ia' === $valeur ? 'ia' : 'simule';
			},
		)
	);
	register_setting(
		'eco_ia',
		'eco_ia_demo',
		array(
			'type'              => 'string',
			'default'           => 'oui',
			'sanitize_callback' => function ( $valeur ) {
				return 'oui' === $valeur ? 'oui' : 'non';
			},
		)
	);
	register_setting(
		'eco_ia',
		'eco_ia_page_donnees',
		array(
			'type'              => 'string',
			'default'           => '',
			'sanitize_callback' => function ( $valeur ) {
				$valeur = trim( sanitize_text_field( (string) $valeur ) );
				return preg_match( '#^(https?://|/)#i', $valeur ) ? $valeur : '';
			},
		)
	);
}

/**
 * Le lien « En savoir plus sur vos données » placé sous chaque mention de
 * transparence (réglage « Page Données personnelles » de Réglages › Eco IA).
 *
 * @return string HTML (vide si la page n'est pas réglée).
 */
function eco_ia_lien_donnees() {
	$page = (string) get_option( 'eco_ia_page_donnees', '' );
	if ( '' === $page ) {
		return '';
	}
	$url = '/' === $page[0] && function_exists( 'home_url' ) ? home_url( $page ) : $page;
	return ' <a class="eco-ia-lien-donnees" href="' . esc_url( $url ) . '">En savoir plus sur vos données</a>';
}
add_action( 'admin_init', 'eco_ia_reglages_init' );

function eco_ia_reglages_menu() {
	add_options_page( 'Eco IA', 'Eco IA', 'manage_options', 'eco-ia', 'eco_ia_reglages_page' );
}
add_action( 'admin_menu', 'eco_ia_reglages_menu' );

function eco_ia_reglages_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$mode = eco_ia_mode();
	?>
	<div class="wrap">
		<h1>Eco IA</h1>
		<p>Choisissez la version des fonctionnalités IA du site.</p>
		<?php do_action( 'eco_ia_reglages_avant' ); // formulaires séparés (tableurs du Coach d'une équipe) ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'eco_ia' ); ?>
			<fieldset>
				<label>
					<input type="radio" name="eco_ia_mode" value="simule" <?php checked( $mode, 'simule' ); ?> />
					Version simulée : règles fixes, aucun appel à l'IA
				</label><br />
				<label>
					<input type="radio" name="eco_ia_mode" value="ia" <?php checked( $mode, 'ia' ); ?> />
					Version connectée : Claude répond (repli simulé si l'IA est indisponible)
				</label>
			</fieldset>
			<?php if ( defined( 'ECO_IA_MODE' ) ) : ?>
				<p><em>La constante ECO_IA_MODE de wp-config.php impose le mode actuel.</em></p>
			<?php endif; ?>
			<h2>Page Données personnelles</h2>
			<p>
				<label for="eco_ia_page_donnees">Adresse de votre page Données personnelles (<code>/donnees-personnelles</code> ou <code>https://…</code>)</label><br />
				<input type="text" class="regular-text" id="eco_ia_page_donnees" name="eco_ia_page_donnees" value="<?php echo esc_attr( (string) get_option( 'eco_ia_page_donnees', '' ) ); ?>" />
				<br /><span class="description">Un lien « En savoir plus sur vos données » s'ajoute sous la mention de transparence de votre fonctionnalité.</span>
			</p>
			<?php do_action( 'eco_ia_reglages_champs' ); ?>
			<?php submit_button(); ?>
		</form>
		<?php do_action( 'eco_ia_reglages_apres' ); // formulaires séparés (pages et menu de la démo) ?>
		<p>
			La clé d'API se saisit dans <strong>Réglages › Connecteurs</strong>, jamais dans le code.
			<?php echo function_exists( 'wp_ai_client_prompt' ) ? '' : ' <strong>Attention : cette version de WordPress ne propose pas le client IA (WordPress 7.0 minimum).</strong>'; ?>
		</p>
	</div>
	<?php
}
