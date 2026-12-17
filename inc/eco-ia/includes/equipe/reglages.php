<?php
/**
 * Coach d'une équipe : Réglages › Eco IA.
 *
 * 1. Importer les deux tableurs (CSV) : questions et base. Le site affiche ce qu'il
 *    a compris, et chaque erreur avec son numéro de ligne.
 * 2. Régler : textes de la page, colonnes qui partent vers l'IA, champ libre,
 *    prompt (Prudent, Équilibré, Ouvert ou Personnalisé).
 * La page publique se crée avec le code court [eco_ia_coach].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function eco_ia_eq_reglages_init() {
	register_setting(
		'eco_ia',
		'eco_ia_eq_coach_reglages',
		array(
			'type'              => 'array',
			'default'           => array(),
			'sanitize_callback' => 'eco_ia_eq_reglages_nettoyer',
		)
	);
}
add_action( 'admin_init', 'eco_ia_eq_reglages_init' );

/**
 * Nettoie les réglages envoyés par le formulaire.
 *
 * @param mixed $valeur Valeurs reçues.
 * @return array
 */
function eco_ia_eq_reglages_nettoyer( $valeur ) {
	if ( ! is_array( $valeur ) ) {
		// Formulaire enregistré sans le bloc du Coach (rien d'importé) : on garde l'existant.
		$existant = get_option( 'eco_ia_eq_coach_reglages', array() );
		return is_array( $existant ) ? $existant : array();
	}
	$v      = $valeur;
	$propre = array();
	foreach ( array( 'titre' => 120, 'chapeau' => 300, 'bouton' => 60, 'titre_resultat' => 120, 'lien_fiche' => 60, 'champ_libre_titre' => 120, 'sujet' => 600 ) as $cle => $max ) {
		$propre[ $cle ] = mb_substr( sanitize_text_field( (string) ( $v[ $cle ] ?? '' ) ), 0, $max );
	}
	$propre['champ_libre'] = ! empty( $v['champ_libre'] );
	$propre['max']         = eco_ia_eq_precisions_max( array( 'max' => $v['max'] ?? ECO_IA_EQ_MAX_PRECISIONS ) );
	$colonnes              = array_keys( eco_ia_eq_coach()['colonnes'] );
	$propre['vers_ia']     = array_values( array_intersect( array_map( 'strval', (array) ( $v['vers_ia'] ?? array() ) ), $colonnes ) );
	$propre['preset']      = eco_ia_eco_choix( $v['preset'] ?? '', array( 'prudent', 'equilibre', 'ouvert', 'perso' ) ) ?? 'equilibre';
	$propre['prompt']      = mb_substr( sanitize_textarea_field( (string) ( $v['prompt'] ?? '' ) ), 0, 8000 );
	return $propre;
}

/**
 * Import des tableurs (formulaire séparé, envoi de fichiers).
 */
