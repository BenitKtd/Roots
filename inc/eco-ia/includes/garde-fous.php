<?php
/**
 * Les garde-fous (sanitisation), communs aux fonctionnalités des équipes et à la démo du cours.
 *
 * Chaque fonction illustre une notion de base du cours :
 *   - vérifier le type (liste fermée, date, image) ;
 *   - limiter la longueur ;
 *   - nettoyer le texte (balises HTML, caractères de contrôle) ;
 *   - limiter le nombre d'appels.
 * La réponse de l'IA passe par les mêmes contrôles que le formulaire :
 * on ne lui fait pas confiance non plus.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nettoie un texte libre : balises retirées, caractères de contrôle retirés,
 * espaces superflus retirés, longueur limitée.
 *
 * @param mixed $valeur   Valeur reçue.
 * @param int   $max      Nombre maximum de caractères.
 * @param bool  $lignes   true pour garder les retours à la ligne.
 * @return string Texte propre (vide si la valeur n'est pas un texte).
 */
function eco_ia_eco_texte( $valeur, $max, $lignes = false ) {
	if ( ! is_string( $valeur ) ) {
		return '';
	}
	$texte = strip_tags( $valeur );
	$texte = preg_replace( $lignes ? '/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u', ' ', $texte );
	if ( null === $texte ) {
		return ''; // UTF-8 invalide.
	}
	$texte = $lignes ? preg_replace( "/[ \t]+/u", ' ', $texte ) : preg_replace( '/\s+/u', ' ', $texte );
	return mb_substr( trim( $texte ), 0, (int) $max );
}

/**
 * Texte écrit par l'IA : nettoyé comme un texte de formulaire, et, s'il est
 * trop long, coupé à la fin de la dernière phrase complète (jamais au milieu).
 *
 * @param mixed $valeur Valeur reçue.
 * @param int   $max    Nombre maximum de caractères.
 * @param bool  $lignes true pour garder les retours à la ligne.
 * @return string
 */
function eco_ia_eco_phrases( $valeur, $max, $lignes = false ) {
	$texte = eco_ia_eco_texte( $valeur, 10000, $lignes );
	if ( mb_strlen( $texte ) <= $max ) {
		return $texte;
	}
	$coupe = mb_substr( $texte, 0, $max );
	$fin   = max( (int) mb_strrpos( $coupe, '.' ), (int) mb_strrpos( $coupe, '!' ), (int) mb_strrpos( $coupe, '?' ) );
	return $fin > $max / 2 ? mb_substr( $coupe, 0, $fin + 1 ) : rtrim( mb_substr( $coupe, 0, $max - 1 ) ) . '…';
}

/**
 * Liste fermée : la valeur doit être exactement une des valeurs permises.
 *
 * @param mixed    $valeur Valeur reçue.
 * @param string[] $permis Valeurs permises.
 * @return string|null La valeur, ou null si elle n'est pas permise.
 */
function eco_ia_eco_choix( $valeur, $permis ) {
	return is_string( $valeur ) && in_array( $valeur, $permis, true ) ? $valeur : null;
}

/**
 * Une date au format AAAA-MM-JJ qui existe vraiment, et pas dans le futur.
 *
 * @param mixed  $valeur    Valeur reçue.
 * @param string $aujourdhui Date du jour (AAAA-MM-JJ), pour les tests.
 * @return string|null
 */
function eco_ia_eco_date( $valeur, $aujourdhui = '' ) {
	if ( ! is_string( $valeur ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $valeur, $m ) ) {
		return null;
	}
	if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		return null;
	}
	$aujourdhui = '' !== $aujourdhui ? $aujourdhui : gmdate( 'Y-m-d' );
	return $valeur <= $aujourdhui ? $valeur : null;
}

/**
 * Limite d'appels : 20 demandes par tranche de 10 minutes et par adresse, comme le thème.
 * L'adresse n'est jamais gardée en clair : seule son empreinte sert de clé.
 *
 * @return bool true si la demande est permise.
 */
