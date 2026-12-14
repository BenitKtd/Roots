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

// Menu : marquer le lien de la page où l'on se trouve
document.querySelectorAll('header .wp-block-navigation-item__content').forEach((lien) => {
  const page = window.location.pathname.replace(/\/$/, '') || '/';
  const cible = new URL(lien.href).pathname.replace(/\/$/, '') || '/';
  if (page === cible) {
    lien.setAttribute('aria-current', 'page');
  }
});

/* ===== Onglets de la pop-up (Connexion / Inscription) ===== */
document.querySelectorAll('.roots-popup').forEach((popup) => {
  const panneaux = popup.querySelectorAll('.roots-popup__panneau');
  if (!panneaux.length) return;

  // Affiche le panneau demandé, cache les autres, et marque l'onglet actif
  function afficher(id) {
    panneaux.forEach((p) => { p.hidden = p.id !== id; });
    popup.querySelectorAll('.roots-popup__onglets a').forEach((a) => {
      a.setAttribute('aria-current', a.getAttribute('href') === '#' + id ? 'true' : 'false');
    });
  }

  // Clic sur un onglet, ou sur « Créer un compte »
  popup.querySelectorAll('a[href^="#onglet-"]').forEach((lien) => {
    lien.addEventListener('click', (e) => {
      e.preventDefault();
      afficher(lien.getAttribute('href').slice(1));
    });
  });

  // Le bouton Connexion du header rouvre toujours sur le premier onglet
  document.querySelectorAll(`a[href="#${popup.id}"]`).forEach((a) => {
    a.addEventListener('click', () => afficher(panneaux[0].id));
  });

  afficher(panneaux[0].id); // au chargement : Connexion
});

/* ===== Après une erreur d'inscription : rouvrir la pop-up sur « Inscription » ===== */
const formInscription = document.querySelector('#wppb-register-user');
if (formInscription && formInscription.querySelector('.wppb-error, .wppb-field-error, .wppb-form-error')) {
  const popup = formInscription.closest('.roots-popup');
  popup.classList.add('is-open');                                    // ouvre la pop-up
  popup.querySelector('a[href="#onglet-inscription"]')?.click();     // et passe sur l'onglet Inscription
}
