# Roots : quiz sur les forêts du monde

Thème enfant WordPress (parent : Twenty Twenty-Five), cours DFEF, ISFSC, équipe 13.
Site en ligne : https://roots.emu.isfsc.be

## Le concept
Des quiz courts sur six forêts du monde. Chaque quiz réussi fait pousser l'arbre du membre sur sa page Profil. Le site est pensé d'abord pour le mobile.

## Fonctionnalités
- **Quiz** : 6 forêts, une explication et une source par réponse.
- **Profil** : l'arbre grandit avec les quiz réussis du mois.
- **Assistant augmenté** (extension Eco IA) : aide les membres à rédiger ce qu'ils ont retenu, avec un plan B par mots-clés.
- **Connexion** en pop-up (Profile Builder) et **Contact** (Contact Form 7).

## Équipe
Benit (configuration, documentation) et Marie (intégration CSS, thème enfant).
Enseignants : Holvoet et Bouchat.

## Outils
WordPress, PHP, CSS, JavaScript, Git, GitHub, VS Code, FileZilla, Claude (IA).
Extensions : Eco IA, Profile Builder, Contact Form 7, Yoast SEO.

## Conventions
- Une branche par tâche (`feature/…`, `fix/…`), puis une Pull Request vers `main`.
- Commits : `feat:`, `fix:`, `docs:`.
- Classes CSS en BEM, préfixées `roots-`.

## Où est le code
- `assets/` : CSS, JavaScript, images et questions des quiz
- `inc/` : le PHP du quiz et du profil, et une copie de l'extension Eco IA
- `templates/`, `patterns/` : modèles de pages
- Les pages et les réglages sont dans la base de données WordPress, pas dans ce dépôt.

## Installer
Activer Twenty Twenty-Five, copier ce dossier dans `wp-content/themes/roots`, puis activer Roots et les 4 extensions.