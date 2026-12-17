<?php
/**
 * Plugin Name: Eco IA
 * Description: Extension du cours Déploiement IA (ISFSC). Branche la fonctionnalité intelligente de votre équipe (Coach perso, Chatbot IA, Assistant augmenté ou Caméra intelligente) sur votre site, à partir de vos propres tableurs importés dans Réglages › Eco IA, en version simulée ou connectée à Claude. Se branche aussi sur le thème Eco Starter Pack.
 * Version:     0.6.2
 * Author:      Cours Déploiement IA, ISFSC
 * Text Domain: eco-ia
 *
 * Qui fait quoi :
 *   - Le thème (front-end) : page, formulaire, états, route /wp-json/eco/v1/ia,
 *     plan B et mention de transparence.
 *   - Cette extension : le prompt, la base de connaissances et l'appel au modèle.
 *
 * La clé d'API n'est JAMAIS dans ce dossier ni dans le dépôt : elle se saisit
 * dans Réglages › Connecteurs, avec l'extension « AI Provider for Anthropic ».
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ECO_IA_DIR', plugin_dir_path( __FILE__ ) );

// Démo du cours : présente dans la version de démonstration (dépôt GitHub),
// absente du ZIP des étudiant·es (dossier includes/ecologis retiré par Outils/fabriquer_zip_extension.py).
define( 'ECO_IA_AVEC_DEMO', is_dir( ECO_IA_DIR . 'includes/ecologis' ) );

require_once ECO_IA_DIR . 'includes/reglages.php';
require_once ECO_IA_DIR . 'includes/claude.php';
require_once ECO_IA_DIR . 'includes/json.php';
require_once ECO_IA_DIR . 'includes/garde-fous.php'; // contrôles des entrées et des réponses de l'IA
require_once ECO_IA_DIR . 'includes/commun.php';     // typographie, HTML sûr, jeton des pages

// Démo du cours : 4 fonctionnalités, route et prompts propres (voir docs/ dans le dépôt).
// « theme » branche la démo sur la route commune du thème 1.3.0 (filtres
// eco_ia_entrees et eco_ia_reponse, 4 arguments, mode ia|simule).
if ( ECO_IA_AVEC_DEMO ) {
	foreach ( array( 'donnees', 'prompts', 'coach', 'chatbot', 'assistant', 'camera', 'route', 'theme', 'pages', 'installer', 'navigation', 'reglages' ) as $module ) {
		require_once ECO_IA_DIR . 'includes/ecologis/' . $module . '.php';
	}
}

// Fonctionnalité d'une équipe (moteur commun) : le Coach (deux tableurs), le Chatbot et l'Assistant (un tableur chacun),
// la Caméra en bonus (deux tableurs), importés dans Réglages › Eco IA (voir docs/equipe-*.md).
// « fonctionnalite » : le choix du binôme, qui crée seulement SA page et, pour l'Assistant, SON menu.
foreach ( array( 'donnees', 'coach', 'chatbot', 'assistant', 'camera', 'route', 'page', 'reglages', 'chatbot-page', 'chatbot-reglages', 'assistant-page', 'assistant-reglages', 'camera-page', 'camera-reglages', 'contributions', 'liens', 'fonctionnalite' ) as $module ) {
	require_once ECO_IA_DIR . 'includes/equipe/' . $module . '.php';
}
register_activation_hook( __FILE__, 'eco_ia_eq_activation' );

// Démo active par défaut dans la version de démonstration : menu « Observations » dès l'installation.
// Elle se coupe dans Réglages › Eco IA (case « Activer la démo du cours ») : voir includes/demo.php.
if ( ECO_IA_AVEC_DEMO ) {
	require_once ECO_IA_DIR . 'includes/demo.php';
	if ( ! eco_ia_demo_active() ) {
		eco_ia_demo_couper();
	}
}
