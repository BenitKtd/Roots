<?php
/**
 * Coach d'une équipe : lecture des deux tableurs (CSV) et données enregistrées.
 *
 * Chaque équipe fournit deux tableurs, exportés en CSV depuis Excel ou Google Sheets :
 *   1. Les questions : une ligne par réponse possible.
 *      Colonnes : N° · Question · Valeur · Ce que voit le visiteur · Colonne de la base comparée · Règle
 *      (Règle, facultative : « préférence » = la réponse donne 1 point ; « filtre » = une fiche qui ne correspond pas est retirée)
 *   2. La base (la feuille 3) : une ligne par fiche.
 *      Colonnes obligatoires : id · titre · description · actif
 *      Colonnes reconnues    : précaution · source · page
 *      Toutes les autres colonnes sont les champs de l'équipe.
 *
 * Rien n'est écrit dans un fichier : les données importées vont dans l'option
 * « eco_ia_eq_coach » de la base WordPress du site de l'équipe.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Limites, pour qu'un tableur trop grand ne bloque pas la page. */
const ECO_IA_EQ_MAX_QUESTIONS = 8;
const ECO_IA_EQ_MAX_FICHES    = 60;
const ECO_IA_EQ_MAX_CELLULE   = 1000;

/**
 * Contrat commun de la route du thème 1.3.0 (POST /wp-json/eco/v1/ia, type « coach ») :
 * de 3 à 8 réponses, et des précisions de 200 caractères au plus. L'extension suit les
 * mêmes limites (0.6.2) : un Coach qui fonctionne aujourd'hui fonctionnera encore le jour
 * où le thème le servira (integration_ia), sans erreur 400.
 */
const ECO_IA_EQ_MIN_QUESTIONS  = 3;
const ECO_IA_EQ_MAX_PRECISIONS = 200;

/**
 * Longueur maximum des précisions, d'après le réglage de l'équipe (de 50 à 200).
 *
 * @param array $reglages Réglages du Coach.
 * @return int
 */
function eco_ia_eq_precisions_max( $reglages ) {
	return max( 50, min( ECO_IA_EQ_MAX_PRECISIONS, (int) ( $reglages['max'] ?? ECO_IA_EQ_MAX_PRECISIONS ) ) );
}

/**
 * Une clé simple pour comparer des textes : minuscules, sans accents, mots
 * séparés par des tirets. « Ce que voit le visiteur » → ce-que-voit-le-visiteur.
 *
 * @param string $texte Texte.
 * @return string
 */
function eco_ia_eq_cle( $texte ) {
	$texte = mb_strtolower( trim( (string) $texte ) );
	$texte = remove_accents( $texte );
	$texte = (string) preg_replace( '/[^a-z0-9]+/', '-', $texte );
	return trim( $texte, '-' );
}

/**
 * Le fichier n'est-il pas en UTF-8 ? (0.6.2) Il reste importé (converti depuis Windows-1252,
 * l'encodage d'Excel sous Windows), mais un autre encodage, comme « CSV Macintosh » (Mac Roman),
 * s'importe sans erreur en perdant des lettres accentuées : la colonne « Règle » n'est plus
 * reconnue et toutes les règles « filtre » disparaissent. D'où une remarque, sans bloquer l'import.
 *
 * @param string $texte Contenu du fichier.
 * @return string Remarque à montrer, ou '' si le fichier est en UTF-8.
 */
function eco_ia_eq_csv_remarque( $texte ) {
	$texte = (string) $texte;
	if ( mb_check_encoding( $texte, 'UTF-8' ) ) {
		return '';
	}
	return 'Remarque : ce fichier n\'est pas enregistré au format « CSV UTF-8 ». Il a été importé, mais des accents '
		. 'ou des règles ont pu se perdre (par exemple la colonne « Règle » : les règles « filtre » ne s\'appliquent plus). '
		. 'Réenregistrez-le au format « CSV UTF-8 », puis importez-le de nouveau.';
}

