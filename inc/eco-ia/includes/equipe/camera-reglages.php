<?php
/**
 * Caméra d'une équipe (bonus) : Réglages › Eco IA.
 *
 * 1. Importer les deux tableurs (CSV) : le questionnaire (même format que les questions du Coach)
 *    et les catégories. Le site dit ce qu'il a compris et chaque erreur avec son numéro de ligne.
 * 2. Régler : textes de la page, consignes de prise de vue, messages écrits par le site,
 *    catégorie par défaut, colonnes vers l'IA, prompt.
 * La page publique se crée avec le code court [eco_ia_camera].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function eco_ia_eq_camera_reglages_init() {
	register_setting(
		'eco_ia',
		'eco_ia_eq_camera_reglages',
		array(
			'type'              => 'array',
			'default'           => array(),
			'sanitize_callback' => 'eco_ia_eq_camera_reglages_nettoyer',
		)
	);
}
add_action( 'admin_init', 'eco_ia_eq_camera_reglages_init' );

/**
 * Nettoie les réglages envoyés par le formulaire.
 *
 * @param mixed $valeur Valeurs reçues.
 * @return array
 */
function eco_ia_eq_camera_reglages_nettoyer( $valeur ) {
	if ( ! is_array( $valeur ) ) {
		$existant = get_option( 'eco_ia_eq_camera_reglages', array() );
		return is_array( $existant ) ? $existant : array(); // formulaire enregistré sans le bloc de la Caméra
	}
	$propre = array();
	foreach ( array( 'titre' => 120, 'nom_categorie' => 40, 'bouton_trouver' => 60, 'hors_sujet' => 300, 'floue' => 300, 'refus_visage' => 300, 'refus_personne' => 300, 'aucune' => 300, 'sujet' => 600 ) as $cle => $max ) {
		$propre[ $cle ] = mb_substr( sanitize_text_field( (string) ( $valeur[ $cle ] ?? '' ) ), 0, $max );
	}
	$propre['consignes']        = mb_substr( sanitize_textarea_field( (string) ( $valeur['consignes'] ?? '' ) ), 0, 600 );
	$propre['categorie_defaut'] = eco_ia_eq_id_connu( eco_ia_eq_camera_fiches( true ), $valeur['categorie_defaut'] ?? '' );
	$propre['vers_ia']          = array_values( array_intersect( array_map( 'strval', (array) ( $valeur['vers_ia'] ?? array() ) ), array_keys( eco_ia_eq_camera()['colonnes'] ) ) );
	$propre['preset']           = eco_ia_eco_choix( $valeur['preset'] ?? '', array( 'prudent', 'equilibre', 'ouvert', 'perso' ) ) ?? 'equilibre';
	$propre['prompt']           = mb_substr( sanitize_textarea_field( (string) ( $valeur['prompt'] ?? '' ) ), 0, 8000 );
	return $propre;
}

/**
 * Contrôles propres à la Caméra (après la lecture des deux tableurs).
 *
 * @param array $questions Questions importées.
 * @param array $fiches    Catégories importées.
 * @param array $colonnes  Colonnes de l'équipe.
 * @return string[] Problèmes (remarques : préfixe « Remarque »).
 */
function eco_ia_eq_camera_verifier( $questions, $fiches, $colonnes ) {
	$messages = eco_ia_eq_verifier_ensemble( $questions, $colonnes );
	if ( $fiches && count( array_filter( $fiches, fn( $f ) => $f['actif'] ) ) > 20 ) {
		$messages[] = 'Trop de catégories actives : 20 au maximum.';
	}
	if ( $questions && ! array_filter( $questions, fn( $q ) => '' !== $q['colonne'] ) ) {
		$messages[] = 'Remarque : aucune question n\'est comparée à une colonne des catégories. Sans IA, le questionnaire proposera toujours la même catégorie.';
	}
	return $messages;
}

/**
 * Import des deux tableurs (formulaire séparé, envoi de fichiers).
 */
