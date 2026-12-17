<?php
/**
 * Chatbot d'une équipe : Réglages › Eco IA.
 *
 * 1. Importer la base FAQ (CSV) : le site dit ce qu'il a compris (catégories, boutons)
 *    et chaque erreur avec son numéro de ligne.
 * 2. Régler : textes, messages écrits par le site, page Contact, colonnes vers l'IA, prompt.
 * La page publique se crée avec le code court [eco_ia_chatbot].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function eco_ia_eq_chatbot_reglages_init() {
	register_setting(
		'eco_ia',
		'eco_ia_eq_chatbot_reglages',
		array(
			'type'              => 'array',
			'default'           => array(),
			'sanitize_callback' => 'eco_ia_eq_chatbot_reglages_nettoyer',
		)
	);
}
add_action( 'admin_init', 'eco_ia_eq_chatbot_reglages_init' );

/**
 * Nettoie les réglages envoyés par le formulaire.
 *
 * @param mixed $valeur Valeurs reçues.
 * @return array
 */
function eco_ia_eq_chatbot_reglages_nettoyer( $valeur ) {
	if ( ! is_array( $valeur ) ) {
		$existant = get_option( 'eco_ia_eq_chatbot_reglages', array() );
		return is_array( $existant ) ? $existant : array(); // formulaire enregistré sans le bloc du Chatbot
	}
	$propre = array();
	foreach ( array( 'titre' => 120, 'accroche' => 300, 'sujet' => 600, 'hors_sujet' => 300, 'hors_base' => 300, 'sortie_libelle' => 80, 'contact_titre' => 80 ) as $cle => $max ) {
		$propre[ $cle ] = mb_substr( sanitize_text_field( (string) ( $valeur[ $cle ] ?? '' ) ), 0, $max );
	}
	$page                   = trim( sanitize_text_field( (string) ( $valeur['contact_page'] ?? '' ) ) );
	$propre['contact_page'] = preg_match( '#^(https?://|/)#i', $page ) ? $page : '';
	$colonnes               = array_diff( array_keys( eco_ia_eq_chatbot()['colonnes'] ), eco_ia_eq_chatbot_colonnes_propres() );
	$propre['vers_ia']      = array_values( array_intersect( array_map( 'strval', (array) ( $valeur['vers_ia'] ?? array() ) ), $colonnes ) );
	$propre['preset']       = eco_ia_eco_choix( $valeur['preset'] ?? '', array( 'prudent', 'equilibre', 'ouvert', 'perso' ) ) ?? 'equilibre';
	$propre['prompt']       = mb_substr( sanitize_textarea_field( (string) ( $valeur['prompt'] ?? '' ) ), 0, 8000 );
	return $propre;
}

/**
 * Contrôles propres au Chatbot, après la lecture de la base commune.
 *
 * @param array $lu Résultat de eco_ia_eq_importer_base().
 * @return string[] Erreurs (bloquantes) et remarques (préfixe « Remarque »).
 */
function eco_ia_eq_chatbot_verifier( $lu ) {
	$messages = array();
	$boutons  = 0;
	foreach ( $lu['fiches'] as $f ) {
		$b = $f['champs']['bouton'] ?? '';
		if ( '' !== trim( (string) $b ) && null === eco_ia_eq_oui( $b ) ) {
			$messages[] = "Fiche « {$f['id']} » : la colonne « bouton » doit contenir oui ou non.";
		}
		if ( $f['actif'] && false !== eco_ia_eq_oui( (string) $b ) ) {
			$boutons++;
		}
	}
	if ( ! array_intersect( array( 'categorie', 'categories' ), array_keys( $lu['colonnes'] ) ) ) {
		$messages[] = 'Remarque : pas de colonne « catégorie ». Toutes les questions seront rangées dans « Questions fréquentes ».';
	}
	if ( 0 === $boutons ) {
		$messages[] = 'Aucune fiche active avec un bouton : la FAQ du plan B serait vide.';
	}
	return $messages;
}