/**
 * Lit un CSV exporté d'Excel ou de Google Sheets.
 * Accepte « ; » (Excel en français), « , » et la tabulation ; corrige l'encodage
 * d'Excel (Windows-1252) et retire la marque d'ordre des octets (BOM).
 *
 * @param string $texte Contenu du fichier.
 * @return array { entetes: string[], lignes: array[] } Lignes vides retirées ;
 *               chaque ligne garde son numéro dans le tableur (« _ligne »).
 */
function eco_ia_eq_csv_lire( $texte ) {
	$texte = (string) $texte;
	if ( 0 === strpos( $texte, "\xEF\xBB\xBF" ) ) {
		$texte = substr( $texte, 3 );
	}
	if ( ! mb_check_encoding( $texte, 'UTF-8' ) ) {
		$texte = mb_convert_encoding( $texte, 'UTF-8', 'Windows-1252' );
	}
	$texte = str_replace( array( "\r\n", "\r" ), "\n", $texte );

	// Le séparateur : celui qui revient le plus souvent dans la première ligne.
	$premiere   = strtok( $texte, "\n" );
	$separateur = ';';
	$meilleur   = -1;
	foreach ( array( ';', ',', "\t" ) as $candidat ) {
		$nombre = substr_count( (string) $premiere, $candidat );
		if ( $nombre > $meilleur ) {
			$meilleur   = $nombre;
			$separateur = $candidat;
		}
	}

	// Découpage qui respecte les guillemets (une cellule peut contenir des retours à la ligne).
	$lignes   = array();
	$ligne    = array();
	$cellule  = '';
	$guillemet = false;
	$numero   = 1;
	$debut    = 1;
	$longueur = strlen( $texte );
	for ( $i = 0; $i < $longueur; $i++ ) {
		$c = $texte[ $i ];
		if ( $guillemet ) {
			if ( '"' === $c && $i + 1 < $longueur && '"' === $texte[ $i + 1 ] ) {
				$cellule .= '"';
				$i++;
			} elseif ( '"' === $c ) {
				$guillemet = false;
			} else {
				$cellule .= $c;
				if ( "\n" === $c ) {
					$numero++;
				}
			}
			continue;
		}
		if ( '"' === $c && '' === trim( $cellule ) ) {
			$guillemet = true;
			$cellule   = '';
		} elseif ( $c === $separateur ) {
			$ligne[] = $cellule;
			$cellule = '';
		} elseif ( "\n" === $c ) {
			$ligne[]  = $cellule;
			$lignes[] = array( $debut, $ligne );
			$ligne    = array();
			$cellule  = '';
			$numero++;
			$debut = $numero;
		} else {
			$cellule .= $c;
		}
	}
	if ( '' !== $cellule || $ligne ) {
		$ligne[]  = $cellule;
		$lignes[] = array( $debut, $ligne );
	}

	$entetes = array();
	$sortie  = array();
	foreach ( $lignes as $n => list( $num, $cellules ) ) {
		$cellules = array_map(
			function ( $v ) {
				return trim( (string) preg_replace( '/[\x00-\x09\x0B-\x1F\x7F]/u', ' ', $v ) );
			},
			$cellules
		);
		if ( '' === implode( '', $cellules ) ) {
			continue; // ligne vide
		}
		if ( ! $entetes ) {
			$entetes = $cellules;
			continue;
		}
		$assoc = array( '_ligne' => $num );
		foreach ( $entetes as $k => $entete ) {
			$assoc[ $k ] = mb_substr( (string) ( $cellules[ $k ] ?? '' ), 0, ECO_IA_EQ_MAX_CELLULE );
		}
		$sortie[] = $assoc;
	}
	return array(
		'entetes' => $entetes,
		'lignes'  => $sortie,
	);
}

/**
 * Oui ou non, comme on l'écrit dans un tableur.
 *
 * @param string $valeur Cellule.
 * @return bool|null true, false, ou null si la cellule n'est ni oui ni non.
 */
