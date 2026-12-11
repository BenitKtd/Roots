// Pour chaque pop-up de la page…
document.querySelectorAll('.roots-popup').forEach((popup) => {
  const ouvrir = () => {
    popup.classList.add('is-open');
    popup.querySelector('input')?.focus();
  };
  const fermer = () => popup.classList.remove('is-open');

  // … les liens vers son ancre l'ouvrent (ex. #connexion, #partage)
  document.querySelectorAll(`a[href="#${popup.id}"]`).forEach((lien) => {
    lien.addEventListener('click', (e) => {
      e.preventDefault();
      ouvrir();
    });
  });

  // … un clic sur le fond ou sur "Fermer" la ferme
  popup.addEventListener('click', (e) => {
    if (e.target === popup || e.target.closest('.roots-popup__fermer')) {
      e.preventDefault();
      fermer();
    }
  });
});

// La touche Échap ferme la pop-up ouverte, quelle qu'elle soit
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    document.querySelectorAll('.roots-popup.is-open')
      .forEach((popup) => popup.classList.remove('is-open'));
  }
});