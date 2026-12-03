// Générateur PDF des guides de la FSG Echallens : page HTML imprimée par Edge sans fenêtre (protocole DevTools).
// Chaque guide est une liste de blocs : { h1 }, { h2 }, { p }, { etapes: [...] }, { puces: [...] }, { astuce },
// { attention }, { capture, legende }, { tableau: [[...]] }.
const { spawn } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');

const EDGE = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const PORT = 9334;
const attendre = (ms) => new Promise((r) => setTimeout(r, ms));

const echapper = (t) => String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
// Texte avec **gras** simple.
const texte = (t) => echapper(t).replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');

function html({ titre, sousTitre, public: lecteurs, blocs, dossierCaptures }) {
  const sommaire = [];
  let corps = '';
  let n = 0;

  for (const b of blocs) {
    if (b.h1) {
      const id = 'c' + (++n);
      sommaire.push(`<li><a href="#${id}">${texte(b.h1)}</a></li>`);
      corps += `<h1 id="${id}"${b.nouvellePage ? ' class="nouvelle-page"' : ''}>${texte(b.h1)}</h1>`;
    } else if (b.h2) corps += `<h2>${texte(b.h2)}</h2>`;
    else if (b.p) corps += `<p>${texte(b.p)}</p>`;
    else if (b.etapes) corps += `<ol>${b.etapes.map((e) => `<li>${texte(e)}</li>`).join('')}</ol>`;
    else if (b.puces) corps += `<ul>${b.puces.map((e) => `<li>${texte(e)}</li>`).join('')}</ul>`;
    else if (b.astuce) corps += `<div class="encadre astuce"><strong>Astuce :</strong> ${texte(b.astuce)}</div>`;
    else if (b.attention) corps += `<div class="encadre attention"><strong>Attention :</strong> ${texte(b.attention)}</div>`;
    else if (b.capture) {
      const fichier = path.join(dossierCaptures, b.capture + '.png');
      corps += fs.existsSync(fichier)
        ? `<figure><img src="data:image/png;base64,${fs.readFileSync(fichier).toString('base64')}" alt="${echapper(b.legende)}"><figcaption>${echapper(b.legende)}</figcaption></figure>`
        : `<p class="manque">[ Capture d’écran à ajouter : ${echapper(b.legende)} ]</p>`;
    } else if (b.tableau) {
      const [entete, ...lignes] = b.tableau;
      corps += `<table><thead><tr>${entete.map((c) => `<th>${texte(c)}</th>`).join('')}</tr></thead><tbody>${
        lignes.map((l) => `<tr>${l.map((c) => `<td>${texte(c)}</td>`).join('')}</tr>`).join('')}</tbody></table>`;
    }
  }

  return `<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>${echapper(titre)}</title><style>
    @page { size: A4; margin: 18mm 18mm 20mm; }
    body { font-family: Arial, sans-serif; font-size: 10.5pt; line-height: 1.45; color: #222; margin: 0; }
    .couverture { height: 245mm; display: flex; flex-direction: column; justify-content: center; break-after: page; }
    .club { color: #5d9733; font-weight: bold; font-size: 15pt; margin-bottom: 8mm; }
    .couverture h1 { font-size: 30pt; color: #222; margin: 0 0 4mm; border: 0; }
    .sous-titre { font-size: 14pt; color: #444; margin-bottom: 14mm; }
    .sommaire { break-after: page; }
    .sommaire ol { font-size: 12pt; line-height: 2; }
    .sommaire a { color: #222; text-decoration: none; }
    h1 { color: #5d9733; font-size: 17pt; margin: 9mm 0 3mm; break-after: avoid; }
    h1.nouvelle-page { break-before: page; }
    h2 { font-size: 13pt; color: #333; margin: 6mm 0 2mm; break-after: avoid; }
    p { margin: 0 0 2.5mm; }
    ol, ul { margin: 0 0 3mm; padding-left: 8mm; }
    li { margin-bottom: 1.2mm; }
    .encadre { margin: 3mm 0 4mm; padding: 2.5mm 4mm; border-left: 3px solid; break-inside: avoid; }
    .astuce { background: #eef5e8; border-color: #5d9733; } .astuce strong:first-child { color: #5d9733; }
    .attention { background: #fdf0e6; border-color: #c0392b; } .attention strong:first-child { color: #c0392b; }
    figure { margin: 4mm 0 5mm; text-align: center; break-inside: avoid; }
    figure img { max-width: 100%; max-height: 120mm; border: 1px solid #ccc; }
    figcaption { font-style: italic; font-size: 9pt; color: #666; margin-top: 1.5mm; }
    table { width: 100%; border-collapse: collapse; margin: 2mm 0 4mm; font-size: 9.5pt; }
    th, td { border: 1px solid #bbb; padding: 1.5mm 2.5mm; text-align: left; vertical-align: top; }
    th { background: #e8f1df; } tr { break-inside: avoid; }
    td:first-child { width: 30%; }
    .manque { background: #eee; color: #888; font-style: italic; text-align: center; padding: 3mm; }
  </style></head><body>
    <section class="couverture">
      <div class="club">FSG Echallens</div>
      <h1>${echapper(titre)}</h1>
      <div class="sous-titre">${echapper(sousTitre)}</div>
      <p><strong>Pour qui :</strong> ${echapper(lecteurs)}</p>
      <p><strong>Version :</strong> ${new Date().toLocaleDateString('fr-CH', { month: 'long', year: 'numeric' })}</p>
    </section>
    <section class="sommaire"><h1>Sommaire</h1><ol>${sommaire.join('')}</ol></section>
    ${corps}
  </body></html>`;
}