function eco_ia_eq_oui( $valeur ) {
	$cle = eco_ia_eq_cle( $valeur );
	if ( in_array( $cle, array( 'oui', 'o', 'yes', 'y', 'x', '1', 'vrai', 'true', 'actif', 'active' ), true ) ) {
		return true;
	}
	if ( in_array( $cle, array( 'non', 'n', 'no', '0', 'faux', 'false', 'inactif', 'inactive' ), true ) ) {
		return false;
	}
	return null;
}

/**
 * Tableur 1 · Les questions.
 *
 * @param string $texte Contenu du CSV.
 * @return array { questions: array[], erreurs: string[] }
 *         questions : [ { cle: q1, num, question, colonne, choix: [ { valeur, libelle } ] } ]
 */
function eco_ia_eq_importer_questions( $texte ) {
	$csv     = eco_ia_eq_csv_lire( $texte );
	$erreurs = array();
	$colonnes = array();
	foreach ( $csv['entetes'] as $k => $entete ) {
		$cle = eco_ia_eq_cle( $entete );
		if ( 0 === strpos( $cle, 'regle' ) || 'type' === $cle ) {
			$colonnes['regle'] = $k;
		} elseif ( false !== strpos( $cle, 'colonne' ) ) {
			$colonnes['colonne'] = $k;
		} elseif ( false !== strpos( $cle, 'voit' ) || false !== strpos( $cle, 'libelle' ) || false !== strpos( $cle, 'affiche' ) ) {
			$colonnes['libelle'] = $k;
		} elseif ( false !== strpos( $cle, 'valeur' ) ) {
			$colonnes['valeur'] = $k;
		} elseif ( false !== strpos( $cle, 'question' ) ) {
			$colonnes['question'] = $k;
		} elseif ( in_array( $cle, array( 'n', 'no', 'num', 'numero', 'n-de-question', 'numero-de-question' ), true ) ) {
			$colonnes['num'] = $k;
		}
	}
	foreach ( array( 'num' => 'N°', 'question' => 'Question', 'libelle' => 'Ce que voit le visiteur' ) as $cle => $nom ) {
		if ( ! isset( $colonnes[ $cle ] ) ) {
			$erreurs[] = "Colonne « $nom » introuvable dans la première ligne du tableur des questions.";
		}
	}
	if ( $erreurs ) {
		return array( 'questions' => array(), 'erreurs' => $erreurs );
	}

	$questions = array();
	foreach ( $csv['lignes'] as $ligne ) {
		$num     = (int) preg_replace( '/\D+/', '', (string) $ligne[ $colonnes['num'] ] );
		$libelle = (string) $ligne[ $colonnes['libelle'] ];
		if ( $num < 1 ) {
			$erreurs[] = "Ligne {$ligne['_ligne']} : le N° de la question doit être un nombre (1, 2, 3…).";
			continue;
		}
		if ( '' === $libelle ) {
			$erreurs[] = "Ligne {$ligne['_ligne']} : « Ce que voit le visiteur » est vide.";
			continue;
		}
		$valeur = eco_ia_eq_cle( isset( $colonnes['valeur'] ) && '' !== $ligne[ $colonnes['valeur'] ] ? $ligne[ $colonnes['valeur'] ] : $libelle );
		if ( ! isset( $questions[ $num ] ) ) {
			$questions[ $num ] = array(
				'cle'      => 'q' . $num,
				'num'      => $num,
				'question' => (string) $ligne[ $colonnes['question'] ],
				'colonne'  => isset( $colonnes['colonne'] ) ? eco_ia_eq_cle( $ligne[ $colonnes['colonne'] ] ) : '',
				'regle'    => '',
				'choix'    => array(),
			);
		}
		$q = &$questions[ $num ];
		if ( '' === $q['question'] ) {
			$q['question'] = (string) $ligne[ $colonnes['question'] ];
		}
		if ( '' === $q['colonne'] && isset( $colonnes['colonne'] ) ) {
			$q['colonne'] = eco_ia_eq_cle( $ligne[ $colonnes['colonne'] ] );
		}
		if ( isset( $colonnes['regle'] ) && '' !== $ligne[ $colonnes['regle'] ] ) {
			$regle = eco_ia_eq_cle( $ligne[ $colonnes['regle'] ] );
			if ( ! in_array( $regle, array( 'filtre', 'preference' ), true ) ) {
				$erreurs[] = "Ligne {$ligne['_ligne']} : la règle doit être « filtre » ou « préférence ».";
				unset( $q );
				continue;
			}
			$q['regle'] = $regle;
		}
		foreach ( $q['choix'] as $deja ) {
			if ( $deja['valeur'] === $valeur ) {
				$erreurs[] = "Ligne {$ligne['_ligne']} : la valeur « $valeur » existe déjà pour la question $num.";
				continue 2;
			}
		}
		$q['choix'][] = array(
			'valeur'  => $valeur,
			'libelle' => $libelle,
		);
		unset( $q );
	}
	ksort( $questions );
	foreach ( $questions as $num => &$q ) {
		$q['regle'] = '' !== $q['regle'] ? $q['regle'] : 'preference';
		if ( 'filtre' === $q['regle'] && '' === $q['colonne'] ) {
			$erreurs[] = "Question $num : un filtre a besoin d'une colonne de la base comparée.";
		}
		if ( '' === $q['question'] ) {
			$erreurs[] = "Question $num : le texte de la question est vide.";
		}
		if ( count( $q['choix'] ) < 2 ) {
			$erreurs[] = "Question $num : il faut au moins 2 réponses possibles.";
		}
	}
	unset( $q );
	if ( ! $questions ) {
		$erreurs[] = 'Aucune question trouvée : vérifiez que le tableur a une ligne par réponse possible.';
	} elseif ( count( $questions ) > ECO_IA_EQ_MAX_QUESTIONS ) {
		$erreurs[] = 'Trop de questions : ' . ECO_IA_EQ_MAX_QUESTIONS . ' au maximum (contrat commun).';
	} elseif ( count( $questions ) < ECO_IA_EQ_MIN_QUESTIONS ) {
		$erreurs[] = 'Pas assez de questions : votre tableur en compte ' . count( $questions ) . ', il en faut au moins '
			. ECO_IA_EQ_MIN_QUESTIONS . ' (et au plus ' . ECO_IA_EQ_MAX_QUESTIONS . '). Ajoutez des questions (une ligne par réponse possible), puis importez de nouveau.';
	}
	return array(
		'questions' => $erreurs ? array() : array_values( $questions ),
		'erreurs'   => $erreurs,
	);
}

