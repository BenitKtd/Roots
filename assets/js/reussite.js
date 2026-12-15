/* ===== Enregistrer un quiz réussi (membre connecté seulement) =====
   quiz.js envoie l'évènement « roots:quiz-fini » à la fin d'un quiz.
   Si c'est réussi, on l'envoie à WordPress (inc/profil.php), qui le garde dans le profil du membre.
   Une fois enregistré, un bouton « Voir mon arbre » apparaît sur l'écran de fin. */
document.addEventListener('roots:quiz-fini', async (e) => {
  const { foret, reussi } = e.detail;
  if (!reussi || !foret || !window.rootsReussite) return;

  try {
    const reponse = await fetch(window.rootsReussite.url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': window.rootsReussite.nonce,
      },
      body: JSON.stringify({ foret }),
    });
    // Enregistré : l'arbre a bien grandi, on peut aller le voir
    if (reponse.ok) ajouterBoutonProfil(e.target);
  } catch (erreur) {
    // Pas de connexion : le quiz reste affiché normalement, seul l'enregistrement est perdu
    console.warn('ROOTS : le quiz réussi n’a pas pu être enregistré.', erreur);
  }
});

// Le bouton « Voir mon arbre », à côté de « Partager mon résultat » et « Faire un autre quiz »
function ajouterBoutonProfil(quiz) {
  if (!window.rootsReussite.profil) return;
  if (!quiz.querySelector('.roots-quiz__score')) return; // on a déjà cliqué sur Rejouer
  if (quiz.querySelector('.roots-voir-arbre')) return;   // le bouton est déjà là

  // Mêmes classes que les boutons WordPress : même style, sans CSS en plus
  const bouton = document.createElement('div');
  bouton.className = 'wp-block-button roots-btn-connexion roots-voir-arbre';
  const lien = document.createElement('a');
  lien.className = 'wp-block-button__link wp-element-button';
  lien.href = window.rootsReussite.profil;
  lien.textContent = 'Voir mon arbre';
  bouton.append(lien);

  // En premier dans la rangée de boutons, sinon juste avant « Rejouer »
  const rangee = quiz.querySelector('.roots-quiz__partager');
  if (rangee) rangee.prepend(bouton);
  else quiz.querySelector('.roots-quiz__rejouer')?.before(bouton);
}
