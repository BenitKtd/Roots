# Thème Enfant - Roots (Atelier DFEF #1)

## 👥 Équipe et Concept
- **Membres :** Benit, Marie 
- **Enseignants :** Holvoet et Bouchat
- **Concept du projet :** Un site web eco-challenge. Il s'agit de quiz court avec comme "récompense" une poussé virtuel d'un arbre. L'utilisateur peut partager ses résultats sur les réseaux sociaux.

## 🛠️ Outils utilisés
- WordPress, PHP, CSS, JavaScript, Git, VS Code, IA

## 📐 Conventions de travail
- **Branches :** `feature/nom-tache`
- **Commits :** `feat: description`

## 📋 Répartition des tâches
- Marie : Intégration CSS / Thème enfant (flexible)
- Benit : Configuration et documentation (flexible)

## 🌳 Page profil (feature/page-profil)
L'arbre pousse avec les quiz réussis du mois (0 à 6 → Graine … Arbre complet). Code : `inc/profil.php`, `assets/css/profil.css`, `assets/js/profil.js`.

**Dans l'éditeur, page Profil :**
- Titre du stade : classe `roots-stade` sur le titre (son texte est remplacé par le stade), ou `[roots_stade]` dans le titre.
- Dans le grand groupe vert : un bloc « Code court » avec `[roots_arbre]`.
- Sous le groupe : un bloc « Code court » avec `[roots_progression]` (remplace « 1 / 6 quiz réussis » et « Prochain stade »).
- Titre des biomes : classe `roots-mois` (devient « Biomes de décembre »), ou « Biomes de `[roots_mois]` ». Les images des biomes s'affichent en cercles.
- Chaque image de biome, *Avancé › Classe(s) CSS supplémentaire(s)* : `roots-biome roots-biome--amazonie` (`--borneo`, `--nouvelle-guinee`, `--taiga-siberienne`, `--mangroves`, `--bassin-du-congo`).
- Bouton Continuer : classe `roots-continuer` (il mène au prochain biome à faire).

**Enregistrement :** sur une page `[roots_quiz]`, `assets/js/reussite.js` repère l'écran de fin, compte les bonnes réponses et, si le quiz est réussi, l'enregistre dans le profil du membre connecté (méta `roots_reussites`, par mois). Les fichiers du quiz (`quiz.php`, `quiz.js`) ne sont pas modifiés.

**Tester un stade :** connecté en admin, ajouter `?etape=3` à l'adresse de la page profil.