function eco_ia_eco_limite_appels() {
	$adresse = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'inconnue';
	$cle     = 'eco_ia_eco_' . md5( $adresse );
	$nombre  = (int) get_transient( $cle );
	if ( $nombre >= 20 ) {
		return false;
	}
	set_transient( $cle, $nombre + 1, 10 * MINUTE_IN_SECONDS );
	return true;
}

/**
 * La demande partira-t-elle vraiment vers l'IA ? Seulement si le site est en version
 * connectée et que la demande n'est ni simulée ni en « panne » (bouton de démonstration).
 * En classe, tout le monde passe par le même wifi (une seule adresse) : les demandes
 * simulées ne coûtent rien et ne doivent pas épuiser la limite d'appels (0.6.2).
 *
 * @param string $mode Mode de la demande : ia, simule ou panne.
 * @return bool
 */
function eco_ia_eco_appel_reel( $mode ) {
	return 'ia' === eco_ia_mode() && ! in_array( $mode, array( 'simule', 'panne' ), true );
}

/**
 * Limite d'appels, comptée seulement pour une demande qui part vers l'IA,
 * et toujours pour une demande qui écrit dans la base (« ecriture » : un texte
 * publié en attente de relecture), pour qu'on ne puisse pas remplir le site.
 *
 * @param string $mode Mode de la demande : ia, simule, panne, ou ecriture.
 * @return WP_Error|null Erreur 429 si la limite est atteinte, sinon null.
 */
function eco_ia_eco_quota( $mode ) {
	if ( ( 'ecriture' !== $mode && ! eco_ia_eco_appel_reel( $mode ) ) || eco_ia_eco_limite_appels() ) {
		return null;
	}
	return new WP_Error( 'eco_trop', 'Trop de demandes en peu de temps. Patientez quelques minutes, puis réessayez.', array( 'status' => 429 ) );
}

/**
 * Retire les informations cachées d'une photo (lieu GPS, appareil, date…)
 * sans toucher à l'image elle-même.
 *   - JPEG : on enlève les blocs APP1 à APP15 (EXIF, XMP…) et les commentaires.
 *   - PNG  : on enlève les blocs de texte, de date et EXIF.
 *
 * @param string $binaire Contenu du fichier.
 * @param string $mime    image/jpeg ou image/png.
 * @return string|null Le fichier nettoyé, ou null s'il est mal formé.
 */
function eco_ia_eco_sans_metadonnees( $binaire, $mime ) {
	if ( 'image/jpeg' === $mime ) {
		if ( "\xFF\xD8" !== substr( $binaire, 0, 2 ) ) {
			return null;
		}
		$propre = "\xFF\xD8";
		$i      = 2;
		$taille = strlen( $binaire );
		while ( $i + 4 <= $taille ) {
			if ( "\xFF" !== $binaire[ $i ] ) {
				return null;
			}
			$marqueur = ord( $binaire[ $i + 1 ] );
			if ( 0xDA === $marqueur ) {
				return $propre . substr( $binaire, $i ); // début de l'image : on garde tout le reste.
			}
			$longueur = unpack( 'n', substr( $binaire, $i + 2, 2 ) )[1];
			if ( $longueur < 2 || $i + 2 + $longueur > $taille ) {
				return null;
			}
			$garder = ! ( $marqueur >= 0xE1 && $marqueur <= 0xEF ) && 0xFE !== $marqueur;
			if ( $garder ) {
				$propre .= substr( $binaire, $i, 2 + $longueur );
			}
			$i += 2 + $longueur;
		}
		return null;
	}

	if ( 'image/png' === $mime ) {
		$signature = "\x89PNG\r\n\x1A\n";
		if ( 0 !== strpos( $binaire, $signature ) ) {
			return null;
		}
		$propre  = $signature;
		$i       = 8;
		$taille  = strlen( $binaire );
		$retires = array( 'tEXt', 'zTXt', 'iTXt', 'eXIf', 'tIME' );
		while ( $i + 12 <= $taille ) {
			$longueur = unpack( 'N', substr( $binaire, $i, 4 ) )[1];
			$type     = substr( $binaire, $i + 4, 4 );
			if ( $i + 12 + $longueur > $taille ) {
				return null;
			}
			if ( ! in_array( $type, $retires, true ) ) {
				$propre .= substr( $binaire, $i, 12 + $longueur );
			}
			$i += 12 + $longueur;
			if ( 'IEND' === $type ) {
				return $propre;
			}
		}
		return null;
	}

	return null;
}

