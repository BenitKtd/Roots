/* ===== Enregistrer un quiz réussi (membre connecté seulement) =====
   Chargé par inc/profil.php sur les pages de quiz. On ne modifie pas quiz.js :
   on surveille la boîte du quiz, et quand l'écran de fin s'affiche (le score),
   on compte les bonnes réponses. Si c'est réussi, on prévient WordPress, qui le garde dans le profil. */

document.querySelectorAll('.roots-quiz').forEach(async (quiz) => {
  if (!window.rootsReussite) return;

  // Le nom de la forêt et le seuil de réussite viennent du fichier de questions (ex. …/assets/quiz/amazonie.json)
  const adresse = quiz.dataset.questions || '';
  const foret = quiz.dataset.foret || (adresse.match(/\/([a-z-]+)\.json/) || [])[1];
  if (!foret) return;
  let seuil = 0.6;
  try {
    seuil = (await (await fetch(adresse)).json()).seuil ?? seuil;
  } catch (erreur) { /* on garde 0,6 */ }

  let dejaEnvoye = false;

  // À chaque changement dans la boîte du quiz…
  new MutationObserver(async () => {
    const ecranDeFin = quiz.querySelector('.roots-quiz__score');
    if (!ecranDeFin) { dejaEnvoye = false; return; } // on est revenu aux questions (Rejouer)
    if (dejaEnvoye) return;
    dejaEnvoye = true;

    // … sur l'écran de fin : graines olive = bonnes réponses
    const justes = quiz.querySelectorAll('.roots-quiz__graine--juste').length;
    const total = quiz.querySelectorAll('.roots-quiz__graine').length;
    if (!total || justes / total < seuil) return; // pas réussi : rien à enregistrer

    try {
      const reponse = await fetch(window.rootsReussite.url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': window.rootsReussite.nonce },
        body: JSON.stringify({ foret }),
      });
      if (reponse.ok) ajouterBoutonProfil(quiz); // enregistré : l'arbre a bien grandi, on peut aller le voir
    } catch (erreur) {
      console.warn('ROOTS : le quiz réussi n’a pas pu être enregistré.', erreur);
    }
  }).observe(quiz, { childList: true, subtree: true });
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