/**
 * Import de la base FAQ (formulaire séparé, envoi de fichier).
 */
function eco_ia_eq_chatbot_importer_action() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Accès refusé.' );
	}
	check_admin_referer( 'eco_ia_eq_chatbot_importer' );
	$rapport = array( 'ok' => array(), 'erreurs' => array() );
	if ( isset( $_POST['effacer'] ) ) {
		delete_option( 'eco_ia_eq_chatbot' );
		$rapport['ok'][] = 'La FAQ importée a été effacée. La page du Chatbot affiche « indisponible ».';
	} else {
		$f = $_FILES['faq'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! is_array( $f ) || UPLOAD_ERR_NO_FILE === (int) ( $f['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			$rapport['erreurs'][] = 'Aucun fichier choisi.';
		} elseif ( UPLOAD_ERR_OK !== (int) $f['error'] || (int) $f['size'] > 512 * 1024 ) {
			$rapport['erreurs'][] = 'Le fichier n\'a pas pu être lu (512 Ko maximum, au format CSV).';
		} else {
			$texte         = (string) file_get_contents( (string) $f['tmp_name'] );
			$lu            = eco_ia_eq_importer_base( $texte );
			$lu['erreurs'] = array_merge( $lu['erreurs'], $lu['erreurs'] ? array() : eco_ia_eq_chatbot_verifier( $lu ) );
			$lu['erreurs'] = array_merge( $lu['erreurs'], array_filter( array( eco_ia_eq_csv_remarque( $texte ) ) ) );
			$bloquantes    = array_filter( $lu['erreurs'], fn( $e ) => 0 !== strpos( $e, 'Remarque' ) );
			if ( $bloquantes ) {
				$rapport['erreurs'] = $lu['erreurs'];
			} else {
				update_option( 'eco_ia_eq_chatbot', array( 'fiches' => $lu['fiches'], 'colonnes' => $lu['colonnes'], 'importe_le' => current_time( 'mysql' ) ), false );
				$actives          = count( array_filter( $lu['fiches'], fn( $x ) => $x['actif'] ) );
				$rapport['ok'][]  = 'FAQ : ' . count( $lu['fiches'] ) . " fiche(s) importée(s), dont $actives active(s).";
				$rapport['erreurs'] = $lu['erreurs']; // remarques seulement
			}
		}
	}
	set_transient( 'eco_ia_eq_chatbot_rapport_' . get_current_user_id(), $rapport, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'options-general.php?page=eco-ia#chatbot-equipe' ) );
	exit;
}
add_action( 'admin_post_eco_ia_eq_chatbot_importer', 'eco_ia_eq_chatbot_importer_action' );

/**
 * Bloc d'import, au-dessus du formulaire principal.
 */