/**
 * Contrôle complet d'une photo envoyée : type réel lu dans le fichier (pas
 * dans son nom), poids, image lisible, informations cachées retirées.
 *
 * @param string $chemin Fichier temporaire reçu.
 * @param int    $poids  Poids annoncé, en octets.
 * @return string|array Data URI prête pour l'IA, ou array( 'erreur' => code ).
 */
function eco_ia_eco_photo( $chemin, $poids ) {
	if ( ! is_string( $chemin ) || '' === $chemin || ! is_readable( $chemin ) ) {
		return array( 'erreur' => 'absente' );
	}
	if ( (int) $poids > 4 * 1024 * 1024 || filesize( $chemin ) > 4 * 1024 * 1024 ) {
		return array( 'erreur' => 'trop_lourde' );
	}
	$infos = @getimagesize( $chemin );
	$mime  = is_array( $infos ) ? $infos['mime'] : '';
	if ( ! in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
		return array( 'erreur' => 'format' );
	}
	$propre = eco_ia_eco_sans_metadonnees( (string) file_get_contents( $chemin ), $mime );
	if ( null === $propre ) {
		return array( 'erreur' => 'format' );
	}
	return 'data:' . $mime . ';base64,' . base64_encode( $propre );
}

/**
 * Un texte libre contient-il une donnée qu'une règle peut repérer seule,
 * sans IA : une adresse e-mail, un numéro de téléphone (8 chiffres ou plus)
 * ou un lien ? Un nom ou une adresse postale, eux, ne se repèrent pas par
 * une règle : la page rappelle de ne pas les écrire. La même règle tourne
 * dans la page (assets/commun/eco-ia.js), pour prévenir avant l'envoi.
 *
 * @param string $texte Texte déjà nettoyé.
 * @return bool
 */
function eco_ia_eco_donnee_reperable( $texte ) {
	$regles = array(
		'/[^\s@]+@[^\s@]+\.[a-z]{2,}/iu',                                    // e-mail
		'/(?:\+|\b00)?\d(?:[\s.\/-]?\d){7,}/u',                              // téléphone
		'/(?:https?:\/\/|www\.)\S+|\b[a-z0-9-]+\.(?:be|com|fr|org|net|eu)\b/iu', // lien
	);
	// Une date (16/11/2026, 16-11-26, 2026-11-16) n'est pas un numéro de téléphone : on l'écarte d'abord,
	// mais seulement si elle est entière (rien de collé avant ou après, sauf un point de fin de phrase) et
	// valide. Sinon « 0470.12.34.56 » perdrait « 12.34.56 » et le numéro passerait.
	$texte = (string) preg_replace_callback(
		'/(?<![\d\/-]|\d\.)(?:(\d{1,2})([\/.-])(\d{1,2})\2(\d{4}|\d{2})|(\d{4})-(\d{1,2})-(\d{1,2}))(?![\d\/-]|\.\d)/u',
		function ( $m ) {
			if ( ! empty( $m[5] ) ) {
				$ok = checkdate( (int) $m[6], (int) $m[7], (int) $m[5] );
			} else {
				$an = 2 === strlen( $m[4] ) ? 2000 + (int) $m[4] : (int) $m[4];
				$ok = checkdate( (int) $m[3], (int) $m[1], $an );
			}
			return $ok ? ' ' : $m[0];
		},
		(string) $texte
	);
	foreach ( $regles as $regle ) {
		if ( preg_match( $regle, (string) $texte ) ) {
			return true;
		}
	}
	return false;
}