let edge;
let cdp;

async function demarrer() {
  const profil = fs.mkdtempSync(path.join(os.tmpdir(), 'guides-edge-'));
  edge = spawn(EDGE, ['--headless=new', `--remote-debugging-port=${PORT}`, `--user-data-dir=${profil}`, '--no-first-run', 'about:blank'], { stdio: 'ignore' });
  let pret = false;
  for (let i = 0; i < 40 && !pret; i++) {
    try { await (await fetch(`http://127.0.0.1:${PORT}/json/version`)).json(); pret = true; } catch { await attendre(250); }
  }
  const pages = await (await fetch(`http://127.0.0.1:${PORT}/json/list`)).json();
  const ws = new WebSocket(pages.find((p) => p.type === 'page').webSocketDebuggerUrl);
  await new Promise((r) => ws.addEventListener('open', r));
  let id = 0;
  const attentes = new Map();
  ws.addEventListener('message', (e) => {
    const m = JSON.parse(e.data);
    if (m.id && attentes.has(m.id)) { attentes.get(m.id)(m); attentes.delete(m.id); }
  });
  cdp = (method, params = {}) => new Promise((r) => { const n = ++id; attentes.set(n, r); ws.send(JSON.stringify({ id: n, method, params })); });
  await cdp('Page.enable');
}

async function construire(guide) {
  if (!cdp) await demarrer();
  const fichierHtml = path.join(os.tmpdir(), 'guide-fsg.html');
  fs.writeFileSync(fichierHtml, html(guide));
  await cdp('Page.navigate', { url: 'file:///' + fichierHtml.replace(/\\/g, '/') });
  await attendre(1500);
  const pied = `<div style="width:100%;text-align:center;font-family:Arial;font-size:8px;color:#888">FSG Echallens – ${echapper(guide.titre)} – page <span class="pageNumber"></span> / <span class="totalPages"></span></div>`;
  const { result } = await cdp('Page.printToPDF', {
    printBackground: true, preferCSSPageSize: true, displayHeaderFooter: true,
    headerTemplate: '<div></div>', footerTemplate: pied, generateDocumentOutline: true, generateTaggedPDF: true,
  });
  fs.writeFileSync(guide.fichier, Buffer.from(result.data, 'base64'));
}

function arreter() {
  if (edge) edge.kill();
}

module.exports = { construire, arreter };