function eco_ia_eq_importer_action() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Accès refusé.' );
	}
	check_admin_referer( 'eco_ia_eq_importer' );
	$rapport = array( 'ok' => array(), 'erreurs' => array() );
	$coach   = get_option( 'eco_ia_eq_coach', array() );
	$coach   = is_array( $coach ) ? $coach : array();

	if ( isset( $_POST['effacer'] ) ) {
		delete_option( 'eco_ia_eq_coach' );
		$rapport['ok'][] = 'Les tableurs importés ont été effacés. La page du Coach affiche « indisponible ».';
	} else {
		$lire = function ( $champ ) {
			$f = $_FILES[ $champ ] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( ! is_array( $f ) || UPLOAD_ERR_NO_FILE === (int) ( $f['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
				return null;
			}
			if ( UPLOAD_ERR_OK !== (int) $f['error'] || (int) $f['size'] > 512 * 1024 ) {
				return false;
			}
			return (string) file_get_contents( (string) $f['tmp_name'] );
		};
		$nouveau = $coach;
		foreach ( array( 'questions' => 'Tableur des questions', 'base' => 'Tableur de la base' ) as $champ => $nom ) {
			$texte = $lire( $champ );
			if ( null === $texte ) {
				continue;
			}
			if ( false === $texte ) {
				$rapport['erreurs'][] = "$nom : le fichier n'a pas pu être lu (512 Ko maximum, au format CSV).";
				continue;
			}
			if ( '' !== eco_ia_eq_csv_remarque( $texte ) ) {
				$rapport['erreurs'][] = "$nom · " . eco_ia_eq_csv_remarque( $texte );
			}
			if ( 'questions' === $champ ) {
				$lu = eco_ia_eq_importer_questions( $texte );
				if ( $lu['erreurs'] ) {
					$rapport['erreurs'] = array_merge( $rapport['erreurs'], array_map( fn( $e ) => "$nom · $e", $lu['erreurs'] ) );
					continue;
				}
				$nouveau['questions'] = $lu['questions'];
				$rapport['ok'][]      = "$nom : " . count( $lu['questions'] ) . ' question(s) importée(s).';
			} else {
				$lu = eco_ia_eq_importer_base( $texte );
				if ( $lu['erreurs'] ) {
					$rapport['erreurs'] = array_merge( $rapport['erreurs'], array_map( fn( $e ) => "$nom · $e", $lu['erreurs'] ) );
					continue;
				}
				$actives             = count( array_filter( $lu['fiches'], fn( $f ) => $f['actif'] ) );
				$nouveau['fiches']   = $lu['fiches'];
				$nouveau['colonnes'] = $lu['colonnes'];
				$rapport['ok'][]     = "$nom : " . count( $lu['fiches'] ) . " fiche(s) importée(s), dont $actives active(s).";
				if ( $actives < ECO_IA_EQ_PROPOSITIONS ) {
					$rapport['erreurs'][] = "$nom · Seulement $actives fiche(s) active(s) : le Coach en propose " . ECO_IA_EQ_PROPOSITIONS . '.';
				}
			}
		}
		if ( ! $rapport['ok'] && ! $rapport['erreurs'] ) {
			$rapport['erreurs'][] = 'Aucun fichier choisi.';
		}
		if ( $rapport['ok'] ) {
			$nouveau['importe_le'] = current_time( 'mysql' );
			update_option( 'eco_ia_eq_coach', $nouveau, false );
			$rapport['erreurs'] = array_merge( $rapport['erreurs'], eco_ia_eq_verifier_ensemble( (array) ( $nouveau['questions'] ?? array() ), (array) ( $nouveau['colonnes'] ?? array() ) ) );
		}
	}
	set_transient( 'eco_ia_eq_rapport_' . get_current_user_id(), $rapport, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'options-general.php?page=eco-ia#coach-equipe' ) );
	exit;
}
add_action( 'admin_post_eco_ia_eq_importer', 'eco_ia_eq_importer_action' );

/**
 * Bloc d'import, au-dessus du formulaire principal.
 */
