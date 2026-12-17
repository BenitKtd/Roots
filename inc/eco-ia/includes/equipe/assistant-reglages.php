<?php
/**
 * Assistant d'une équipe : Réglages › Eco IA.
 *
 * 1. Importer les catégories (CSV) : le site dit ce qu'il a compris (catégories, mots-clés)
 *    et chaque erreur avec son numéro de ligne.
 * 2. Régler : textes de la page, formulaire (titre, longueur, champs en plus), plan B
 *    (catégorie par défaut, modèle de phrase), messages, colonnes vers l'IA, prompt.
 * La page publique se crée avec le code court [eco_ia_assistant].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Nombre maximum de catégories actives (contrat commun : 20). */
const ECO_IA_EQ_ASSISTANT_MAX_CATEGORIES = 20;

function eco_ia_eq_assistant_reglages_init() {
	register_setting(
		'eco_ia',
		'eco_ia_eq_assistant_reglages',
		array(
			'type'              => 'array',
			'default'           => array(),
			'sanitize_callback' => 'eco_ia_eq_assistant_reglages_nettoyer',
		)
	);
}
add_action( 'admin_init', 'eco_ia_eq_assistant_reglages_init' );

/**
 * Nettoie les réglages envoyés par le formulaire.
 *
 * @param mixed $valeur Valeurs reçues.
 * @return array
 */
function eco_ia_eq_assistant_reglages_nettoyer( $valeur ) {
	if ( ! is_array( $valeur ) ) {
		$existant = get_option( 'eco_ia_eq_assistant_reglages', array() );
		return is_array( $existant ) ? $existant : array(); // formulaire enregistré sans le bloc de l'Assistant
	}
	$propre = array();
	$textes = array(
		'titre'             => 120,
		'accroche'          => 300,
		'libelle_titre'     => 80,
		'libelle_texte'     => 80,
		'aide_texte'        => 200,
		'rappel'            => 300,
		'libelle_categorie' => 60,
		'libelle_incertain' => 60,
		'bouton_aider'      => 60,
		'bouton_publier'    => 60,
		'hors_sujet'        => 300,
		'prudence'          => 300,
		'confirmation'      => 300,
		'nom_contributions' => 40,
		'modele'            => 300,
		'sujet'             => 600,
	);
	foreach ( $textes as $cle => $max ) {
		$propre[ $cle ] = mb_substr( sanitize_text_field( (string) ( $valeur[ $cle ] ?? '' ) ), 0, $max );
	}
	$propre['titre_actif'] = ! empty( $valeur['titre_actif'] );
	$propre['min']         = max( 10, min( 2000, (int) ( $valeur['min'] ?? 10 ) ) );
	$propre['max']         = max( $propre['min'], min( 2000, (int) ( $valeur['max'] ?? 2000 ) ) );
	$propre['champs']      = array();
	foreach ( array_slice( (array) ( $valeur['champs'] ?? array() ), 0, ECO_IA_EQ_ASSISTANT_CHAMPS ) as $c ) {
		$c                  = (array) $c;
		$propre['champs'][] = array(
			'libelle'     => mb_substr( sanitize_text_field( (string) ( $c['libelle'] ?? '' ) ), 0, 60 ),
			'type'        => eco_ia_eco_choix( $c['type'] ?? '', array( 'liste', 'date', 'texte' ) ) ?? 'texte',
			'valeurs'     => mb_substr( sanitize_text_field( (string) ( $c['valeurs'] ?? '' ) ), 0, 1000 ),
			'obligatoire' => ! empty( $c['obligatoire'] ),
		);
	}
	$actives                    = eco_ia_eq_assistant_fiches( true );
	$propre['categorie_defaut'] = eco_ia_eq_id_connu( $actives, $valeur['categorie_defaut'] ?? '' );
	$colonnes                   = array_diff( array_keys( eco_ia_eq_assistant()['colonnes'] ), eco_ia_eq_assistant_colonnes_propres() );
	$propre['vers_ia']          = array_values( array_intersect( array_map( 'strval', (array) ( $valeur['vers_ia'] ?? array() ) ), $colonnes ) );
	$propre['preset']           = eco_ia_eco_choix( $valeur['preset'] ?? '', array( 'prudent', 'equilibre', 'ouvert', 'perso' ) ) ?? 'equilibre';
	$propre['prompt']           = mb_substr( sanitize_textarea_field( (string) ( $valeur['prompt'] ?? '' ) ), 0, 8000 );
	return $propre;
}