/**
 * Tableur 2 · La base (une ligne par fiche).
 *
 * @param string $texte Contenu du CSV.
 * @return array { fiches: array[], colonnes: string[] (clé => nom affiché), erreurs: string[] }
 *         fiches : [ { id, titre, description, actif, precaution, source, page, champs: [ clé => valeur ] } ]
 */
function eco_ia_eq_importer_base( $texte ) {
	$csv      = eco_ia_eq_csv_lire( $texte );
	$erreurs  = array();
	$reconnus = array(
		'id'          => array( 'id', 'identifiant' ),
		'titre'       => array( 'titre', 'nom', 'titre-et-lieu' ),
		'description' => array( 'description', 'en-bref' ),
		'actif'       => array( 'actif', 'active' ),
		'precaution'  => array( 'precaution', 'precautions', 'avertissement' ),
		'source'      => array( 'source', 'sources' ),
		'page'        => array( 'page', 'lien', 'url' ),
	);
	$position = array();
	$colonnes = array(); // champs de l'équipe : clé => nom affiché
	foreach ( $csv['entetes'] as $k => $entete ) {
		$cle = eco_ia_eq_cle( $entete );
		if ( '' === $cle ) {
			continue;
		}
		foreach ( $reconnus as $role => $noms ) {
			if ( ! isset( $position[ $role ] ) && in_array( $cle, $noms, true ) ) {
				$position[ $role ] = $k;
				continue 2;
			}
		}
		if ( isset( $colonnes[ $cle ] ) ) {
			$erreurs[] = "Deux colonnes portent le même nom : « $entete ».";
			continue;
		}
		$colonnes[ $cle ] = $entete;
		$position[ 'champ:' . $cle ] = $k;
	}
	foreach ( array( 'id' => 'id', 'titre' => 'titre', 'description' => 'description', 'actif' => 'actif' ) as $role => $nom ) {
		if ( ! isset( $position[ $role ] ) ) {
			$erreurs[] = "Colonne « $nom » introuvable dans la première ligne de la base.";
		}
	}
	if ( $erreurs ) {
		return array( 'fiches' => array(), 'colonnes' => array(), 'erreurs' => $erreurs );
	}

	$fiches = array();
	foreach ( $csv['lignes'] as $ligne ) {
		$n     = $ligne['_ligne'];
		$id    = (string) $ligne[ $position['id'] ];
		$titre = (string) $ligne[ $position['titre'] ];
		if ( '' === $id ) {
			$erreurs[] = "Ligne $n : l'id est vide.";
			continue;
		}
		if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9-]{0,39}$/', $id ) ) {
			$erreurs[] = "Ligne $n : l'id « $id » doit s'écrire sans accent ni espace (lettres, chiffres et tirets), par exemple « " . ( eco_ia_eq_cle( $id ) ?: 'fiche-1' ) . ' ».';
			continue;
		}
		if ( isset( $fiches[ $id ] ) || '' !== eco_ia_eq_id_connu( $fiches, $id ) ) {
			$erreurs[] = "Ligne $n : l'id « $id » existe déjà. Chaque fiche a un id différent.";
			continue;
		}
		if ( '' === $titre ) {
			$erreurs[] = "Ligne $n : le titre est vide.";
			continue;
		}
		$actif = eco_ia_eq_oui( $ligne[ $position['actif'] ] );
		if ( null === $actif ) {
			$erreurs[] = "Ligne $n : la colonne « actif » doit contenir oui ou non.";
			continue;
		}
		$page = isset( $position['page'] ) ? (string) $ligne[ $position['page'] ] : '';
		if ( '' !== $page && ! preg_match( '#^(https?://|/)#i', $page ) ) {
			$erreurs[] = "Ligne $n : la page « $page » doit être un lien complet (https://…) ou commencer par « / ».";
			$page = '';
		}
		$champs = array();
		foreach ( $colonnes as $cle => $nom ) {
			$champs[ $cle ] = (string) $ligne[ $position[ 'champ:' . $cle ] ];
		}
		$fiches[ $id ] = array(
			'id'          => $id,
			'titre'       => $titre,
			'description' => (string) $ligne[ $position['description'] ],
			'actif'       => $actif,
			'precaution'  => isset( $position['precaution'] ) ? (string) $ligne[ $position['precaution'] ] : '',
			'source'      => isset( $position['source'] ) ? (string) $ligne[ $position['source'] ] : '',
			'page'        => $page,
			'champs'      => $champs,
		);
	}
	if ( ! $fiches ) {
		$erreurs[] = 'Aucune fiche trouvée : vérifiez que la base a une ligne par fiche.';
	} elseif ( count( $fiches ) > ECO_IA_EQ_MAX_FICHES ) {
		$erreurs[] = 'Trop de fiches : ' . ECO_IA_EQ_MAX_FICHES . ' au maximum.';
	}
	return array(
		'fiches'   => array_values( $fiches ),
		'colonnes' => $colonnes,
		'erreurs'  => $erreurs,
	);
}