function eco_ia_eq_chatbot_reglages_import() {
	$base    = eco_ia_eq_chatbot();
	$cle     = 'eco_ia_eq_chatbot_rapport_' . get_current_user_id();
	$rapport = get_transient( $cle );
	delete_transient( $cle );
	?>
	<h2 id="chatbot-equipe">Votre Chatbot : la FAQ</h2>
	<?php if ( is_array( $rapport ) ) : ?>
		<?php foreach ( $rapport['ok'] as $ligne ) : ?>
			<div class="notice notice-success inline"><p><?php echo esc_html( $ligne ); ?></p></div>
		<?php endforeach; ?>
		<?php if ( $rapport['erreurs'] ) : ?>
			<div class="notice notice-<?php echo $rapport['ok'] ? 'warning' : 'error'; ?> inline"><p><strong><?php echo $rapport['ok'] ? 'À vérifier :' : 'À corriger dans votre tableur, puis importez-le à nouveau :'; ?></strong></p><ul style="list-style:disc;margin-left:2em;">
			<?php foreach ( $rapport['erreurs'] as $ligne ) : ?>
				<li><?php echo esc_html( $ligne ); ?></li>
			<?php endforeach; ?>
			</ul></div>
		<?php endif; ?>
	<?php endif; ?>
	<p>Un seul tableur, en <strong>CSV</strong> : une ligne par fiche (id · titre = la question · description = la réponse · actif · catégorie · bouton · formulations proches · précaution · page · titre de la page · source · vos champs).</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="margin:1em 0;padding:1em;border:1px solid #c3c4c7;background:#fff;">
		<input type="hidden" name="action" value="eco_ia_eq_chatbot_importer" />
		<?php wp_nonce_field( 'eco_ia_eq_chatbot_importer' ); ?>
		<p><label><strong>La FAQ</strong><br /><input type="file" name="faq" accept=".csv,text/csv" /></label></p>
		<p><button type="submit" class="button button-primary">Importer</button>
			<?php if ( $base['fiches'] ) : ?>
				<button type="submit" name="effacer" value="1" class="button" onclick="return confirm('Effacer la FAQ importée ?');">Effacer la FAQ importée</button>
			<?php endif; ?></p>
	</form>
	<?php if ( $base['importe_le'] ) : ?>
		<p>Dernier import : <?php echo esc_html( $base['importe_le'] ); ?> · <?php echo (int) count( $base['fiches'] ); ?> fiche(s), dont <?php echo (int) count( eco_ia_eq_chatbot_fiches( true ) ); ?> active(s).
			Page publique : créez une page avec le code court <code>[eco_ia_chatbot]</code>.</p>
		<details><summary>Voir la FAQ à boutons comprise par le site (plan B)</summary>
			<?php foreach ( eco_ia_eq_chatbot_categories() as $cat ) : ?>
				<p><strong><?php echo esc_html( $cat['titre'] ); ?></strong></p><ul style="list-style:disc;margin-left:2em;">
				<?php foreach ( $cat['questions'] as $q ) : ?>
					<li><?php echo esc_html( $q['id'] . ' · ' . $q['question'] . ( $q['url'] ? ' → ' . $q['page']['titre'] : '' ) . ( $q['precaution'] ? ' · avec une précaution' : '' ) ); ?></li>
				<?php endforeach; ?>
				</ul>
			<?php endforeach; ?>
			<?php
			$ia_seulement = array_filter( eco_ia_eq_chatbot_fiches( true ), fn( $f ) => empty( $f['bouton'] ) );
			if ( $ia_seulement ) :
				?>
				<p><em>Fiches sans bouton (utilisées par l'IA seulement) : <?php echo esc_html( implode( ', ', array_keys( $ia_seulement ) ) ); ?></em></p>
			<?php endif; ?>
		</details>
	<?php endif; ?>
	<?php
}
add_action( 'eco_ia_reglages_avant', 'eco_ia_eq_chatbot_reglages_import', 20 );

/**
 * Réglages du Chatbot, dans le formulaire principal.
 */
function eco_ia_eq_chatbot_reglages_champs() {
	$base = eco_ia_eq_chatbot();
	if ( ! $base['fiches'] ) {
		return;
	}
	$r    = eco_ia_eq_chatbot_reglages();
	$nom  = 'eco_ia_eq_chatbot_reglages';
	$noms = array(
		'prudent'   => 'Prudent : strictement la FAQ',
		'equilibre' => 'Équilibré : la FAQ, adaptée à la question',
		'ouvert'    => 'Ouvert : la FAQ + connaissances générales (signalées)',
		'perso'     => 'Personnalisé : le prompt ci-dessous',
	);
	$champs = array(
		'titre'          => 'Titre du chatbot',
		'accroche'       => 'Phrase d\'accueil',
		'hors_sujet'     => 'Message « hors sujet » (écrit par le site)',
		'hors_base'      => 'Message « je ne trouve pas » (écrit par le site)',
		'sortie_libelle' => 'Bouton de la FAQ quand rien ne correspond',
		'contact_titre'  => 'Nom de la page Contact',
		'contact_page'   => 'Adresse de la page Contact (/contact ou https://…)',
	);
	?>
	<h2>Votre Chatbot : réglages</h2>
	<table class="form-table" role="presentation">
		<?php foreach ( $champs as $cle => $libelle ) : ?>
			<tr><th scope="row"><label for="<?php echo esc_attr( 'cb-' . $cle ); ?>"><?php echo esc_html( $libelle ); ?></label></th>
				<td><input type="text" class="large-text" id="<?php echo esc_attr( 'cb-' . $cle ); ?>" name="<?php echo esc_attr( $nom . '[' . $cle . ']' ); ?>" value="<?php echo esc_attr( $r[ $cle ] ); ?>" /></td></tr>
		<?php endforeach; ?>
		<tr><th scope="row"><label for="cb-sujet">Votre site en 1 ou 2 phrases (pour l'IA)</label></th>
			<td><textarea id="cb-sujet" class="large-text" rows="2" name="<?php echo esc_attr( $nom . '[sujet]' ); ?>"><?php echo esc_textarea( $r['sujet'] ); ?></textarea>
			<p class="description">Par exemple : « [Nom du site], un site belge (Bruxelles) qui aide [qui ?] à [faire quoi ?]. » Remplace <code>{sujet}</code> dans le prompt.</p></td></tr>
		<tr><th scope="row">Colonnes qui partent vers l'IA</th>
			<td><?php
			$libres = array_diff_key( $base['colonnes'], array_flip( eco_ia_eq_chatbot_colonnes_propres() ) );
			if ( $libres ) :
				foreach ( $libres as $cle => $libelle ) :
					?>
					<label style="display:block;"><input type="checkbox" name="<?php echo esc_attr( $nom . '[vers_ia][]' ); ?>" value="<?php echo esc_attr( $cle ); ?>" <?php checked( in_array( $cle, (array) $r['vers_ia'], true ) ); ?> /> <?php echo esc_html( $libelle ); ?></label>
					<?php
				endforeach;
			else :
				?>
				<p class="description">Aucune colonne en plus dans votre FAQ.</p>
			<?php endif; ?>
			<p class="description">L'id, la question, la réponse et les formulations proches partent toujours vers l'IA. La page, la précaution et la source restent sur le site. Ne cochez jamais une colonne qui contient une donnée personnelle.</p></td></tr>
		<tr><th scope="row">Prompt de l'IA</th>
			<td><?php foreach ( $noms as $valeur => $libelle ) : ?>
				<label style="display:block;"><input type="radio" name="<?php echo esc_attr( $nom . '[preset]' ); ?>" value="<?php echo esc_attr( $valeur ); ?>" <?php checked( $r['preset'], $valeur ); ?> /> <?php echo esc_html( $libelle ); ?></label>
			<?php endforeach; ?>
			<p>Variables : <code>{sujet}</code> <code>{faq}</code> <code>{historique}</code> <code>{question}</code></p>
			<textarea name="<?php echo esc_attr( $nom . '[prompt]' ); ?>" rows="10" class="large-text code"><?php echo esc_textarea( '' !== trim( (string) $r['prompt'] ) ? $r['prompt'] : eco_ia_eq_chatbot_prereglages()['equilibre'] ); ?></textarea>
			<p class="description">Le format de réponse (JSON) est ajouté par le site après votre prompt : il n'est pas modifiable.</p>
			<details><summary>Voir les 3 préréglages</summary>
				<?php foreach ( array( 'prudent', 'equilibre', 'ouvert' ) as $p ) : ?>
					<p><strong><?php echo esc_html( $noms[ $p ] ); ?></strong></p>
					<pre style="white-space:pre-wrap;background:#f6f7f7;padding:.8em;"><?php echo esc_html( eco_ia_eq_chatbot_prereglages()[ $p ] . eco_ia_eq_chatbot_format() ); ?></pre>
				<?php endforeach; ?>
			</details></td></tr>
	</table>
	<?php
}
add_action( 'eco_ia_reglages_champs', 'eco_ia_eq_chatbot_reglages_champs', 6 );
