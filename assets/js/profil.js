/* ===== Page profil : dessine l'arbre du bon stade =====
   [roots_arbre] (inc/profil.php) pose <div class="roots-arbre-profil" data-etape="0 à 6">.
   Ici on dessine l'arbre en SVG, puis on lance l'animation de pousse (une seule fois). */

// Nombres « au hasard » mais toujours les mêmes : les taches du feuillage restent à la même place d'un stade à l'autre
function hasard(graine) {
  return () => {
    graine = (graine + 0x6d2b79f5) | 0;
    let t = Math.imul(graine ^ (graine >>> 15), 1 | graine);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

// Une feuille attachée en (x, y), tournée vers la gauche (sens = -1) ou la droite (sens = 1)
function feuille(x, y, sens, longueur, largeur, couleur, i) {
  const p = (a, b) => `${(x + sens * a).toFixed(1)} ${(y + b).toFixed(1)}`;
  const L = longueur, W = largeur;
  return `<g class="rp-feuille ${sens < 0 ? 'g' : 'd'}" style="--i:${i}">
    <path d="M${p(0, 0)} C${p(L * 0.3, -W)} ${p(L * 0.8, -W * 1.15)} ${p(L, -W * 0.35)} C${p(L * 0.7, W * 0.5)} ${p(L * 0.3, W * 0.4)} ${p(0, 0)}Z" fill="${couleur}"/>
    <path d="M${p(2, 0)} Q${p(L * 0.5, -W * 0.35)} ${p(L * 0.92, -W * 0.35)}" stroke="#00000030" stroke-width="1.5" fill="none"/></g>`;
}

// La couronne plate, comme l'arbre de la page d'accueil
const COURONNE = 'M44 120 C26 106 48 88 76 92 C82 70 120 64 140 76 C150 50 196 42 214 58 C236 42 280 50 286 72 C312 64 350 76 342 96 C368 100 374 124 350 130 C332 142 296 136 280 132 C256 144 220 140 204 134 C180 144 140 142 124 134 C100 144 58 140 44 120Z';

// Stades 3 à 6 : le même arbre, de plus en plus grand (taille), épais (tronc) et fourni (taches)
const CROISSANCE = {
  3: { taille: 0.5, tronc: 0.38, taches: 12, branches: 3 },
  4: { taille: 0.68, tronc: 0.6, taches: 24, branches: 5 },
  5: { taille: 0.85, tronc: 0.82, taches: 36, branches: 5 },
  6: { taille: 1, tronc: 1, taches: 48, branches: 5, fruits: true },
};

let compteur = 0; // chaque arbre a ses propres identifiants de filtre

function dessinerArbre(n) {
  const id = compteur++;
  let svg = `<ellipse cx="200" cy="346" rx="${n < 3 ? 50 : 120}" ry="8" fill="#00000035"/>`;

  if (n === 0) {
    // Graine : un petit tas de terre et une graine
    svg += `<ellipse cx="200" cy="344" rx="40" ry="12" fill="var(--rp-brun)"/>
      <ellipse class="rp-feuille d" style="--i:0" cx="200" cy="334" rx="10" ry="7" fill="var(--rp-orange)"/>`;
  } else if (n === 1) {
    // Jeune pousse : une tige et deux feuilles
    svg += `<ellipse cx="200" cy="346" rx="44" ry="10" fill="var(--rp-brun)"/>
      <path class="rp-trace" pathLength="1" d="M200 344 C196 318 205 296 200 270" stroke="#6f7f3c" stroke-width="6" stroke-linecap="round" fill="none"/>
      ${feuille(200, 272, -1, 62, 22, 'var(--rp-olive)', 0)}${feuille(200, 272, 1, 66, 22, 'var(--rp-olive-clair)', 1)}`;
  } else if (n === 2) {
    // Pousse : une tige plus haute, plusieurs feuilles et un bourgeon
    svg += `<ellipse cx="200" cy="346" rx="48" ry="10" fill="var(--rp-brun)"/>
      <path class="rp-trace" pathLength="1" d="M200 344 C192 300 210 262 200 196" stroke="#6b6a35" stroke-width="8" stroke-linecap="round" fill="none"/>
      ${feuille(198, 306, -1, 58, 20, 'var(--rp-olive-fonce)', 0)}${feuille(203, 272, 1, 62, 21, 'var(--rp-olive)', 1)}
      ${feuille(202, 238, -1, 54, 19, 'var(--rp-olive)', 2)}${feuille(201, 214, 1, 46, 16, 'var(--rp-olive-clair)', 3)}
      ${feuille(200, 198, -1, 34, 13, 'var(--rp-olive-clair)', 4)}
      <circle class="rp-feuille d" style="--i:5" cx="201" cy="194" r="6" fill="var(--rp-rouille)"/>`;
  } else {
    const g = CROISSANCE[n];
    const X = (d) => (200 + d * g.tronc).toFixed(1); // largeur du tronc selon le stade
    const tronc = `M${X(-34)} 344 C${X(-30)} 294 ${X(-44)} 234 ${X(-30)} 182 C${X(-24)} 160 ${X(-26)} 150 ${X(-20)} 136 L${X(20)} 136 C${X(26)} 150 ${X(24)} 160 ${X(30)} 182 C${X(44)} 234 ${X(30)} 294 ${X(34)} 344 Z`;

    const branches = [
      ['M188 150 C174 128 150 120 116 118', 10], ['M200 146 C198 120 200 104 196 84', 9], ['M212 150 C232 126 258 120 290 116', 10],
      ['M184 156 C164 144 136 140 96 130', 6], ['M216 156 C242 144 272 140 310 130', 6],
    ].slice(0, g.branches).map(([d, epaisseur], i) =>
      `<path class="rp-trace" pathLength="1" style="--i:${i + 3}" d="${d}" stroke="var(--rp-ecorce)" stroke-width="${Math.max(3, epaisseur * g.tronc + 1).toFixed(1)}" stroke-linecap="round" fill="none"/>` +
      `<path class="rp-trace" pathLength="1" style="--i:${i + 4}" d="${d}" stroke="var(--rp-branche)" stroke-width="${Math.max(1.5, epaisseur * g.tronc * 0.35).toFixed(1)}" stroke-linecap="round" fill="none" transform="translate(0 -2)"/>`
    ).join('');

    // Les taches du feuillage (camouflage olive, rouille, brun, crème)
    const r = hasard(11);
    const couleurs = [['var(--rp-olive-fonce)', 40], ['var(--rp-rouille)', 22], ['var(--rp-brun)', 16], ['var(--rp-olive-clair)', 12], ['var(--rp-creme)', 10]];
    let taches = '';
    for (let i = 0; i < 48; i++) {
      let tirage = r() * 100, c = couleurs[0][0];
      for (const [couleur, poids] of couleurs) { if ((tirage -= poids) < 0) { c = couleur; break; } }
      const petite = c === 'var(--rp-creme)';
      const cx = 40 + r() * 320, cy = 44 + r() * 100, rx = petite ? 3 + r() * 5 : 7 + r() * 17, ry = rx * (0.5 + r() * 0.5), angle = (r() * 180) | 0;
      if (i < g.taches) {
        taches += `<g class="rp-tache" style="--i:${i}"><ellipse cx="${cx.toFixed(1)}" cy="${cy.toFixed(1)}" rx="${rx.toFixed(1)}" ry="${ry.toFixed(1)}" transform="rotate(${angle} ${cx.toFixed(1)} ${cy.toFixed(1)})" fill="${c}"/></g>`;
      }
    }

    // Stade 6 : les fruits
    const fruits = g.fruits
      ? [[86, 108], [132, 90], [176, 70], [222, 64], [262, 86], [300, 104], [330, 116], [154, 118], [244, 112], [200, 96]]
        .map(([x, y], i) => `<g class="rp-fruit" style="--i:${i}"><circle cx="${x}" cy="${y}" r="6" fill="var(--rp-orange)" stroke="var(--rp-brun)" stroke-width="1.5"/><circle cx="${x - 2}" cy="${y - 2}" r="1.8" fill="var(--rp-creme)"/></g>`).join('')
      : '';

    svg += `<g transform="translate(200 344) scale(${g.taille}) translate(-200 -344)">
      <defs>
        <filter id="rp-bord-${id}" x="-10%" y="-20%" width="120%" height="140%"><feTurbulence type="fractalNoise" baseFrequency=".045" numOctaves="3" seed="13"/><feDisplacementMap in="SourceGraphic" scale="12" xChannelSelector="R" yChannelSelector="G"/></filter>
        <clipPath id="rp-forme-${id}"><path d="${COURONNE}"/></clipPath>
      </defs>
      <path class="rp-tronc" d="${tronc}" fill="var(--rp-ecorce)"/>
      <path class="rp-tronc" d="M${X(-14)} 344 C${X(-12)} 290 ${X(-20)} 230 ${X(-10)} 150 L${X(-2)} 150 C${X(-8)} 230 ${X(-2)} 290 ${X(-2)} 344Z" fill="var(--rp-branche)" opacity=".55"/>
      ${branches}
      <g class="rp-couronne" filter="url(#rp-bord-${id})"><g clip-path="url(#rp-forme-${id})"><path d="${COURONNE}" fill="var(--rp-olive)"/>${taches}</g></g>
      ${fruits}
    </g>`;
  }
  return `<svg viewBox="0 0 400 360" aria-hidden="true" focusable="false">${svg}</svg>`;
}

document.querySelectorAll('.roots-arbre-profil').forEach((boite) => {
  const n = Math.max(0, Math.min(6, parseInt(boite.dataset.etape, 10) || 0));
  boite.insertAdjacentHTML('beforeend', dessinerArbre(n));
});

// L'animation démarre une fois l'arbre dessiné (la classe est sur <body> pour la coche des biomes aussi)
requestAnimationFrame(() => document.body.classList.add('roots-profil-anime'));