function eco_ia_eq_camera_importer_action() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Accès refusé.' );
	}
	check_admin_referer( 'eco_ia_eq_camera_importer' );
	$rapport = array( 'ok' => array(), 'erreurs' => array() );
	$camera  = get_option( 'eco_ia_eq_camera', array() );
	$camera  = is_array( $camera ) ? $camera : array();
	if ( isset( $_POST['effacer'] ) ) {
		delete_option( 'eco_ia_eq_camera' );
		$rapport['ok'][] = 'Les tableurs importés ont été effacés. La page de la Caméra affiche « indisponible ».';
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
		$nouveau = $camera;
		foreach ( array( 'questionnaire' => 'Le questionnaire', 'categories' => 'Les catégories' ) as $champ => $nom ) {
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
			$lu = 'questionnaire' === $champ ? eco_ia_eq_importer_questions( $texte ) : eco_ia_eq_importer_base( $texte );
			if ( $lu['erreurs'] ) {
				$rapport['erreurs'] = array_merge( $rapport['erreurs'], array_map( fn( $e ) => "$nom · $e", $lu['erreurs'] ) );
				continue;
			}
			if ( 'questionnaire' === $champ ) {
				$nouveau['questions'] = $lu['questions'];
				$rapport['ok'][]      = "$nom : " . count( $lu['questions'] ) . ' question(s) importée(s).';
			} else {
				$nouveau['fiches']   = $lu['fiches'];
				$nouveau['colonnes'] = $lu['colonnes'];
				$rapport['ok'][]     = "$nom : " . count( $lu['fiches'] ) . ' catégorie(s) importée(s), dont ' . count( array_filter( $lu['fiches'], fn( $f ) => $f['actif'] ) ) . ' active(s).';
			}
		}
		if ( ! $rapport['ok'] && ! $rapport['erreurs'] ) {
			$rapport['erreurs'][] = 'Aucun fichier choisi.';
		}
		if ( $rapport['ok'] ) {
			$nouveau['importe_le'] = current_time( 'mysql' );
			update_option( 'eco_ia_eq_camera', $nouveau, false );
			$rapport['erreurs'] = array_merge( $rapport['erreurs'], eco_ia_eq_camera_verifier( (array) ( $nouveau['questions'] ?? array() ), (array) ( $nouveau['fiches'] ?? array() ), (array) ( $nouveau['colonnes'] ?? array() ) ) );
		}
	}
	set_transient( 'eco_ia_eq_camera_rapport_' . get_current_user_id(), $rapport, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'options-general.php?page=eco-ia#camera-equipe' ) );
	exit;
}
add_action( 'admin_post_eco_ia_eq_camera_importer', 'eco_ia_eq_camera_importer_action' );

/**
 * Bloc d'import, au-dessus du formulaire principal.
 */
function eco_ia_eq_camera_reglages_import() {
	$camera  = eco_ia_eq_camera();
	$cle     = 'eco_ia_eq_camera_rapport_' . get_current_user_id();
	$rapport = get_transient( $cle );
	delete_transient( $cle );
	?>
	<h2 id="camera-equipe">Votre Caméra (bonus) : les deux tableurs</h2>
	<?php if ( is_array( $rapport ) ) : ?>
		<?php foreach ( $rapport['ok'] as $ligne ) : ?>
			<div class="notice notice-success inline"><p><?php echo esc_html( $ligne ); ?></p></div>
		<?php endforeach; ?>
		<?php if ( $rapport['erreurs'] ) : ?>
			<div class="notice notice-<?php echo $rapport['ok'] ? 'warning' : 'error'; ?> inline"><p><strong><?php echo $rapport['ok'] ? 'À vérifier :' : 'À corriger dans vos tableurs, puis importez-les à nouveau :'; ?></strong></p><ul style="list-style:disc;margin-left:2em;">
			<?php foreach ( $rapport['erreurs'] as $ligne ) : ?>
				<li><?php echo esc_html( $ligne ); ?></li>
			<?php endforeach; ?>
			</ul></div>
		<?php endif; ?>
	<?php endif; ?>
	<p>Deux tableurs en <strong>CSV</strong>, comme pour le Coach : le questionnaire (une ligne par réponse possible) et les catégories (une ligne par catégorie). Vous pouvez importer un seul tableur à la fois.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="margin:1em 0;padding:1em;border:1px solid #c3c4c7;background:#fff;">
		<input type="hidden" name="action" value="eco_ia_eq_camera_importer" />
		<?php wp_nonce_field( 'eco_ia_eq_camera_importer' ); ?>
		<p><label><strong>1. Le questionnaire</strong> (N° · Question · Valeur · Ce que voit le visiteur · Colonne de la base comparée · Règle)<br />
			<input type="file" name="questionnaire" accept=".csv,text/csv" /></label></p>
		<p><label><strong>2. Les catégories</strong> (id · titre · description · actif · précaution · source · page · vos champs)<br />
			<input type="file" name="categories" accept=".csv,text/csv" /></label></p>
		<p><button type="submit" class="button button-primary">Importer</button>
			<?php if ( $camera['questions'] || $camera['fiches'] ) : ?>
				<button type="submit" name="effacer" value="1" class="button" onclick="return confirm('Effacer les tableurs importés ?');">Effacer les tableurs importés</button>
			<?php endif; ?></p>
	</form>
	<?php if ( $camera['importe_le'] ) : ?>
		<p>Dernier import : <?php echo esc_html( $camera['importe_le'] ); ?> ·
			<?php echo (int) count( $camera['questions'] ); ?> question(s) ·
			<?php echo (int) count( $camera['fiches'] ); ?> catégorie(s), dont <?php echo (int) count( eco_ia_eq_camera_fiches( true ) ); ?> active(s).
			<?php echo eco_ia_eq_camera_pret() ? 'Page publique : créez une page avec le code court <code>[eco_ia_camera]</code>.' : '<strong>Il manque encore un des deux tableurs.</strong>'; ?></p>
		<?php if ( $camera['questions'] ) : ?>
			<details><summary>Voir le questionnaire compris par le site</summary><ol>
			<?php foreach ( $camera['questions'] as $q ) : ?>
				<li><?php echo esc_html( $q['question'] ); ?> — <em><?php echo esc_html( implode( ' · ', array_column( $q['choix'], 'libelle' ) ) ); ?></em>
				— comparée à : <code><?php echo esc_html( '' !== $q['colonne'] ? ( $camera['colonnes'][ $q['colonne'] ] ?? $q['colonne'] ) : '(aucune colonne)' ); ?></code>
				<?php echo esc_html( '' === $q['colonne'] ? '(ne change rien)' : ( 'filtre' === ( $q['regle'] ?? 'preference' ) ? '(filtre)' : '(préférence : 1 point)' ) ); ?></li>
			<?php endforeach; ?>
			</ol></details>
		<?php endif; ?>
	<?php endif; ?>
	<?php
}
add_action( 'eco_ia_reglages_avant', 'eco_ia_eq_camera_reglages_import', 40 );

