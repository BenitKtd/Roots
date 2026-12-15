/* ===== Quiz : le moteur (les questions sont dans assets/quiz/<foret>.json) ===== */

// Petit outil : crée une balise avec une classe et un texte
const creer = (balise, classe, texte) => {
  const element = document.createElement(balise);
  if (classe) element.className = classe;
  if (texte) element.textContent = texte;
  return element;
};

// Mélange une liste au hasard (méthode de Fisher-Yates)
const melanger = (liste) => {
  for (let i = liste.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [liste[i], liste[j]] = [liste[j], liste[i]];
  }
  return liste;
};

document.querySelectorAll('.roots-quiz').forEach(async (quiz) => {
  // 1. Charger les questions de la forêt
  let donnees;
  try {
    donnees = await (await fetch(quiz.dataset.questions)).json();
  } catch (erreur) {
    quiz.textContent = 'Le quiz n’a pas pu se charger. Recharge la page.';
    return;
  }

  const questions = donnees.questions;
  let numero = 0; // la question en cours (0 = la première)
  let score = 0;  // le nombre de bonnes réponses
  const resultats = []; // pour chaque question : true = juste, false = fausse

  // Le bouton « Partager » est un bloc WordPress : on le retire, il reviendra sur l'écran de fin
  const partager = document.querySelector('.roots-quiz__partager');
  partager?.remove();

  // 2. Afficher la question en cours
  function afficherQuestion() {
    const q = questions[numero];
    quiz.replaceChildren(); // vide la boîte

    // La progression : une graine par question
    const graines = creer('div', 'roots-quiz__graines');
    graines.setAttribute('role', 'img');
    graines.setAttribute('aria-label', `Question ${numero + 1} sur ${questions.length}`);
    questions.forEach((_, i) => {
      const graine = creer('span', 'roots-quiz__graine');
      if (i < numero) graine.classList.add('roots-quiz__graine--faite');
      if (i === numero) graine.classList.add('roots-quiz__graine--en-cours');
      graines.append(graine);
    });

    // La question
    const titre = creer('h2', 'roots-quiz__question', q.question);
    titre.tabIndex = -1; // pour pouvoir y placer le focus plus tard

    // Les réponses, dans un ordre mélangé
    const reponses = creer('div', 'roots-quiz__reponses');
    const liste = melanger(q.reponses.map((texte, i) => ({ texte, bonne: i === q.bonne })));
    let bonBouton; // le bouton de la bonne réponse
    liste.forEach((r) => {
      const bouton = creer('button', 'roots-quiz__reponse', r.texte);
      bouton.type = 'button';
      if (r.bonne) bonBouton = bouton;
      bouton.addEventListener('click', () => choisir(bouton, r.bonne, reponses, q, bonBouton));
      reponses.append(bouton);
    });

    quiz.append(graines, titre, reponses);
  }

  // 3. Quand on clique sur une réponse
  function choisir(bouton, bonne, reponses, q, bonBouton) {
    // Une seule tentative : on bloque tous les boutons
    reponses.querySelectorAll('button').forEach((b) => { b.disabled = true; });
    bouton.classList.add(bonne ? 'roots-quiz__reponse--juste' : 'roots-quiz__reponse--fausse');
    if (!bonne) bonBouton.classList.add('roots-quiz__reponse--juste'); // montre la bonne réponse
    if (bonne) score++;
    resultats.push(bonne);

    // Le panneau : verdict, explication, source, bouton suivant
    const panneau = creer('div', 'roots-quiz__panneau');
    const verdict = creer('p', 'roots-quiz__verdict', bonne ? '✓ Bonne réponse !' : '✕ Pas tout à fait.');
    verdict.tabIndex = -1; // pour y placer le focus
    const explication = creer('p', 'roots-quiz__explication', q.explication);
    const source = creer('a', 'roots-quiz__source', 'Source : ' + q.source.titre);
    source.href = q.source.url;
    source.target = '_blank';   // s'ouvre dans un nouvel onglet
    source.rel = 'noopener';    // sécurité pour les liens vers d'autres sites
    const dernier = numero + 1 === questions.length;
    const suivant = creer('button', 'roots-quiz__suivant', dernier ? 'Voir mon score' : 'Question suivante');
    suivant.type = 'button';
    suivant.addEventListener('click', () => {
      numero++;
      if (dernier) {
        afficherFin(); // l'écran de fin : partie 3
      } else {
        afficherQuestion();
        quiz.querySelector('.roots-quiz__question').focus();
      }
    });

    panneau.append(verdict, explication, source, suivant);
    quiz.append(panneau);
    verdict.focus();
  }

  // 4. L'écran de fin
  function afficherFin() {
    quiz.replaceChildren();
    const reussi = score / questions.length >= donnees.seuil;

    // Prévient le reste du site que le quiz est fini (reussite.js l'enregistre pour le profil)
    quiz.dispatchEvent(new CustomEvent('roots:quiz-fini', {
      bubbles: true,
      detail: { foret: quiz.dataset.foret, reussi, score },
    }));

    // L'arbre viendra plus tard : pour l'instant, une pousse
    const arbre = creer('div', 'roots-quiz__arbre', '🌱');
    arbre.setAttribute('aria-hidden', 'true'); // décoratif : le lecteur d'écran l'ignore

    // Les graines : olive si juste, brique si fausse
    const graines = creer('div', 'roots-quiz__graines');
    graines.setAttribute('role', 'img');
    const s = score > 1 ? 's' : ''; // pluriel seulement à partir de 2
    graines.setAttribute('aria-label', `${score} bonne${s} réponse${s} sur ${questions.length}`);
    resultats.forEach((juste) => {
      graines.append(creer('span', 'roots-quiz__graine roots-quiz__graine--' + (juste ? 'juste' : 'fausse')));
    });

    const titre = creer('h2', 'roots-quiz__score', `${score} / ${questions.length}`);
    titre.tabIndex = -1;
    const message = creer('p', 'roots-quiz__message', reussi ? 'Bravo, ton arbre pousse !' : 'Presque ! Réessaie.');

    const rejouer = creer('button', 'roots-quiz__rejouer', 'Rejouer');
    rejouer.type = 'button';
    rejouer.addEventListener('click', () => {
      numero = 0;
      score = 0;
      resultats.length = 0; // vide la liste
      afficherQuestion();
      quiz.querySelector('.roots-quiz__question').focus();
    });

    quiz.append(arbre, graines, titre, message);
    if (partager) quiz.append(partager); // le bloc WordPress revient ici
    quiz.append(rejouer);
    titre.focus();
  }

  afficherQuestion();
});