/**
 * Contrôles propres à l'Assistant, après la lecture de la base commune.
 *
 * @param array $lu Résultat de eco_ia_eq_importer_base().
 * @return string[] Erreurs (bloquantes) et remarques (préfixe « Remarque »).
 */
function eco_ia_eq_assistant_verifier( $lu ) {
	$messages = array();
	$actives  = array_filter( $lu['fiches'], fn( $f ) => $f['actif'] );
	if ( count( $actives ) > ECO_IA_EQ_ASSISTANT_MAX_CATEGORIES ) {
		$messages[] = 'Trop de catégories actives : ' . ECO_IA_EQ_ASSISTANT_MAX_CATEGORIES . ' au maximum (contrat commun).';
	}
	if ( ! $actives ) {
		$messages[] = 'Aucune catégorie active : mettez « oui » dans la colonne actif.';
	}
	$colonne = array_values( array_intersect( eco_ia_eq_assistant_colonnes_propres(), array_keys( $lu['colonnes'] ) ) );
	if ( ! $colonne ) {
		$messages[] = 'Remarque : pas de colonne « mots-clés ». Sans IA, le site proposera toujours la catégorie par défaut (réglage), ou aucune.';
		return $messages;
	}
	$vus = array();
	foreach ( $actives as $f ) {
		foreach ( array_filter( array_map( 'trim', explode( ';', (string) ( $f['champs'][ $colonne[0] ] ?? '' ) ) ), 'strlen' ) as $mot ) {
			$cle = mb_strtolower( remove_accents( $mot ) );
			if ( isset( $vus[ $cle ] ) && $vus[ $cle ] !== $f['id'] ) {
				$messages[] = "Remarque : le mot-clé « $mot » est dans deux catégories ({$vus[ $cle ]} et {$f['id']}). Sans IA, la première du tableur l'emporte toujours.";
			}
			$vus[ $cle ] = $f['id'];
		}
	}
	return $messages;
}

/**
 * Import des catégories (formulaire séparé, envoi de fichier).
 */
function eco_ia_eq_assistant_importer_action() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Accès refusé.' );
	}
	check_admin_referer( 'eco_ia_eq_assistant_importer' );
	$rapport = array( 'ok' => array(), 'erreurs' => array() );
	if ( isset( $_POST['effacer'] ) ) {
		delete_option( 'eco_ia_eq_assistant' );
		$rapport['ok'][] = 'Les catégories importées ont été effacées. La page de l\'Assistant affiche « indisponible ».';
	} else {
		$f = $_FILES['categories'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! is_array( $f ) || UPLOAD_ERR_NO_FILE === (int) ( $f['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			$rapport['erreurs'][] = 'Aucun fichier choisi.';
		} elseif ( UPLOAD_ERR_OK !== (int) $f['error'] || (int) $f['size'] > 512 * 1024 ) {
			$rapport['erreurs'][] = 'Le fichier n\'a pas pu être lu (512 Ko maximum, au format CSV).';
		} else {
			$texte         = (string) file_get_contents( (string) $f['tmp_name'] );
			$lu            = eco_ia_eq_importer_base( $texte );
			$lu['erreurs'] = array_merge( $lu['erreurs'], $lu['erreurs'] ? array() : eco_ia_eq_assistant_verifier( $lu ) );
			$lu['erreurs'] = array_merge( $lu['erreurs'], array_filter( array( eco_ia_eq_csv_remarque( $texte ) ) ) );
			$bloquantes    = array_filter( $lu['erreurs'], fn( $e ) => 0 !== strpos( $e, 'Remarque' ) );
			if ( $bloquantes ) {
				$rapport['erreurs'] = $lu['erreurs'];
			} else {
				update_option( 'eco_ia_eq_assistant', array( 'fiches' => $lu['fiches'], 'colonnes' => $lu['colonnes'], 'importe_le' => current_time( 'mysql' ) ), false );
				$actives            = count( array_filter( $lu['fiches'], fn( $x ) => $x['actif'] ) );
				$rapport['ok'][]    = 'Catégories : ' . count( $lu['fiches'] ) . " importée(s), dont $actives active(s).";
				$rapport['erreurs'] = $lu['erreurs']; // remarques seulement
			}
		}
	}
	set_transient( 'eco_ia_eq_assistant_rapport_' . get_current_user_id(), $rapport, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'options-general.php?page=eco-ia#assistant-equipe' ) );
	exit;
}
add_action( 'admin_post_eco_ia_eq_assistant_importer', 'eco_ia_eq_assistant_importer_action' );