function eco_ia_eq_reglages_import() {
	$coach   = eco_ia_eq_coach();
	$cle     = 'eco_ia_eq_rapport_' . get_current_user_id();
	$rapport = get_transient( $cle );
	delete_transient( $cle );
	?>
	<h2 id="coach-equipe">Votre Coach : les deux tableurs</h2>
	<?php if ( is_array( $rapport ) ) : ?>
		<?php foreach ( $rapport['ok'] as $ligne ) : ?>
			<div class="notice notice-success inline"><p><?php echo esc_html( $ligne ); ?></p></div>
		<?php endforeach; ?>
		<?php if ( $rapport['erreurs'] ) : ?>
			<div class="notice notice-error inline"><p><strong>À corriger dans vos tableurs, puis importez-les à nouveau :</strong></p><ul style="list-style:disc;margin-left:2em;">
			<?php foreach ( $rapport['erreurs'] as $ligne ) : ?>
				<li><?php echo esc_html( $ligne ); ?></li>
			<?php endforeach; ?>
			</ul></div>
		<?php endif; ?>
	<?php endif; ?>
	<p>Exportez chaque tableur au format <strong>CSV</strong> (Excel : Fichier › Enregistrer sous › CSV UTF-8 ; Google Sheets : Fichier › Télécharger › CSV). Vous pouvez importer un seul tableur à la fois.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="margin:1em 0;padding:1em;border:1px solid #c3c4c7;background:#fff;">
		<input type="hidden" name="action" value="eco_ia_eq_importer" />
		<?php wp_nonce_field( 'eco_ia_eq_importer' ); ?>
		<p><label><strong>1. Les questions</strong> (N° · Question · Valeur · Ce que voit le visiteur · Colonne de la base comparée)<br />
			<input type="file" name="questions" accept=".csv,text/csv" /></label></p>
		<p><label><strong>2. La base</strong> (id · titre · description · actif · précaution · source · page · vos champs)<br />
			<input type="file" name="base" accept=".csv,text/csv" /></label></p>
		<p><button type="submit" class="button button-primary">Importer</button>
			<?php if ( $coach['questions'] || $coach['fiches'] ) : ?>
				<button type="submit" name="effacer" value="1" class="button" onclick="return confirm('Effacer les tableurs importés ?');">Effacer les tableurs importés</button>
			<?php endif; ?></p>
	</form>
	<?php if ( $coach['importe_le'] ) : ?>
		<p>Dernier import : <?php echo esc_html( $coach['importe_le'] ); ?> ·
			<?php echo (int) count( $coach['questions'] ); ?> question(s) ·
			<?php echo (int) count( $coach['fiches'] ); ?> fiche(s), dont <?php echo (int) count( eco_ia_eq_fiches( true ) ); ?> active(s).
			<?php echo eco_ia_eq_coach_pret() ? 'Page publique : créez une page avec le code court <code>[eco_ia_coach]</code>.' : '<strong>Il manque encore un des deux tableurs.</strong>'; ?></p>
		<?php if ( $coach['questions'] && count( $coach['questions'] ) < ECO_IA_EQ_MIN_QUESTIONS ) : ?>
			<div class="notice notice-warning inline"><p><strong>Votre Coach n'a que <?php echo (int) count( $coach['questions'] ); ?> question(s).</strong>
				Il en faut au moins <?php echo (int) ECO_IA_EQ_MIN_QUESTIONS; ?> (et au plus <?php echo (int) ECO_IA_EQ_MAX_QUESTIONS; ?>), comme dans la route du thème : ajoutez des questions dans votre tableur, puis importez-le de nouveau.</p></div>
		<?php endif; ?>
		<?php if ( $coach['questions'] ) : ?>
			<details><summary>Voir les questions comprises par le site</summary><ol>
			<?php foreach ( $coach['questions'] as $q ) : ?>
				<li><?php echo esc_html( $q['question'] ); ?> — <em><?php echo esc_html( implode( ' · ', array_column( $q['choix'], 'libelle' ) ) ); ?></em>
				— comparée à : <code><?php echo esc_html( '' !== $q['colonne'] ? ( $coach['colonnes'][ $q['colonne'] ] ?? $q['colonne'] ) : '(aucune colonne)' ); ?></code>
				<?php echo esc_html( '' === $q['colonne'] ? '(ne change rien sans IA)' : ( 'filtre' === ( $q['regle'] ?? 'preference' ) ? '(filtre)' : '(préférence : 1 point)' ) ); ?></li>
			<?php endforeach; ?>
			</ol></details>
		<?php endif; ?>
	<?php endif; ?>
	<?php
}
add_action( 'eco_ia_reglages_avant', 'eco_ia_eq_reglages_import' );

/**
 * Réglages du Coach, dans le formulaire principal (Enregistrer les modifications).
 */