/**
 * Les deux tableurs vont-ils ensemble ? Chaque question doit comparer une
 * colonne qui existe dans la base (ou aucune).
 *
 * @param array $questions Questions importées.
 * @param array $colonnes  Champs de l'équipe (clé => nom).
 * @return string[] Problèmes trouvés.
 */
function eco_ia_eq_verifier_ensemble( $questions, $colonnes ) {
	$problemes = array();
	foreach ( $questions as $q ) {
		if ( '' !== $q['colonne'] && ! isset( $colonnes[ $q['colonne'] ] ) ) {
			$problemes[] = "Question {$q['num']} : la colonne « {$q['colonne']} » n'existe pas dans la base. Colonnes disponibles : " . implode( ', ', array_values( $colonnes ) ) . '.';
		}
	}
	return $problemes;
}

/**
 * Le Coach de l'équipe, tel qu'importé.
 *
 * @return array { questions, fiches, colonnes, importe_le }
 */
function eco_ia_eq_coach() {
	$coach = get_option( 'eco_ia_eq_coach', array() );
	return array(
		'questions'  => (array) ( $coach['questions'] ?? array() ),
		'fiches'     => (array) ( $coach['fiches'] ?? array() ),
		'colonnes'   => (array) ( $coach['colonnes'] ?? array() ),
		'importe_le' => (string) ( $coach['importe_le'] ?? '' ),
	);
}