/**
 * Bloc d'import, au-dessus du formulaire principal.
 */
function eco_ia_eq_assistant_reglages_import() {
	$base    = eco_ia_eq_assistant();
	$cle     = 'eco_ia_eq_assistant_rapport_' . get_current_user_id();
	$rapport = get_transient( $cle );
	delete_transient( $cle );
	?>
	<h2 id="assistant-equipe">Votre Assistant : les catégories</h2>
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
	<p>Un seul tableur, en <strong>CSV</strong> : une ligne par catégorie (id · titre = le nom de la catégorie · description · actif · mots-clés · précaution · source · vos champs).</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="margin:1em 0;padding:1em;border:1px solid #c3c4c7;background:#fff;">
		<input type="hidden" name="action" value="eco_ia_eq_assistant_importer" />
		<?php wp_nonce_field( 'eco_ia_eq_assistant_importer' ); ?>
		<p><label><strong>Les catégories</strong><br /><input type="file" name="categories" accept=".csv,text/csv" /></label></p>
		<p><button type="submit" class="button button-primary">Importer</button>
			<?php if ( $base['fiches'] ) : ?>
				<button type="submit" name="effacer" value="1" class="button" onclick="return confirm('Effacer les catégories importées ?');">Effacer les catégories importées</button>
			<?php endif; ?></p>
	</form>
	<?php if ( $base['importe_le'] ) : ?>
		<p>Dernier import : <?php echo esc_html( $base['importe_le'] ); ?> · <?php echo (int) count( $base['fiches'] ); ?> catégorie(s), dont <?php echo (int) count( eco_ia_eq_assistant_fiches( true ) ); ?> active(s).
			Page publique : créez une page avec le code court <code>[eco_ia_assistant]</code>.</p>
		<details><summary>Voir les catégories comprises par le site (et leurs mots-clés pour le plan B)</summary><ol>
			<?php foreach ( eco_ia_eq_assistant_fiches( true ) as $id => $f ) : ?>
				<li><?php echo esc_html( $id . ' · ' . $f['titre'] ); ?> — <em><?php echo esc_html( $f['mots'] ? implode( ' · ', $f['mots'] ) : '(aucun mot-clé)' ); ?></em><?php echo '' !== trim( (string) $f['precaution'] ) ? esc_html( ' · avec une précaution' ) : ''; ?></li>
			<?php endforeach; ?>
		</ol></details>
	<?php endif; ?>
	<?php
}
add_action( 'eco_ia_reglages_avant', 'eco_ia_eq_assistant_reglages_import', 30 );

/**
 * Une ligne de réglage « texte ».
 *
 * @param string $nom     Nom de l'option.
 * @param string $cle     Clé du réglage.
 * @param string $libelle Libellé.
 * @param string $valeur  Valeur.
 * @param string $aide    Aide sous le champ (facultative).
 */