/**
 * Réglages de la Caméra, dans le formulaire principal.
 */
function eco_ia_eq_camera_reglages_champs() {
	$camera = eco_ia_eq_camera();
	if ( ! $camera['questions'] && ! $camera['fiches'] ) {
		return;
	}
	$r    = eco_ia_eq_camera_reglages();
	$nom  = 'eco_ia_eq_camera_reglages';
	$noms = array(
		'prudent'   => 'Prudent : seulement les critères des fiches',
		'equilibre' => 'Équilibré : la catégorie la plus probable, expliquée simplement',
		'ouvert'    => 'Ouvert : peut ajouter ce qu\'elle sait (signalé)',
		'perso'     => 'Personnalisé : le prompt ci-dessous',
	);
	$ligne = function ( $cle, $libelle, $aide = '' ) use ( $r, $nom ) {
		?>
		<tr><th scope="row"><label for="<?php echo esc_attr( 'ca-' . $cle ); ?>"><?php echo esc_html( $libelle ); ?></label></th>
			<td><input type="text" class="large-text" id="<?php echo esc_attr( 'ca-' . $cle ); ?>" name="<?php echo esc_attr( $nom . '[' . $cle . ']' ); ?>" value="<?php echo esc_attr( $r[ $cle ] ); ?>" />
			<?php if ( $aide ) : ?><p class="description"><?php echo esc_html( $aide ); ?></p><?php endif; ?></td></tr>
		<?php
	};
	?>
	<h2>Votre Caméra (bonus) : réglages</h2>
	<table class="form-table" role="presentation">
		<?php
		$ligne( 'titre', 'Titre de la page' );
		$ligne( 'nom_categorie', 'Nom d\'une catégorie, en un mot', 'Par exemple : famille, objet, plante. Utilisé dans les messages (« trouver la famille »).' );
		$ligne( 'bouton_trouver', 'Bouton du questionnaire' );
		?>
		<tr><th scope="row"><label for="ca-consignes">Consignes de prise de vue (une par ligne)</label></th>
			<td><textarea id="ca-consignes" class="large-text" rows="3" name="<?php echo esc_attr( $nom . '[consignes]' ); ?>"><?php echo esc_textarea( $r['consignes'] ); ?></textarea>
			<p class="description">Affichées avant la photo : rester en sécurité, aucun visage ni personne reconnaissable, bien cadrer.</p></td></tr>
		<?php
		$ligne( 'refus_visage', 'Message « visage » (écrit par le site)' );
		$ligne( 'refus_personne', 'Message « personne reconnaissable » (écrit par le site)' );
		$ligne( 'floue', 'Message « photo floue » (écrit par le site)' );
		$ligne( 'hors_sujet', 'Message « hors sujet » (écrit par le site)' );
		$ligne( 'aucune', 'Message « aucune catégorie » (questionnaire)' );
		?>
		<tr><th scope="row"><label for="ca-defaut">Catégorie quand le questionnaire ne départage pas</label></th>
			<td><select id="ca-defaut" name="<?php echo esc_attr( $nom . '[categorie_defaut]' ); ?>">
				<option value=""><?php echo esc_html( '(aucune : l\'ordre du tableur)' ); ?></option>
				<?php foreach ( eco_ia_eq_camera_fiches( true ) as $id => $f ) : ?>
					<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $r['categorie_defaut'], $id ); ?>><?php echo esc_html( $f['titre'] ); ?></option>
				<?php endforeach; ?></select>
				<p class="description">À égalité de points, cette catégorie (souvent « Autres ») passe avant les autres ; sinon, l'ordre du tableur.</p></td></tr>
		<tr><th scope="row"><label for="ca-sujet">Votre site en 1 ou 2 phrases (pour l'IA)</label></th>
			<td><textarea id="ca-sujet" class="large-text" rows="2" name="<?php echo esc_attr( $nom . '[sujet]' ); ?>"><?php echo esc_textarea( $r['sujet'] ); ?></textarea>
			<p class="description">Remplace <code>{sujet}</code> dans le prompt.</p></td></tr>
		<tr><th scope="row">Colonnes qui partent vers l'IA</th>
			<td><?php if ( $camera['colonnes'] ) : ?>
				<?php foreach ( $camera['colonnes'] as $cle => $libelle ) : ?>
					<label style="display:block;"><input type="checkbox" name="<?php echo esc_attr( $nom . '[vers_ia][]' ); ?>" value="<?php echo esc_attr( $cle ); ?>" <?php checked( in_array( $cle, (array) $r['vers_ia'], true ) ); ?> /> <?php echo esc_html( $libelle ); ?></label>
				<?php endforeach; ?>
				<p class="description">L'id, le nom et la description des catégories partent toujours vers l'IA. Cochez surtout « Comment la reconnaître » : c'est ce qui l'aide à regarder la photo. La précaution, la source et la page restent sur le site.</p>
			<?php else : ?>
				<p class="description">Importez d'abord les catégories.</p>
			<?php endif; ?></td></tr>
		<tr><th scope="row">Prompt de l'IA</th>
			<td><?php foreach ( $noms as $valeur => $libelle ) : ?>
				<label style="display:block;"><input type="radio" name="<?php echo esc_attr( $nom . '[preset]' ); ?>" value="<?php echo esc_attr( $valeur ); ?>" <?php checked( $r['preset'], $valeur ); ?> /> <?php echo esc_html( $libelle ); ?></label>
			<?php endforeach; ?>
			<p>Variables : <code>{sujet}</code> <code>{categories}</code> (la photo est jointe à part)</p>
			<textarea name="<?php echo esc_attr( $nom . '[prompt]' ); ?>" rows="10" class="large-text code"><?php echo esc_textarea( '' !== trim( (string) $r['prompt'] ) ? $r['prompt'] : eco_ia_eq_camera_prereglages()['equilibre'] ); ?></textarea>
			<p class="description">Le format de réponse (JSON) est ajouté par le site après votre prompt : il n'est pas modifiable. Les règles « visage » et « personne » doivent rester dans votre prompt.</p>
			<details><summary>Voir les 3 préréglages</summary>
				<?php foreach ( array( 'prudent', 'equilibre', 'ouvert' ) as $p ) : ?>
					<p><strong><?php echo esc_html( $noms[ $p ] ); ?></strong></p>
					<pre style="white-space:pre-wrap;background:#f6f7f7;padding:.8em;"><?php echo esc_html( eco_ia_eq_camera_prereglages()[ $p ] . eco_ia_eq_camera_format() ); ?></pre>
				<?php endforeach; ?>
			</details></td></tr>
	</table>
	<?php
}
add_action( 'eco_ia_reglages_champs', 'eco_ia_eq_camera_reglages_champs', 8 );
