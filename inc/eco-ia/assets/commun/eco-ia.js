/**
 * Eco IA : l'interface des 4 fonctionnalités (pages des équipes et démo du cours).
 *
 * Règles du cours :
 *   - affichage avec textContent uniquement, jamais innerHTML : un <script>
 *     écrit dans un formulaire, ou renvoyé par l'IA, reste du texte ;
 *   - rien ne part sans clic ; pendant l'attente, le bouton est désactivé ;
 *   - si l'IA ne répond pas, le serveur renvoie la version simulée (plan B).
 * Les textes affichés viennent des documents du cours (objet ECOLOGIS.textes).
 */
( function () {
	if ( ! window.ECOLOGIS ) {
		return;
	}
	const T = ECOLOGIS.textes;
	const DELAI = 15000; // le serveur abandonne l'IA après 10 s : on lui laisse le temps d'envoyer le plan B.

	// --- Démonstration : « Avec l'IA / Sans IA / IA en panne » -----------------
	// Proposé aux personnes connectées (ECOLOGIS.bascule). Le choix vaut pour
	// l'onglet (sessionStorage) et ne change aucun réglage du site :
	//   ia     : comme d'habitude (le réglage du site décide) ;
	//   simule : version sans IA choisie volontairement (« mode: simule ») ;
	//   panne  : l'IA n'est pas appelée, le serveur sert le plan B, comme si elle
	//            ne répondait pas (route de la démo uniquement).
	const CLE_MODE = 'ecologis-mode';
	function modeChoisi() {
		if ( ! ECOLOGIS.bascule ) {
			return 'ia';
		}
		try {
			// Mode choisi dans la barre d'administration (démo du cours) : ?ecologis_mode=…
			const adresse = new URL( window.location.href );
			const demande = adresse.searchParams.get( 'ecologis_mode' );
			if ( [ 'ia', 'simule', 'panne' ].includes( demande ) ) {
				sessionStorage.setItem( CLE_MODE, demande );
				adresse.searchParams.delete( 'ecologis_mode' );
				window.history.replaceState( null, '', adresse.toString() );
			}
			const choix = sessionStorage.getItem( CLE_MODE );
			return [ 'ia', 'simule', 'panne' ].includes( choix ) ? choix : 'ia';
		} catch ( e ) {
			return 'ia';
		}
	}
	// Un site réglé sur la version simulée reste sans IA, quel que soit le bouton.
	const MODE = 'simule' === ECOLOGIS.mode && 'ia' === modeChoisi() ? 'simule' : modeChoisi();

	function bascule() {
		document.querySelectorAll( '.ecologis__bascule' ).forEach( ( groupe ) => {
			groupe.querySelectorAll( 'input[name="ecologis-mode"]' ).forEach( ( radio ) => {
				radio.checked = radio.value === MODE;
				if ( 'ia' === radio.value && 'simule' === ECOLOGIS.mode ) {
					radio.disabled = true;
				}
				radio.addEventListener( 'change', () => {
					try {
						sessionStorage.setItem( CLE_MODE, radio.value );
					} catch ( e ) {}
					window.location.reload(); // chaque page repart avec le bon mode (Chatbot : FAQ ou question libre)
				} );
			} );
			if ( 'simule' === ECOLOGIS.mode ) {
				groupe.append( el( 'p', 'La version connectée est désactivée dans Réglages › Eco IA.', 'ecologis__petit' ) );
			}
		} );
		const bandeaux = {
			simule: 'Version simulée (sans IA) · choisie avec le bouton de démonstration',
			panne: 'IA coupée pour la démonstration : chaque demande passe au plan B (version sans IA)',
		};
		if ( 'panne' === MODE || ( 'simule' === MODE && 'ia' === ECOLOGIS.mode ) ) {
			document.querySelectorAll( '.ecologis__version' ).forEach( ( p ) => {
				p.textContent = bandeaux[ MODE ];
				p.classList.add( 'ecologis__version--' + MODE );
			} );
		}
	}

	// --- Outils communs ------------------------------------------------------

	function el( balise, texte, classe ) {
		const noeud = document.createElement( balise );
		if ( texte ) {
			noeud.textContent = texte;
		}
		if ( classe ) {
			noeud.className = classe;
		}
		return noeud;
	}

	function lien( texte, adresse, classe ) {
		const a = el( 'a', texte, classe );
		a.href = adresse;
		return a;
	}

	function bouton( texte, action, classe ) {
		const b = el( 'button', texte, classe );
		b.type = 'button';
		b.addEventListener( 'click', action );
		return b;
	}

	// Les messages vont juste sous le formulaire ; « persistant » ne s'efface pas tout seul.
	function message( zone, texte, type, boutons ) {
		const p = el( 'p', texte, 'ecologis__message ecologis__message--' + ( type || 'info' ) );
		( boutons || [] ).forEach( ( b ) => p.append( ' ', b ) );
		zone.replaceChildren( p );
	}

	function etiquette( source, textes ) {
		if ( 'ia' === source ) {
			return el( 'p', textes.ia, 'ecologis__etiquette ecologis__etiquette--ia' );
		}
		return el( 'p', textes.simule, 'ecologis__etiquette ecologis__etiquette--simule' );
	}

	function avertissement( donnees ) {
		if ( ! donnees.avertissement ) {
			return null;
		}
		return el( 'p', donnees.avertissement.texte, 'ecologis__avertissement ecologis__avertissement--' + donnees.avertissement.type );
	}

	// Donnée personnelle repérable par une règle, sans IA : e-mail, téléphone (8 chiffres ou plus), lien.
	// Les dates (16/11/2026) sont écartées d'abord. Même règle que le serveur (garde-fous.php).
	function donneePerso( texte ) {
		const valide = ( a, mo, j ) => {
			const d = new Date( a, mo - 1, j );
			return d.getFullYear() === a && d.getMonth() === mo - 1 && d.getDate() === j;
		};
		// Date entière (rien de collé avant ou après, sauf un point de fin de phrase) et valide seulement.
		const sansDates = String( texte || '' ).replace(
			/(?<![\d\/-]|\d\.)(?:(\d{1,2})([\/.-])(\d{1,2})\2(\d{4}|\d{2})|(\d{4})-(\d{1,2})-(\d{1,2}))(?![\d\/-]|\.\d)/g,
			( tout, j, sep, mo, a, a2, mo2, j2 ) => {
				const ok = a2 ? valide( +a2, +mo2, +j2 ) : valide( 2 === a.length ? 2000 + +a : +a, +mo, +j );
				return ok ? ' ' : tout;
			}
		);
		return [
			/[^\s@]+@[^\s@]+\.[a-z]{2,}/i,
			/(?:\+|\b00)?\d(?:[\s.\/-]?\d){7,}/,
			/(?:https?:\/\/|www\.)\S+|\b[a-z0-9-]+\.(?:be|com|fr|org|net|eu)\b/i,
		].some( ( regle ) => regle.test( sansDates ) );
	}

	function nombre( n ) {
		return n.toLocaleString( 'fr-BE' );
	}

	/**
	 * Route commune du thème 1.3.0 (POST eco/v1/ia) quand il sert cette
	 * fonctionnalité : la demande est traduite au format du contrat commun
	 * (« type » au lieu de « fonction », réponses du Coach dans « reponses »).
	 * Renvoie null si la fonctionnalité reste sur la route de la démo.
	 * « IA en panne » n'existe que sur la route de la démo (le contrat commun
	 * ne connaît que ia et simule).
	 */
	function versTheme( corps ) {
		const types = ECOLOGIS.typesTheme || [];
		if ( 'panne' === MODE ) {
			return null;
		}
		if ( corps instanceof FormData ) {
			if ( ! types.includes( corps.get( 'fonction' ) ) ) {
				return null;
			}
			const traduit = new FormData();
			corps.forEach( ( valeur, cle ) => traduit.append( 'fonction' === cle ? 'type' : cle, valeur ) );
			return traduit;
		}
		if ( ! types.includes( corps.fonction ) ) {
			return null;
		}
		let entrees = corps.entrees || {};
		if ( 'coach' === corps.fonction ) {
			const { precisions, ...reponses } = entrees;
			entrees = precisions ? { reponses, precisions } : { reponses };
		}
		return { type: corps.fonction, entrees };
	}

	/**
	 * Envoie une demande à la route. Corps JSON, ou FormData pour une photo.
	 * Renvoie { ok, statut, donnees } ; les erreurs réseau deviennent statut 0.
	 */
	async function envoyer( corps ) {
		const commun = versTheme( corps );
		const adresse = commun ? ECOLOGIS.routeCommune : ECOLOGIS.route;
		corps = commun || corps;
		if ( 'ia' !== MODE ) {
			// Bouton de démonstration : le mode part avec chaque demande.
			if ( corps instanceof FormData ) {
				corps.append( 'mode', MODE );
			} else {
				corps = { ...corps, mode: MODE };
			}
		}
		const minuteur = new AbortController();
		const delai = setTimeout( () => minuteur.abort(), DELAI );
		const enJson = ! ( corps instanceof FormData );
		try {
			const reponse = await fetch( adresse, {
				method: 'POST',
				headers: enJson
					? { 'Content-Type': 'application/json', 'X-WP-Nonce': ECOLOGIS.nonce }
					: { 'X-WP-Nonce': ECOLOGIS.nonce },
				body: enJson ? JSON.stringify( corps ) : corps,
				signal: minuteur.signal,
			} );
			let donnees = {};
			try {
				donnees = await reponse.json();
			} catch ( e ) {
				donnees = {};
			}
			return { ok: reponse.ok, statut: reponse.status, donnees };
		} catch ( erreur ) {
			return { ok: false, statut: 0, donnees: {} };
		} finally {
			clearTimeout( delai );
		}
	}

	/** Message adapté à une erreur, avec les boutons prévus par les documents. */
	function erreur( zone, retour, m, reessayer ) {
		if ( 403 === retour.statut ) {
			message( zone, m.page_expiree, 'erreur', [ bouton( m.page_expiree_bouton, () => window.location.reload() ) ] );
		} else if ( 429 === retour.statut ) {
			message( zone, m.trop_demandes, 'erreur' );
		} else if ( 400 === retour.statut ) {
			message( zone, retour.donnees.message || m.erreur, 'erreur' );
		} else {
			message( zone, m.erreur, 'erreur', reessayer ? [ bouton( m.erreur_bouton || 'Réessayer', reessayer ) ] : [] );
		}
	}

	// --- Coach ---------------------------------------------------------------

	function coach( racine ) {
		const t = T.coach;
		const m = t.messages;
		const formulaire = racine.querySelector( 'form' );
		const envoi = formulaire.querySelector( 'button[type="submit"]' );
		const messages = racine.querySelector( '.ecologis__messages' );
		const resultat = racine.querySelector( '.ecologis__resultat' );

		// « hauteur » : le texte de l'avertissement, affiché dans chaque carte « en hauteur » (règle fixe du site).
		function carte( a, hauteur ) {
			const article = el( 'article', '', 'ecologis__carte' );
			article.append( el( 'h4', ( a.emoji ? a.emoji + ' ' : '' ) + a.titre ) );
			// Coach d'une équipe (includes/equipe) : pas de champ « encadrement », la pastille n'est pas affichée.
			if ( 'encadrement' in a ) {
				article.append( el( 'p', a.encadrement ? 'Public : ' + a.encadrement : '', 'ecologis__pastille' ) );
			}
			article.append( el( 'p', a.en_bref ) );
			if ( a.pour_vous ) {
				const pv = el( 'p', '', 'ecologis__pour-vous' );
				pv.append( el( 'strong', 'Pour vous : ' ), document.createTextNode( a.pour_vous ) );
				article.append( pv );
			}
			if ( a.precaution ) {
				// Démo : l'étiquette « Allergie… » ; Coach d'une équipe : la précaution de la fiche, écrite par le site.
				article.append( el( 'p', t.etiquettes.carte_allergie || '⚠ ' + a.precaution, 'ecologis__precaution' ) );
			}
			if ( a.url ) {
				article.append( lien( t.lien_fiche, a.url, 'ecologis__lien' ) );
			}
			if ( a.en_hauteur && hauteur ) {
				article.append( lien( hauteur, ECOLOGIS.hauteur, 'ecologis__hauteur ecologis__hauteur--carte' ) );
			}
			return article;
		}

		// Questions oubliées et précisions refusées : TOUTES les zones à corriger sont encadrées
		// en rouge en même temps ; un message sous le formulaire résume ce qu'il faut faire.
		const blocs = formulaire.querySelectorAll( '.ecologis__question' );
		const erreurs = formulaire.querySelector( '.ecologis__erreurs' ) || messages; // juste avant le bouton
		blocs.forEach( ( bloc ) => bloc.addEventListener( 'change', () => bloc.classList.remove( 'ecologis__question--manque' ) ) );

		// Précisions : une règle repère seule un e-mail, un numéro de téléphone ou un lien
		// (la même que le serveur, garde-fous.php). Message sous le champ, champ encadré en rouge.
		const champ = formulaire.querySelector( 'textarea[name="precisions"]' );
		const erreurChamp = champ ? el( 'span', '', 'ecologis__erreur-champ' ) : null;
		if ( champ ) {
			erreurChamp.id = 'ecologis-precisions-erreur';
			erreurChamp.hidden = true;
			champ.closest( 'label' ).append( erreurChamp );
			champ.addEventListener( 'input', () => marquerChamp( false ) );
		}
		function marquerChamp( refuse ) {
			if ( ! champ ) {
				return;
			}
			erreurChamp.textContent = refuse ? m.precisions_champ : '';
			erreurChamp.hidden = ! refuse;
			champ.classList.toggle( 'ecologis__champ--refuse', refuse );
			if ( refuse ) {
				champ.setAttribute( 'aria-invalid', 'true' );
				champ.setAttribute( 'aria-describedby', erreurChamp.id );
			} else {
				champ.removeAttribute( 'aria-invalid' );
				champ.removeAttribute( 'aria-describedby' );
			}
		}
		function donneeReperable( texte ) {
			return donneePerso( texte );
		}
		// [ 1, 2, 3 ] → « 1, 2 et 3 »
		function enListe( numeros ) {
			return numeros.length < 2 ? String( numeros[ 0 ] ) : numeros.slice( 0, -1 ).join( ', ' ) + ' et ' + numeros[ numeros.length - 1 ];
		}
		// Le message sous le formulaire, selon ce qui manque (questions) et ce qui est refusé (précisions).
		function aCorriger( manquantes, precisions ) {
			let texte = '';
			if ( manquantes.length ) {
				texte = ( 1 === manquantes.length ? m.manque_une : m.manque_plusieurs )
					.replace( '{nb}', manquantes.length )
					.replace( '{liste}', enListe( manquantes ) );
				if ( precisions ) {
					texte += m.et_precisions;
				}
			} else if ( precisions ) {
				texte = m.seulement_precisions;
			}
			return texte + m.puis_recliquer;
		}
		// Met en rouge tout ce qui est à corriger ; le curseur va à la première zone.
		function signaler( manquantes, precisions ) {
			blocs.forEach( ( bloc, i ) => bloc.classList.toggle( 'ecologis__question--manque', manquantes.includes( i + 1 ) ) );
			marquerChamp( precisions );
			if ( ! manquantes.length && ! precisions ) {
				erreurs.replaceChildren();
				return;
			}
			message( erreurs, aCorriger( manquantes, precisions ), 'erreur' );
			const premier = manquantes.length ? blocs[ manquantes[ 0 ] - 1 ].querySelector( 'input' ) : champ;
			if ( premier ) {
				premier.focus();
			}
		}

		async function demander() {
			const donnees = new FormData( formulaire );
			const manquantes = t.questions
				.map( ( q, i ) => ( donnees.get( q.cle ) ? 0 : i + 1 ) )
				.filter( Boolean );
			const precisions = !! champ && donneeReperable( champ.value );
			if ( manquantes.length || precisions ) {
				signaler( manquantes, precisions );
				return;
			}
			signaler( [], false );
			messages.replaceChildren();
			const entrees = Object.fromEntries( donnees );
			envoi.disabled = true;
			const libelle = envoi.textContent;
			envoi.textContent = m.bouton_attente;
			message( messages, m.attente, 'attente' );
			resultat.replaceChildren();

			const retour = await envoyer( { fonction: 'coach', entrees } );
			envoi.disabled = false;
			envoi.textContent = libelle;
			if ( ! retour.ok ) {
				// Le serveur refuse aussi les précisions (même règle) : même affichage que dans la page.
				const espaces = ( s ) => String( s || '' ).replace( /[\u00a0\u202f]/g, ' ' );
				if ( 400 === retour.statut && espaces( m.precisions_perso ) === espaces( retour.donnees.message ) ) {
					messages.replaceChildren(); // retire « Le coach choisit… »
					signaler( [], true );
					return;
				}
				erreur( messages, retour, m, demander );
				return;
			}
			const r = retour.donnees.resultat;
			if ( ! r ) {
				message( messages, m.aucun_resultat, 'info' );
				return;
			}
			messages.replaceChildren();
			const noeuds = [ etiquette( retour.donnees.source, t.etiquettes ) ];
			if ( 'plan-b' === retour.donnees.source ) {
				noeuds.push( el( 'p', m.plan_b, 'ecologis__message ecologis__message--info' ) );
			}
			// Sans IA, le message du contrat (« Version simplifiée… ») est déjà dit par l'étiquette et le plan B.
			if ( r.message && 'ia' === retour.donnees.source ) {
				noeuds.push( el( 'p', t.etiquettes.message_ia, 'ecologis__petit' ), el( 'p', r.message, 'ecologis__encouragement' ) );
			}
			if ( r.alertes && r.alertes.length ) {
				const liste = el( 'ul', '', 'ecologis__alertes' );
				r.alertes.forEach( ( a ) => liste.append( el( 'li', a ) ) );
				noeuds.push( liste );
			}
			if ( r.note_precisions ) {
				noeuds.push( el( 'p', r.note_precisions, 'ecologis__message ecologis__message--info ecologis__note-precisions' ) );
			}
			noeuds.push( el( 'h3', t.titre_resultat ) );
			const cartes = el( 'div', '', 'ecologis__cartes' );
			r.propositions.forEach( ( a ) => cartes.append( carte( a, r.avertissement_hauteur ) ) );
			noeuds.push( cartes );
			const avert = avertissement( retour.donnees );
			if ( avert ) {
				noeuds.push( avert );
			}
			if ( 'ia' === retour.donnees.source ) {
				noeuds.push( el( 'p', t.etiquettes.prudence, 'ecologis__petit' ) );
			}
			resultat.replaceChildren( ...noeuds );
		}

		formulaire.addEventListener( 'submit', ( evenement ) => {
			evenement.preventDefault();
			demander();
		} );
	}

	// --- Chatbot -------------------------------------------------------------

	function chatbot( racine ) {
		const t = T.chatbot;
		const m = t.messages;
		const fil = racine.querySelector( '.ecologis__conversation' );
		const faq = racine.querySelector( '.ecologis__faq' );
		const formulaire = racine.querySelector( '.ecologis__question-libre' );
		const champ = formulaire.querySelector( 'textarea' );
		const compteur = formulaire.querySelector( '.ecologis__compteur' );
		const envoi = formulaire.querySelector( 'button[type="submit"]' );
		const messages = racine.querySelector( '.ecologis__messages' );
		const CLE = 'ecologis-chatbot';

		// Mémoire de la conversation : dans l'onglet seulement (sessionStorage),
		// effacée à sa fermeture ou par « Nouvelle conversation ».
		function memoire() {
			try {
				return JSON.parse( sessionStorage.getItem( CLE ) || '[]' );
			} catch ( e ) {
				return [];
			}
		}
		function memoriser( echanges ) {
			try {
				sessionStorage.setItem( CLE, JSON.stringify( echanges.slice( -3 ) ) );
			} catch ( e ) {}
		}

		function bulle( qui, texte, extra ) {
			const div = el( 'div', '', 'ecologis__bulle ecologis__bulle--' + qui );
			div.append( el( 'p', texte ) );
			( extra || [] ).forEach( ( n ) => n && div.append( n ) );
			fil.append( div );
			div.scrollIntoView( { block: 'nearest' } );
		}

		function liensPages( pages ) {
			if ( ! pages || ! pages.length ) {
				return null;
			}
			const p = el( 'p', '', 'ecologis__pages' );
			pages.forEach( ( page ) => p.append( lien( t.etiquettes.voir_page + page.titre, page.url, 'ecologis__lien' ), ' ' ) );
			return p;
		}

		// La FAQ à boutons : version simulée et plan B.
		function afficherFaq() {
			faq.replaceChildren( el( 'p', t.question_entree, 'ecologis__petit' ) );
			const categories = el( 'div', '', 'ecologis__boutons' );
			t.categories.forEach( ( categorie ) => {
				categories.append(
					bouton( categorie.titre, () => {
						const questions = el( 'div', '', 'ecologis__boutons' );
						categorie.questions.filter( ( q ) => false !== q.bouton && false !== q.actif ).forEach( ( q ) => {
							questions.append(
								bouton( q.question, () => {
									bulle( 'personne', q.question );
									bulle( 'site', q.reponse, [
										etiquette( 'simule', t.etiquettes ),
										q.avertissement_hauteur ? lien( t.avertissement_hauteur, ECOLOGIS.hauteur, 'ecologis__hauteur' ) : null,
										// Chatbot d'une équipe : la précaution de la fiche, écrite par le site.
										q.precaution ? el( 'p', '⚠ ' + q.precaution, 'ecologis__precaution' ) : null,
										q.url ? liensPages( [ { titre: q.page.titre, url: q.url } ] ) : null,
									] );
								}, 'ecologis__secondaire' )
							);
						} );
						questions.append( bouton( t.champ.bouton_retour, afficherFaq, 'ecologis__lien' ) );
						faq.replaceChildren( el( 'p', categorie.titre, 'ecologis__petit' ), questions );
					}, 'ecologis__secondaire' )
				);
			} );
			categories.append(
				bouton( t.sortie.libelle, () => {
					bulle( 'personne', t.sortie.libelle );
					bulle( 'site', t.sortie.reponse, [ t.sortie.url ? liensPages( [ { titre: t.sortie.page.titre, url: t.sortie.url } ] ) : null ] );
				}, 'ecologis__lien' )
			);
			faq.append( categories );
		}

		// Question vide ou trop longue : message juste avant les boutons, champ encadré en rouge.
		const erreursSaisie = formulaire.querySelector( '.ecologis__erreurs' ) || messages;
		function signalerQuestion( texte ) {
			champ.classList.toggle( 'ecologis__champ--refuse', !! texte );
			if ( texte ) {
				champ.setAttribute( 'aria-invalid', 'true' );
				message( erreursSaisie, texte, 'erreur' );
				champ.focus();
			} else {
				champ.removeAttribute( 'aria-invalid' );
				erreursSaisie.replaceChildren();
			}
		}

		async function demander() {
			const question = champ.value.trim();
			if ( ! question ) {
				signalerQuestion( m.vide );
				return;
			}
			if ( question.length > 300 ) {
				signalerQuestion( nombre( question.length ) + ' / 300 : raccourcissez votre question.' );
				return;
			}
			signalerQuestion( '' );
			if ( donneePerso( question ) ) {
				signalerQuestion( m.donnee_perso );
				return;
			}
			const historique = memoire();
			bulle( 'personne', question );
			champ.value = '';
			compteur.textContent = '0 / 300';
			envoi.disabled = true;
			message( messages, m.attente, 'attente' );

			const retour = await envoyer( { fonction: 'chatbot', entrees: { question, historique } } );
			envoi.disabled = false;
			if ( ! retour.ok ) {
				erreur( messages, retour, m );
				champ.value = question;
				return;
			}
			messages.replaceChildren();
			const r = retour.donnees.resultat;
			if ( ! r ) {
				message( messages, m.plan_b, 'info' );
				afficherFaq();
				return;
			}
			// Message écrit par le site (hors sujet, absent des fiches) : pas d'étiquette « IA ».
			if ( r.du_site ) {
				bulle( 'site', r.reponse, [ liensPages( r.pages ) ] );
				return;
			}
			// L'avertissement « En hauteur » vient des fiches utilisées : écrit par le site, jamais par l'IA.
			bulle( 'site', r.reponse, [
				etiquette( 'ia', t.etiquettes ),
				r.avertissement_hauteur ? lien( r.avertissement_hauteur, ECOLOGIS.hauteur, 'ecologis__hauteur' ) : null,
				// Chatbot d'une équipe : les précautions des fiches citées, écrites par le site, jamais par l'IA.
				...( r.precautions || [] ).map( ( texte ) => el( 'p', '⚠ ' + texte, 'ecologis__precaution' ) ),
				liensPages( r.pages ),
				avertissement( retour.donnees ),
			] );
			historique.push( { question, reponse: r.reponse } );
			memoriser( historique );
		}

		// Question libre avec l'IA, et aussi « IA en panne » (pour montrer le passage à la FAQ) ;
		// sans IA, directement la FAQ à boutons.
		if ( 'simule' !== MODE ) {
			formulaire.hidden = false;
			memoire().forEach( ( echange ) => {
				bulle( 'personne', echange.question );
				bulle( 'site', echange.reponse );
			} );
		} else {
			afficherFaq();
		}
		champ.addEventListener( 'input', () => {
			champ.classList.remove( 'ecologis__champ--refuse' );
			champ.removeAttribute( 'aria-invalid' );
			compteur.textContent = nombre( champ.value.length ) + ' / 300';
		} );
		formulaire.querySelector( '[data-action="nouvelle"]' ).addEventListener( 'click', () => {
			try {
				sessionStorage.removeItem( CLE );
			} catch ( e ) {}
			fil.replaceChildren();
			faq.replaceChildren();
			messages.replaceChildren();
		} );
		formulaire.addEventListener( 'submit', ( evenement ) => {
			evenement.preventDefault();
			demander();
		} );
	}

	// --- Assistant augmenté --------------------------------------------------

	function assistant( racine ) {
		const t = T.assistant;
		const m = t.messages;
		const formulaire = racine.querySelector( 'form' );
		const champ = formulaire.querySelector( 'textarea[name="texte"]' );
		const compteur = formulaire.querySelector( '.ecologis__compteur' );
		const aider = formulaire.querySelector( '[data-action="aider"]' );
		const publier = formulaire.querySelector( 'button[type="submit"]' );
		const messages = racine.querySelector( '.ecologis__messages' );
		const resultat = racine.querySelector( '.ecologis__resultat' );
		let aidee = false;

		function entrees() {
			return Object.fromEntries( new FormData( formulaire ) );
		}

		// Contrôle de la page, avant tout envoi : le texte, la commune et la date, TOUS en même temps.
		// Chaque champ à corriger est encadré en rouge ; les messages s'affichent juste au-dessus des boutons.
		// Le serveur refait les mêmes contrôles (assistant.php). Le titre est facultatif.
		const commune = formulaire.querySelector( 'select[name="commune"]' );
		const date = formulaire.querySelector( 'input[name="date"]' );
		const titre = formulaire.querySelector( 'input[name="titre"]' );
		const controles = [ titre, champ, commune, date ];
		function marquer( zone, refuse ) {
			zone.classList.toggle( 'ecologis__champ--refuse', refuse );
			if ( refuse ) {
				zone.setAttribute( 'aria-invalid', 'true' );
			} else {
				zone.removeAttribute( 'aria-invalid' );
			}
		}
		controles.forEach( ( zone ) => {
			zone.addEventListener( 'input', () => marquer( zone, false ) );
			zone.addEventListener( 'change', () => marquer( zone, false ) );
		} );
		function aujourdhui() {
			const d = new Date();
			return d.getFullYear() + '-' + String( d.getMonth() + 1 ).padStart( 2, '0' ) + '-' + String( d.getDate() ).padStart( 2, '0' );
		}
		function longueurOk() {
			const erreurs = [];
			const n = champ.value.trim().length;
			if ( n < 10 ) {
				erreurs.push( [ champ, m.trop_court ] );
			} else if ( n > 2000 ) {
				erreurs.push( [ champ, nombre( n ) + ' / ' + nombre( 2000 ) + ' : raccourcissez votre texte.' ] );
			}
			if ( n >= 10 && donneePerso( champ.value ) ) {
				erreurs.push( [ champ, m.donnee_perso_texte ] );
			}
			if ( donneePerso( titre.value ) ) {
				erreurs.unshift( [ titre, m.donnee_perso_titre ] );
			}
			if ( ! commune.value ) {
				erreurs.push( [ commune, m.commune_manquante ] );
			}
			if ( ! date.value || date.value > aujourdhui() ) {
				erreurs.push( [ date, m.date_invalide ] );
			}
			controles.forEach( ( zone ) => marquer( zone, erreurs.some( ( e ) => e[ 0 ] === zone ) ) );
			if ( ! erreurs.length ) {
				return true;
			}
			message( messages, erreurs.map( ( e ) => e[ 1 ] ).join( ' ' ), 'erreur' );
			erreurs[ 0 ][ 0 ].focus();
			return false;
		}

		async function demanderAide() {
			if ( ! longueurOk() ) {
				return;
			}
			aider.disabled = true;
			message( messages, m.attente, 'attente' );
			resultat.replaceChildren();
			const retour = await envoyer( { fonction: 'assistant', entrees: entrees() } );
			aider.disabled = false;
			if ( ! retour.ok ) {
				erreur( messages, retour, m, demanderAide );
				return;
			}
			messages.replaceChildren();
			const r = retour.donnees.resultat;
			// Hors sujet (jugé par l'IA) : message du site au-dessus des boutons, texte en rouge, lien vers le Chatbot.
			if ( r && r.hors_sujet ) {
				marquer( champ, true );
				message( messages, r.message || m.hors_sujet, 'erreur', ECOLOGIS.chatbot ? [ lien( m.hors_sujet_lien, ECOLOGIS.chatbot, 'ecologis__lien' ) ] : [] );
				champ.focus();
				return;
			}
			const noeuds = [ etiquette( retour.donnees.source, t.etiquettes ) ];
			if ( 'plan-b' === retour.donnees.source ) {
				noeuds.push( el( 'p', m.plan_b, 'ecologis__message ecologis__message--info' ) );
			}
			if ( r.securite && r.securite.length ) {
				const encadre = el( 'ul', '', 'ecologis__alertes' );
				r.securite.forEach( ( s ) => encadre.append( el( 'li', s ) ) );
				noeuds.push( encadre );
			}
			const suggestion = el( 'textarea', '', 'ecologis__suggestion' );
			suggestion.value = r.suggestion;
			suggestion.rows = 5;
			noeuds.push( suggestion );
			if ( r.categorie ) {
				const p = el( 'p', 'Famille proposée : ' + r.categorie + ' ', 'ecologis__petit' );
				p.append(
					bouton( 'Choisir cette famille', () => {
						const radio = formulaire.querySelector( 'input[name="famille"][value="' + CSS.escape( r.categorie_id ) + '"]' );
						if ( radio ) {
							radio.checked = true;
						}
					}, 'ecologis__lien' )
				);
				noeuds.push( p );
			}
			noeuds.push(
				el( 'p', '', 'ecologis__boutons' ),
				avertissement( retour.donnees ) || el( 'span' ),
				el( 'p', 'ia' === retour.donnees.source ? t.etiquettes.prudence : '', 'ecologis__petit' )
			);
			noeuds[ noeuds.length - 3 ].append(
				bouton( t.boutons.utiliser, () => {
					champ.value = suggestion.value;
					champ.dispatchEvent( new Event( 'input' ) );
					aidee = 'ia' === retour.donnees.source;
					resultat.replaceChildren();
				} ),
				' ',
				bouton( t.boutons.garder, () => resultat.replaceChildren(), 'ecologis__secondaire' )
			);
			resultat.replaceChildren( ...noeuds );
		}

		async function envoyerObservation( evenement ) {
			evenement.preventDefault();
			if ( ! longueurOk() ) {
				return;
			}
			publier.disabled = true;
			const valeurs = entrees();
			if ( aidee ) {
				valeurs.texte = valeurs.texte + '\n\n(' + t.etiquettes.publication_aidee + ')';
			}
			const retour = await envoyer( { fonction: 'observation', entrees: valeurs } );
			publier.disabled = false;
			if ( ! retour.ok || ! retour.donnees.resultat || ! retour.donnees.resultat.publie ) {
				erreur( messages, retour, m );
				return;
			}
			formulaire.reset();
			aidee = false;
			compteur.textContent = '0 / ' + nombre( 2000 );
			resultat.replaceChildren();
			message( messages, t.confirmation, 'succes', ECOLOGIS.observations ? [ lien( t.confirmation_lien, ECOLOGIS.observations, 'ecologis__lien' ) ] : [] );
		}

		champ.addEventListener( 'input', () => {
			compteur.textContent = nombre( champ.value.length ) + ' / ' + nombre( 2000 );
		} );
		aider.addEventListener( 'click', demanderAide );
		formulaire.addEventListener( 'submit', envoyerObservation );
	}

	// --- Assistant d'une équipe (includes/equipe/assistant.php) -----------------
	// Même principe que l'Assistant de la démo, avec le formulaire de l'équipe :
	// titre facultatif (désactivable), texte (longueur réglée), jusqu'à 3 champs en plus
	// (liste, date, texte court) qui ne partent jamais vers l'IA, et la catégorie.

	function assistantEquipe( racine ) {
		const t = T.assistant_equipe;
		const m = t.messages;
		const formulaire = racine.querySelector( 'form' );
		const champ = formulaire.querySelector( 'textarea[name="texte"]' );
		const titre = formulaire.querySelector( 'input[name="titre"]' );
		const compteur = formulaire.querySelector( '.ecologis__compteur' );
		const aider = formulaire.querySelector( '[data-action="aider"]' );
		const publier = formulaire.querySelector( 'button[type="submit"]' );
		const messages = racine.querySelector( '.ecologis__messages' );
		const resultat = racine.querySelector( '.ecologis__resultat' );
		const enPlus = t.champs.map( ( c ) => ( { ...c, zone: formulaire.querySelector( '[name="' + c.nom + '"]' ) } ) ).filter( ( c ) => c.zone );
		const controles = [ titre, champ, ...enPlus.map( ( c ) => c.zone ) ].filter( Boolean );
		let aidee = false;

		function entrees() {
			return { ...Object.fromEntries( new FormData( formulaire ) ), aidee };
		}
		function marquer( zone, refuse ) {
			zone.classList.toggle( 'ecologis__champ--refuse', refuse );
			if ( refuse ) {
				zone.setAttribute( 'aria-invalid', 'true' );
			} else {
				zone.removeAttribute( 'aria-invalid' );
			}
		}
		controles.forEach( ( zone ) => {
			zone.addEventListener( 'input', () => marquer( zone, false ) );
			zone.addEventListener( 'change', () => marquer( zone, false ) );
		} );
		function aujourdhui() {
			const d = new Date();
			return d.getFullYear() + '-' + String( d.getMonth() + 1 ).padStart( 2, '0' ) + '-' + String( d.getDate() ).padStart( 2, '0' );
		}

		// Contrôle de la page, avant tout envoi. Le serveur refait les mêmes contrôles.
		// pourPublier : les champs en plus obligatoires doivent être remplis.
		function controler( pourPublier ) {
			const erreurs = [];
			const n = champ.value.trim().length;
			if ( n < t.min ) {
				erreurs.push( [ champ, m.trop_court ] );
			} else if ( n > t.max ) {
				erreurs.push( [ champ, nombre( n ) + ' / ' + nombre( t.max ) + ' : ' + m.trop_long ] );
			}
			if ( n >= t.min && donneePerso( champ.value ) ) {
				erreurs.push( [ champ, m.donnee_perso_texte ] );
			}
			if ( titre && donneePerso( titre.value ) ) {
				erreurs.unshift( [ titre, m.donnee_perso_titre ] );
			}
			enPlus.forEach( ( c ) => {
				const v = c.zone.value.trim();
				if ( 'texte' === c.type && donneePerso( v ) ) {
					erreurs.push( [ c.zone, m.donnee_perso_champ ] );
				} else if ( 'date' === c.type && v && v > aujourdhui() ) {
					erreurs.push( [ c.zone, m.date_invalide.replace( '{champ}', c.libelle ) ] );
				} else if ( pourPublier && c.obligatoire && ! v ) {
					erreurs.push( [ c.zone, m.obligatoire.replace( '{champ}', c.libelle ) ] );
				}
			} );
			controles.forEach( ( zone ) => marquer( zone, erreurs.some( ( e ) => e[ 0 ] === zone ) ) );
			if ( ! erreurs.length ) {
				return true;
			}
			message( messages, erreurs.map( ( e ) => e[ 1 ] ).join( ' ' ), 'erreur' );
			erreurs[ 0 ][ 0 ].focus();
			return false;
		}

		async function demanderAide() {
			if ( ! controler( false ) ) {
				return;
			}
			aider.disabled = true;
			message( messages, m.attente, 'attente' );
			resultat.replaceChildren();
			const retour = await envoyer( { fonction: 'assistant', entrees: entrees() } );
			aider.disabled = false;
			if ( ! retour.ok ) {
				erreur( messages, retour, m, demanderAide );
				return;
			}
			messages.replaceChildren();
			const r = retour.donnees.resultat || {};
			if ( r.hors_sujet ) {
				marquer( champ, true );
				message( messages, r.message || m.hors_sujet, 'erreur' );
				champ.focus();
				return;
			}
			const noeuds = [ etiquette( 'ia' === retour.donnees.source ? 'ia' : 'simule', t.etiquettes ) ];
			if ( 'plan-b' === retour.donnees.source ) {
				noeuds.push( el( 'p', m.plan_b, 'ecologis__message ecologis__message--info' ) );
			}
			if ( r.securite && r.securite.length ) {
				const encadre = el( 'ul', '', 'ecologis__alertes' );
				r.securite.forEach( ( s ) => encadre.append( el( 'li', s ) ) );
				noeuds.push( encadre );
			}
			let suggestion = null;
			if ( r.suggestion ) {
				suggestion = el( 'textarea', '', 'ecologis__suggestion' );
				suggestion.value = r.suggestion;
				suggestion.rows = 5;
				noeuds.push( suggestion );
			} else {
				noeuds.push( el( 'p', t.etiquettes.aucune, 'ecologis__petit' ) );
			}
			// La catégorie proposée reste affichée après « Utiliser la suggestion » : la personne choisit quand elle veut.
			let ligneCategorie = null;
			if ( r.categorie ) {
				ligneCategorie = el( 'p', t.etiquettes.categorie + r.categorie + ' ', 'ecologis__petit' );
				const choisir = bouton( t.etiquettes.choisir, () => {
					const radio = formulaire.querySelector( 'input[name="categorie"][value="' + CSS.escape( r.categorie_id ) + '"]' );
					if ( radio ) {
						radio.checked = true;
						choisir.remove();
					}
				}, 'ecologis__lien' );
				ligneCategorie.append( choisir );
				noeuds.push( ligneCategorie );
			}
			const boutons = el( 'p', '', 'ecologis__boutons' );
			if ( suggestion ) {
				boutons.append(
					bouton( t.boutons.utiliser, () => {
						champ.value = suggestion.value;
						champ.dispatchEvent( new Event( 'input' ) );
						aidee = 'ia' === retour.donnees.source;
						if ( ligneCategorie && ligneCategorie.querySelector( 'button' ) ) {
							resultat.replaceChildren( ligneCategorie );
						} else {
							resultat.replaceChildren();
						}
					} ),
					' '
				);
			}
			boutons.append( bouton( t.boutons.garder, () => resultat.replaceChildren(), 'ecologis__secondaire' ) );
			noeuds.push( boutons, avertissement( retour.donnees ) || el( 'span' ), el( 'p', 'ia' === retour.donnees.source ? t.etiquettes.prudence : '', 'ecologis__petit' ) );
			resultat.replaceChildren( ...noeuds );
		}

		async function envoyerContribution( evenement ) {
			evenement.preventDefault();
			if ( ! controler( true ) ) {
				return;
			}
			publier.disabled = true;
			const retour = await envoyer( { fonction: 'contribution', entrees: entrees() } );
			publier.disabled = false;
			if ( ! retour.ok || ! retour.donnees.resultat || ! retour.donnees.resultat.publie ) {
				erreur( messages, retour, m );
				return;
			}
			formulaire.reset();
			aidee = false;
			compteur.textContent = '0 / ' + nombre( t.max );
			resultat.replaceChildren();
			message( messages, t.confirmation, 'succes' );
		}

		champ.addEventListener( 'input', () => {
			compteur.textContent = nombre( champ.value.length ) + ' / ' + nombre( t.max );
		} );
		aider.addEventListener( 'click', demanderAide );
		formulaire.addEventListener( 'submit', envoyerContribution );
	}

	// --- Caméra --------------------------------------------------------------

	function camera( racine ) {
		const t = T.camera;
		const m = t.messages;
		const messages = racine.querySelector( '.ecologis__messages' );
		const resultat = racine.querySelector( '.ecologis__resultat' );
		const questionnaire = racine.querySelector( '.ecologis__questionnaire' );
		const apercu = racine.querySelector( '.ecologis__apercu' );
		const actions = racine.querySelector( '.ecologis__actions-photo' );
		let photo = null;
		const zonePhoto = racine.querySelector( '.ecologis__photo' );
		// Photo refusée (format, poids) : la zone photo est encadrée en rouge, le message s'affiche juste en dessous.
		function marquerPhoto( refusee ) {
			if ( zonePhoto ) {
				zonePhoto.classList.toggle( 'ecologis__photo--refusee', refusee );
			}
		}

		function montrerQuestionnaire() {
			questionnaire.hidden = false;
			questionnaire.scrollIntoView( { block: 'nearest' } );
		}

		function fiche( f, source, confiance, explication ) {
			const article = el( 'article', '', 'ecologis__carte' );
			article.append( etiquette( source, t.etiquette_resultat ), el( 'h4', ( f.emoji ? f.emoji + ' ' : '' ) + f.nom ) );
			if ( confiance ) {
				article.append( el( 'p', 'plutot_sur' === confiance ? t.confiance.plutot_sur : t.confiance.pas_sur, 'ecologis__pastille' ) );
				if ( 'pas_sur' === confiance ) {
					article.append( el( 'p', m.confiance_faible, 'ecologis__message ecologis__message--info' ) );
				}
			}
			if ( explication ) {
				article.append( el( 'p', explication ) );
			}
			article.append( el( 'p', f.en_bref ) );
			if ( f.reconnaitre ) {
				article.append( el( 'p', f.reconnaitre, 'ecologis__petit' ) );
			}
			if ( t.encadre_securite && t.encadre_securite.famille === f.id && t.encadre_securite.texte ) {
				article.append( el( 'p', t.encadre_securite.texte, 'ecologis__alertes' ) );
			}
			if ( f.precaution ) {
				article.append( el( 'p', f.precaution, 'ecologis__precaution' ) );
			}
			if ( f.url ) { // Caméra d'une équipe : une catégorie sans page n'a pas de lien
				article.append( lien( t.boutons.voir_fiche, f.url, 'ecologis__lien' ) );
			}
			return article;
		}

		// Réduit la photo dans le navigateur : plus légère, et redessinée, donc
		// sans ses informations cachées (le serveur les retire aussi).
		function reduire( fichier ) {
			return new Promise( ( resoudre, rejeter ) => {
				const image = new Image();
				image.onload = () => {
					const echelle = Math.min( 1, 1568 / Math.max( image.width, image.height ) );
					const toile = document.createElement( 'canvas' );
					toile.width = Math.round( image.width * echelle );
					toile.height = Math.round( image.height * echelle );
					toile.getContext( '2d' ).drawImage( image, 0, 0, toile.width, toile.height );
					toile.toBlob( ( blob ) => ( blob ? resoudre( blob ) : rejeter() ), 'image/jpeg', 0.85 );
				};
				image.onerror = rejeter;
				image.src = URL.createObjectURL( fichier );
			} );
		}

		async function reconnaitre() {
			if ( ! photo ) {
				return;
			}
			const bouton = actions.querySelector( '[data-action="reconnaitre"]' );
			bouton.disabled = true;
			message( messages, m.attente, 'attente' );
			resultat.replaceChildren();
			let corps;
			try {
				corps = new FormData();
				corps.append( 'fonction', 'camera' );
				corps.append( 'photo', await reduire( photo ), 'photo.jpg' );
			} catch ( e ) {
				bouton.disabled = false;
				message( messages, m.photo_refusee, 'erreur' );
				return;
			}
			const retour = await envoyer( corps );
			bouton.disabled = false;
			if ( ! retour.ok ) {
				// Photo refusée par le serveur (poids, format, fichier illisible) : dire pourquoi, et quoi faire.
				if ( 400 === retour.statut && /^eco_photo_/.test( retour.donnees.code || '' ) ) {
					marquerPhoto( true );
					message( messages, retour.donnees.message || m.photo_refusee, 'erreur', [ autrePhoto(), versTroisQuestions() ] );
					return;
				}
				erreur( messages, retour, m );
				return;
			}
			const r = retour.donnees.resultat;
			if ( ! r ) {
				message( messages, m.plan_b, 'info' );
				montrerQuestionnaire();
				return;
			}
			// Photo refusée par l'IA : un message par cause. Un visage → aucune reconnaissance.
			const refus = {
				visage: [ m.refus_visage, [ autrePhoto(), versTroisQuestions() ] ],
				personne: [ m.refus_personne, [ autrePhoto() ] ],
				floue: [ m.floue, [ autrePhoto(), versTroisQuestions() ] ],
				hors_sujet: [ m.hors_sujet, [ autrePhoto(), versTroisQuestions() ] ],
			};
			if ( refus[ r.statut ] ) {
				message( messages, refus[ r.statut ][ 0 ], 'erreur', refus[ r.statut ][ 1 ] );
				return;
			}
			messages.replaceChildren();
			resultat.replaceChildren(
				fiche( r.famille, 'ia', r.confiance, r.explication ),
				avertissement( retour.donnees ) || el( 'span' ),
				bouton_( t.boutons.pas_ca, montrerQuestionnaire )
			);
		}

		function bouton_( texte, action ) {
			return bouton( texte, action, 'ecologis__lien' );
		}

		// Efface la photo, le résultat et les messages : on recommence.
		function reprendre() {
			marquerPhoto( false );
			photo = null;
			apercu.hidden = true;
			if ( actions ) {
				actions.hidden = true;
			}
			resultat.replaceChildren();
			messages.replaceChildren();
		}

		function autrePhoto() {
			return bouton_( t.boutons.reprendre_photo || 'Reprendre une photo', reprendre );
		}

		function versTroisQuestions() {
			return bouton_( t.boutons.repondre_questions || 'Répondre à 3 questions', montrerQuestionnaire );
		}

		racine.querySelectorAll( 'input[type="file"]' ).forEach( ( entree ) => {
			entree.addEventListener( 'change', () => {
				const fichier = entree.files[ 0 ];
				entree.value = '';
				if ( ! fichier ) {
					return;
				}
				// Contrôle avant l'envoi (le serveur le refait) : rien ne part inutilement.
				if ( ! [ 'image/jpeg', 'image/png' ].includes( fichier.type ) ) {
					marquerPhoto( true );
					message( messages, m.format_refuse, 'erreur', [ versTroisQuestions() ] );
					return;
				}
				if ( fichier.size > 4 * 1024 * 1024 ) {
					marquerPhoto( true );
					message( messages, m.poids_refuse || m.format_refuse, 'erreur', [ versTroisQuestions() ] );
					return;
				}
				marquerPhoto( false );
				photo = fichier;
				apercu.querySelector( 'img' ).src = URL.createObjectURL( fichier );
				apercu.hidden = false;
				actions.hidden = false;
				messages.replaceChildren();
				resultat.replaceChildren();
			} );
		} );
		if ( actions ) {
			actions.querySelector( '[data-action="reconnaitre"]' ).addEventListener( 'click', reconnaitre );
			actions.querySelector( '[data-action="reprendre"]' ).addEventListener( 'click', reprendre );
		}
		const versQuestionnaire = racine.querySelector( '[data-action="questionnaire"]' );
		if ( versQuestionnaire ) {
			versQuestionnaire.addEventListener( 'click', montrerQuestionnaire );
		}
		// Bouton de démonstration « Sans IA » : comme un site réglé sans IA, le questionnaire tout de suite, sans photo.
		if ( 'simule' === MODE && zonePhoto ) {
			zonePhoto.hidden = true;
			if ( versQuestionnaire ) {
				versQuestionnaire.closest( 'p' ).hidden = true;
			}
			questionnaire.hidden = false;
		}

		questionnaire.querySelectorAll( '.ecologis__question' ).forEach( ( bloc ) => bloc.addEventListener( 'change', () => bloc.classList.remove( 'ecologis__question--manque' ) ) );
		questionnaire.addEventListener( 'submit', async ( evenement ) => {
			evenement.preventDefault();
			const reponses = Object.fromEntries( new FormData( questionnaire ) );
			const blocs = questionnaire.querySelectorAll( '.ecologis__question' );
			const zone = questionnaire.querySelector( '.ecologis__erreurs' ) || messages;
			const manquantes = [ ...blocs ].map( ( bloc, i ) => ( bloc.querySelector( 'input:checked' ) ? 0 : i + 1 ) ).filter( Boolean );
			blocs.forEach( ( bloc, i ) => bloc.classList.toggle( 'ecologis__question--manque', manquantes.includes( i + 1 ) ) );
			if ( manquantes.length ) {
				const liste = manquantes.length < 2 ? String( manquantes[ 0 ] ) : manquantes.slice( 0, -1 ).join( ', ' ) + ' et ' + manquantes[ manquantes.length - 1 ];
				const modele = 1 === manquantes.length ? m.manque_une : m.manque_plusieurs;
				message( zone, ( modele || 'Répondez aux 3 questions.' ).replace( '{nb}', manquantes.length ).replace( '{liste}', liste ), 'erreur' );
				blocs[ manquantes[ 0 ] - 1 ].querySelector( 'input' ).focus();
				return;
			}
			zone.replaceChildren();
			const retour = await envoyer( { fonction: 'camera', entrees: { questionnaire: reponses } } );
			if ( ! retour.ok ) {
				erreur( messages, retour, m );
				return;
			}
			messages.replaceChildren();
			const r = retour.donnees.resultat;
			resultat.replaceChildren( r && r.famille ? fiche( r.famille, 'simule' ) : el( 'p', m.aucune || 'Aucune famille ne correspond à ces réponses.', 'ecologis__message' ) );
		} );
	}

	bascule();
	const fonctions = { coach, chatbot, assistant, camera, 'assistant-equipe': assistantEquipe };
	document.querySelectorAll( '[data-ecologis]' ).forEach( ( racine ) => {
		const lancer = fonctions[ racine.dataset.ecologis ];
		if ( lancer ) {
			lancer( racine );
		}
	} );
} )();