function eco_ia_eq_reglages_champs() {
	$coach = eco_ia_eq_coach();
	if ( ! $coach['questions'] && ! $coach['fiches'] ) {
		return; // rien d'importé : seuls les réglages de la démo s'affichent.
	}
	$r    = eco_ia_eq_reglages();
	$nom  = 'eco_ia_eq_coach_reglages';
	$noms = array(
		'prudent'   => 'Prudent : strictement les fiches',
		'equilibre' => 'Équilibré : fiches + personnalisation',
		'ouvert'    => 'Ouvert : fiches + connaissances générales (signalées)',
		'perso'     => 'Personnalisé : le prompt ci-dessous',
	);
	?>
	<h2>Votre Coach : réglages</h2>
	<table class="form-table" role="presentation">
		<?php foreach ( array( 'titre' => 'Titre de la page', 'chapeau' => 'Phrase d\'accroche', 'bouton' => 'Texte du bouton', 'titre_resultat' => 'Titre du résultat', 'lien_fiche' => 'Texte du lien vers une fiche' ) as $cle => $libelle ) : ?>
			<tr><th scope="row"><label for="<?php echo esc_attr( 'eq-' . $cle ); ?>"><?php echo esc_html( $libelle ); ?></label></th>
				<td><input type="text" class="regular-text" id="<?php echo esc_attr( 'eq-' . $cle ); ?>" name="<?php echo esc_attr( $nom . '[' . $cle . ']' ); ?>" value="<?php echo esc_attr( $r[ $cle ] ); ?>" /></td></tr>
		<?php endforeach; ?>
		<tr><th scope="row"><label for="eq-sujet">Votre site en 1 ou 2 phrases (pour l'IA)</label></th>
			<td><textarea id="eq-sujet" class="large-text" rows="2" name="<?php echo esc_attr( $nom . '[sujet]' ); ?>"><?php echo esc_textarea( $r['sujet'] ); ?></textarea>
			<p class="description">Par exemple : « [Nom du site], un site belge (Bruxelles) qui aide [qui ?] à [faire quoi ?]. » Remplace <code>{sujet}</code> dans le prompt.</p></td></tr>
		<tr><th scope="row">Colonnes qui partent vers l'IA</th>
			<td><?php if ( $coach['colonnes'] ) : ?>
				<?php foreach ( $coach['colonnes'] as $cle => $libelle ) : ?>
					<label style="display:block;"><input type="checkbox" name="<?php echo esc_attr( $nom . '[vers_ia][]' ); ?>" value="<?php echo esc_attr( $cle ); ?>" <?php checked( in_array( $cle, (array) $r['vers_ia'], true ) ); ?> /> <?php echo esc_html( $libelle ); ?></label>
				<?php endforeach; ?>
				<p class="description">L'id, le titre et la description partent toujours vers l'IA (elle en a besoin pour choisir). La précaution, la source et la page restent sur le site. Ne cochez jamais une colonne qui contient une donnée personnelle.</p>
			<?php else : ?>
				<p class="description">Importez d'abord la base.</p>
			<?php endif; ?></td></tr>
		<tr><th scope="row">Champ libre</th>
			<td><label><input type="checkbox" name="<?php echo esc_attr( $nom . '[champ_libre]' ); ?>" value="1" <?php checked( ! empty( $r['champ_libre'] ) ); ?> /> Ajouter un champ « précisions » facultatif (Coach avec champ libre ; seulement en version connectée)</label><br />
				<label>Titre du champ : <input type="text" class="regular-text" name="<?php echo esc_attr( $nom . '[champ_libre_titre]' ); ?>" value="<?php echo esc_attr( $r['champ_libre_titre'] ); ?>" /></label><br />
				<label>Longueur maximum : <input type="number" min="50" max="<?php echo (int) ECO_IA_EQ_MAX_PRECISIONS; ?>" name="<?php echo esc_attr( $nom . '[max]' ); ?>" value="<?php echo (int) eco_ia_eq_precisions_max( $r ); ?>" /> caractères (<?php echo (int) ECO_IA_EQ_MAX_PRECISIONS; ?> au plus, comme la route du thème)</label>
				<p class="description">Un e-mail, un numéro de téléphone ou un lien y est refusé. Un nom ou une adresse ne se repèrent pas par une règle : la page rappelle de ne pas les écrire.</p></td></tr>
		<tr><th scope="row">Prompt de l'IA</th>
			<td><?php foreach ( $noms as $valeur => $libelle ) : ?>
				<label style="display:block;"><input type="radio" name="<?php echo esc_attr( $nom . '[preset]' ); ?>" value="<?php echo esc_attr( $valeur ); ?>" <?php checked( $r['preset'], $valeur ); ?> /> <?php echo esc_html( $libelle ); ?></label>
			<?php endforeach; ?>
			<p>Variables : <code>{sujet}</code> <code>{reponses}</code> <code>{precisions}</code> <code>{catalogue}</code></p>
			<textarea name="<?php echo esc_attr( $nom . '[prompt]' ); ?>" rows="10" class="large-text code"><?php echo esc_textarea( '' !== trim( (string) $r['prompt'] ) ? $r['prompt'] : eco_ia_eq_coach_prereglages()['equilibre'] ); ?></textarea>
			<p class="description">Le format de réponse (JSON) est ajouté par le site après votre prompt : il n'est pas modifiable.</p>
			<details><summary>Voir les 3 préréglages</summary>
				<?php foreach ( array( 'prudent', 'equilibre', 'ouvert' ) as $p ) : ?>
					<p><strong><?php echo esc_html( $noms[ $p ] ); ?></strong></p>
					<pre style="white-space:pre-wrap;background:#f6f7f7;padding:.8em;"><?php echo esc_html( eco_ia_eq_coach_prereglages()[ $p ] . eco_ia_eq_coach_format() ); ?></pre>
				<?php endforeach; ?>
			</details></td></tr>
	</table>
	<?php
}
add_action( 'eco_ia_reglages_champs', 'eco_ia_eq_reglages_champs', 5 );