function eco_ia_eq_assistant_ligne( $nom, $cle, $libelle, $valeur, $aide = '' ) {
	?>
	<tr><th scope="row"><label for="<?php echo esc_attr( 'as-' . $cle ); ?>"><?php echo esc_html( $libelle ); ?></label></th>
		<td><input type="text" class="large-text" id="<?php echo esc_attr( 'as-' . $cle ); ?>" name="<?php echo esc_attr( $nom . '[' . $cle . ']' ); ?>" value="<?php echo esc_attr( $valeur ); ?>" />
		<?php if ( $aide ) : ?><p class="description"><?php echo esc_html( $aide ); ?></p><?php endif; ?></td></tr>
	<?php
}

/**
 * Réglages de l'Assistant, dans le formulaire principal.
 */
function eco_ia_eq_assistant_reglages_champs() {
	$base = eco_ia_eq_assistant();
	if ( ! $base['fiches'] ) {
		return;
	}
	$r    = eco_ia_eq_assistant_reglages();
	$nom  = 'eco_ia_eq_assistant_reglages';
	$noms = array(
		'prudent'   => 'Prudent : orthographe et clarté seulement',
		'equilibre' => 'Équilibré : un texte plus clair, sans rien inventer',
		'ouvert'    => 'Ouvert : peut ajouter une information (signalée)',
		'perso'     => 'Personnalisé : le prompt ci-dessous',
	);
	?>
	<h2>Votre Assistant : réglages</h2>
	<h3>La page</h3>
	<table class="form-table" role="presentation">
		<?php
		eco_ia_eq_assistant_ligne( $nom, 'titre', 'Titre de la page', $r['titre'] );
		eco_ia_eq_assistant_ligne( $nom, 'accroche', 'Phrase d\'accroche', $r['accroche'] );
		eco_ia_eq_assistant_ligne( $nom, 'bouton_aider', 'Bouton de l\'aide à la rédaction', $r['bouton_aider'] );
		eco_ia_eq_assistant_ligne( $nom, 'bouton_publier', 'Bouton de publication', $r['bouton_publier'] );
		eco_ia_eq_assistant_ligne( $nom, 'confirmation', 'Message après l\'envoi', $r['confirmation'], 'Dites que le texte attend la relecture de l\'équipe.' );
		eco_ia_eq_assistant_ligne( $nom, 'nom_contributions', 'Nom des textes reçus, dans l\'administration', $r['nom_contributions'], 'Par exemple : Annonces, Avis, Observations. Ils arrivent « en attente de relecture ».' . ( 'eco_observation' === eco_ia_eq_type_textes() ? ' Démo du cours active : ils arrivent dans le menu « Observations » de la démo (un seul menu).' : '' ) );
		?>
	</table>
	<h3>Le formulaire</h3>
	<table class="form-table" role="presentation">
		<tr><th scope="row">Titre</th>
			<td><label><input type="checkbox" name="<?php echo esc_attr( $nom . '[titre_actif]' ); ?>" value="1" <?php checked( ! empty( $r['titre_actif'] ) ); ?> /> Demander un titre (80 caractères au maximum ; il part vers l'IA avec le texte)</label></td></tr>
		<?php
		eco_ia_eq_assistant_ligne( $nom, 'libelle_titre', 'Nom du champ titre', $r['libelle_titre'] );
		eco_ia_eq_assistant_ligne( $nom, 'libelle_texte', 'Nom du champ texte', $r['libelle_texte'] );
		eco_ia_eq_assistant_ligne( $nom, 'aide_texte', 'Aide dans le champ texte', $r['aide_texte'] );
		eco_ia_eq_assistant_ligne( $nom, 'rappel', 'Rappel sous le champ texte', $r['rappel'] );
		?>
		<tr><th scope="row">Longueur du texte</th>
			<td><label>de <input type="number" min="10" max="2000" name="<?php echo esc_attr( $nom . '[min]' ); ?>" value="<?php echo (int) $r['min']; ?>" /></label>
				<label>à <input type="number" min="10" max="2000" name="<?php echo esc_attr( $nom . '[max]' ); ?>" value="<?php echo (int) $r['max']; ?>" /> caractères</label>
				<p class="description">Contrat commun : 10 à 2000 caractères. Un e-mail, un numéro de téléphone ou un lien y est refusé par le site, sans IA.</p></td></tr>
		<tr><th scope="row">Champs en plus (jamais envoyés à l'IA)</th>
			<td><?php for ( $i = 0; $i < ECO_IA_EQ_ASSISTANT_CHAMPS; $i++ ) : $c = (array) ( $r['champs'][ $i ] ?? array() ); $p = $nom . '[champs][' . $i . ']'; ?>
				<p><label>Nom : <input type="text" name="<?php echo esc_attr( $p . '[libelle]' ); ?>" value="<?php echo esc_attr( $c['libelle'] ?? '' ); ?>" /></label>
					<label>Type : <select name="<?php echo esc_attr( $p . '[type]' ); ?>">
						<?php foreach ( array( 'liste' => 'liste de choix', 'date' => 'date (aujourd\'hui ou avant)', 'texte' => 'texte court (80 caractères)' ) as $v => $l ) : ?>
							<option value="<?php echo esc_attr( $v ); ?>" <?php selected( $c['type'] ?? 'texte', $v ); ?>><?php echo esc_html( $l ); ?></option>
						<?php endforeach; ?></select></label>
					<label><input type="checkbox" name="<?php echo esc_attr( $p . '[obligatoire]' ); ?>" value="1" <?php checked( ! empty( $c['obligatoire'] ) ); ?> /> obligatoire</label><br />
					<label>Choix de la liste, séparés par « ; » : <input type="text" class="large-text" name="<?php echo esc_attr( $p . '[valeurs]' ); ?>" value="<?php echo esc_attr( $c['valeurs'] ?? '' ); ?>" /></label></p>
			<?php endfor; ?>
				<p class="description">Exemples : une commune (liste), une date, un prix (texte court). Ils sont enregistrés avec le texte, pour la relecture. Laissez le nom vide pour ne pas utiliser un champ.</p></td></tr>
		<?php
		eco_ia_eq_assistant_ligne( $nom, 'libelle_categorie', 'Nom du choix de la catégorie', $r['libelle_categorie'] );
		eco_ia_eq_assistant_ligne( $nom, 'libelle_incertain', 'Choix « je ne sais pas »', $r['libelle_incertain'] );
		?>
	</table>
	<h3>Sans IA (version simulée et plan B)</h3>
	<table class="form-table" role="presentation">
		<tr><th scope="row"><label for="as-defaut">Catégorie quand aucun mot-clé ne correspond</label></th>
			<td><select id="as-defaut" name="<?php echo esc_attr( $nom . '[categorie_defaut]' ); ?>">
				<option value=""><?php echo esc_html( '(aucune : la personne choisit)' ); ?></option>
				<?php foreach ( eco_ia_eq_assistant_fiches( true ) as $id => $f ) : ?>
					<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $r['categorie_defaut'], $id ); ?>><?php echo esc_html( $f['titre'] ); ?></option>
				<?php endforeach; ?></select>
				<p class="description">Le mot-clé qui apparaît le plus tôt dans le texte donne la catégorie. Aucun mot-clé : cette catégorie (souvent « Autres »).</p></td></tr>
		<?php
		$cles = array_map( fn( $c ) => '[' . $c['cle'] . ']', eco_ia_eq_assistant_champs() );
		eco_ia_eq_assistant_ligne( $nom, 'modele', 'Modèle de phrase', $r['modele'], 'Proposé à la place de la suggestion de l\'IA. Remplacés par le site : [titre]' . ( $cles ? ', ' . implode( ', ', $cles ) : '' ) . '. Laissé vide : pas de suggestion, la personne garde son texte.' );
		?>
	</table>
	<h3>L'IA</h3>
	<table class="form-table" role="presentation">
		<tr><th scope="row"><label for="as-sujet">Votre site en 1 ou 2 phrases (pour l'IA)</label></th>
			<td><textarea id="as-sujet" class="large-text" rows="2" name="<?php echo esc_attr( $nom . '[sujet]' ); ?>"><?php echo esc_textarea( $r['sujet'] ); ?></textarea>
			<p class="description">Remplace <code>{sujet}</code> dans le prompt.</p></td></tr>
		<tr><th scope="row">Colonnes qui partent vers l'IA</th>
			<td><?php
			$libres = array_diff_key( $base['colonnes'], array_flip( eco_ia_eq_assistant_colonnes_propres() ) );
			if ( $libres ) :
				foreach ( $libres as $cle => $libelle ) :
					?>
					<label style="display:block;"><input type="checkbox" name="<?php echo esc_attr( $nom . '[vers_ia][]' ); ?>" value="<?php echo esc_attr( $cle ); ?>" <?php checked( in_array( $cle, (array) $r['vers_ia'], true ) ); ?> /> <?php echo esc_html( $libelle ); ?></label>
					<?php
				endforeach;
			else :
				?>
				<p class="description">Aucune colonne en plus dans votre tableur.</p>
			<?php endif; ?>
			<p class="description">L'id, le nom et la description des catégories partent toujours vers l'IA. Les mots-clés, la précaution et la source restent sur le site. Ne cochez jamais une colonne qui contient une donnée personnelle.</p></td></tr>
		<?php
		eco_ia_eq_assistant_ligne( $nom, 'hors_sujet', 'Message « hors sujet » (écrit par le site)', $r['hors_sujet'] );
		eco_ia_eq_assistant_ligne( $nom, 'prudence', 'Message de prudence (écrit par le site)', $r['prudence'], 'Affiché quand l\'IA signale un danger ou un sujet sensible. La précaution de la catégorie s\'affiche aussi, avec ou sans IA.' );
		?>
		<tr><th scope="row">Prompt de l'IA</th>
			<td><?php foreach ( $noms as $valeur => $libelle ) : ?>
				<label style="display:block;"><input type="radio" name="<?php echo esc_attr( $nom . '[preset]' ); ?>" value="<?php echo esc_attr( $valeur ); ?>" <?php checked( $r['preset'], $valeur ); ?> /> <?php echo esc_html( $libelle ); ?></label>
			<?php endforeach; ?>
			<p>Variables : <code>{sujet}</code> <code>{titre}</code> <code>{texte}</code> <code>{categories}</code></p>
			<textarea name="<?php echo esc_attr( $nom . '[prompt]' ); ?>" rows="10" class="large-text code"><?php echo esc_textarea( '' !== trim( (string) $r['prompt'] ) ? $r['prompt'] : eco_ia_eq_assistant_prereglages()['equilibre'] ); ?></textarea>
			<p class="description">Le format de réponse (JSON) est ajouté par le site après votre prompt : il n'est pas modifiable.</p>
			<details><summary>Voir les 3 préréglages</summary>
				<?php foreach ( array( 'prudent', 'equilibre', 'ouvert' ) as $p ) : ?>
					<p><strong><?php echo esc_html( $noms[ $p ] ); ?></strong></p>
					<pre style="white-space:pre-wrap;background:#f6f7f7;padding:.8em;"><?php echo esc_html( eco_ia_eq_assistant_prereglages()[ $p ] . eco_ia_eq_assistant_format() ); ?></pre>
				<?php endforeach; ?>
			</details></td></tr>
	</table>
	<?php
}
add_action( 'eco_ia_reglages_champs', 'eco_ia_eq_assistant_reglages_champs', 7 );