/**
 * Le Coach de l'équipe est-il prêt (questions et base importées) ?
 *
 * @return bool
 */
function eco_ia_eq_coach_pret() {
	$coach = eco_ia_eq_coach();
	return (bool) $coach['questions'] && (bool) $coach['fiches'];
}

/**
 * Les réglages du Coach de l'équipe, avec leurs valeurs par défaut.
 *
 * @return array
 */
function eco_ia_eq_reglages() {
	$defauts = array(
		'sujet'          => '',
		'titre'          => 'Trouvez ce qui vous convient',
		'chapeau'        => 'Répondez à quelques questions : le coach vous fait 3 propositions.',
		'bouton'         => 'Voir mes propositions',
		'titre_resultat' => 'Vos 3 propositions',
		'lien_fiche'     => 'Voir la fiche',
		'champ_libre'    => false,
		'champ_libre_titre' => 'Précisez votre situation (facultatif)',
		'max'            => 200,
		'vers_ia'        => array(),
		'preset'         => 'equilibre',
		'prompt'         => '',
	);
	$reglages = get_option( 'eco_ia_eq_coach_reglages', array() );
	$reglages = is_array( $reglages ) ? $reglages : array();
	// Un texte de page laissé vide reprend le texte par défaut (sauf le sujet et le prompt, facultatifs).
	foreach ( array( 'titre', 'chapeau', 'bouton', 'titre_resultat', 'lien_fiche', 'champ_libre_titre' ) as $cle ) {
		if ( isset( $reglages[ $cle ] ) && '' === trim( (string) $reglages[ $cle ] ) ) {
			unset( $reglages[ $cle ] );
		}
	}
	return array_merge( $defauts, $reglages );
}

/**
 * Les fiches, indexées par id.
 *
 * @param bool $actives_seulement true pour ne garder que celles que le Coach peut proposer.
 * @return array[]
 */
function eco_ia_eq_fiches( $actives_seulement = false ) {
	$liste = array();
	foreach ( eco_ia_eq_coach()['fiches'] as $f ) {
		if ( $actives_seulement && empty( $f['actif'] ) ) {
			continue;
		}
		$liste[ (string) $f['id'] ] = $f;
	}
	return $liste;
}

/**
 * Retrouve un id dans une liste indexée par id, sans tenir compte des majuscules
 * (l'IA peut écrire « f1 » pour « F1 ») ni des crochets qu'elle recopie parfois.
 *
 * @param array  $liste Liste indexée par id.
 * @param mixed  $id    Id proposé.
 * @return string L'id tel qu'il est écrit dans la liste, ou '' s'il est inconnu.
 */
function eco_ia_eq_id_connu( $liste, $id ) {
	if ( ! is_scalar( $id ) ) {
		return '';
	}
	$id = trim( (string) $id, " []\t" );
	if ( isset( $liste[ $id ] ) ) {
		return $id;
	}
	foreach ( array_keys( $liste ) as $cle ) {
		if ( 0 === strcasecmp( (string) $cle, $id ) ) {
			return (string) $cle;
		}
	}
	return '';
}
