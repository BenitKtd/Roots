/* ===== Enregistrer un quiz réussi (membre connecté seulement) =====
   quiz.js envoie l'évènement « roots:quiz-fini » à la fin d'un quiz.
   Si c'est réussi, on l'envoie à WordPress (inc/profil.php), qui le garde dans le profil du membre. */
document.addEventListener('roots:quiz-fini', async (e) => {
  const { foret, reussi } = e.detail;
  if (!reussi || !foret || !window.rootsReussite) return;

  try {
    await fetch(window.rootsReussite.url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': window.rootsReussite.nonce,
      },
      body: JSON.stringify({ foret }),
    });
  } catch (erreur) {
    // Pas de connexion : le quiz reste affiché normalement, seul l'enregistrement est perdu
    console.warn('ROOTS : le quiz réussi n’a pas pu être enregistré.', erreur);
  }
});
