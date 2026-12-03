// Captures d'écran du site LOCAL (données fictives) avec Edge sans fenêtre, piloté par le protocole DevTools.
// Usage : node captures.js  (site sur http://localhost:8001, Mailpit sur http://localhost:8025)
const { spawn } = require('child_process');
const fs = require('fs');
const path = require('path');

const SITE = 'http://localhost:8001';
const EDGE = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const PORT = 9333;
const DOSSIER = path.join(__dirname, 'captures');
fs.mkdirSync(DOSSIER, { recursive: true });

const attendre = (ms) => new Promise((r) => setTimeout(r, ms));

async function main() {
  const profil = path.join(__dirname, 'profil-edge');
  const edge = spawn(EDGE, ['--headless=new', `--remote-debugging-port=${PORT}`, `--user-data-dir=${profil}`,
    '--window-size=1280,820', '--hide-scrollbars', '--no-first-run', '--lang=fr-CH', 'about:blank'], { stdio: 'ignore' });

  let version;
  for (let i = 0; i < 40 && !version; i++) {
    try { version = await (await fetch(`http://127.0.0.1:${PORT}/json/version`)).json(); } catch { await attendre(250); }
  }
  const pages = await (await fetch(`http://127.0.0.1:${PORT}/json/list`)).json();
  const ws = new WebSocket(pages.find((p) => p.type === 'page').webSocketDebuggerUrl);
  await new Promise((r) => ws.addEventListener('open', r));

  let id = 0;
  const attentes = new Map();
  const evenements = [];
  ws.addEventListener('message', (e) => {
    const m = JSON.parse(e.data);
    if (m.id && attentes.has(m.id)) { attentes.get(m.id)(m); attentes.delete(m.id); } else if (m.method) evenements.push(m.method);
  });
  const cdp = (method, params = {}) => new Promise((r) => { const n = ++id; attentes.set(n, r); ws.send(JSON.stringify({ id: n, method, params })); });
  const js = async (expression) => (await cdp('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true })).result?.result?.value;

  await cdp('Page.enable');
  await cdp('Emulation.setDeviceMetricsOverride', { width: 1280, height: 820, deviceScaleFactor: 1, mobile: false });

  async function aller(url) {
    evenements.length = 0;
    await cdp('Page.navigate', { url: SITE + url });
    for (let i = 0; i < 60 && !evenements.includes('Page.loadEventFired'); i++) await attendre(100);
    await attendre(1200); // Livewire / Alpine
  }
  async function capturer(nom, avant) {
    if (avant) { await js(avant); await attendre(700); }
    const { result } = await cdp('Page.captureScreenshot', { format: 'png' });
    fs.writeFileSync(path.join(DOSSIER, nom + '.png'), Buffer.from(result.data, 'base64'));
    console.log('capture', nom, '—', await js('document.title'));
  }
  const remplir = (selecteur, valeur) => `(() => { const c = document.querySelector('${selecteur}'); c.value = ${JSON.stringify(valeur)}; c.dispatchEvent(new Event('input', { bubbles: true })); c.dispatchEvent(new Event('change', { bubbles: true })); })()`;
  const defiler = (texte, balise = 'h2') => `(() => { const t = [...document.querySelectorAll('${balise}')].find((e) => e.textContent.includes(${JSON.stringify(texte)})); if (t) { t.scrollIntoView({ block: 'start' }); window.scrollBy(0, -20); } })()`;

  // Connexion (avant de se connecter).
  await aller('/connexion');
  if (process.argv.length <= 2) await capturer('connexion');

  // Se connecter : login, mot de passe, puis code lu dans Mailpit.
  await js(remplir('#champ-login', 'webmaster'));
  await js(remplir('#champ-password', 'password'));
  await attendre(300);
  evenements.length = 0;
  await js(`document.querySelector('form button[type=submit]').click()`);
  await attendre(2500);
  const liste = await (await fetch('http://localhost:8025/api/v1/messages?limit=1')).json();
  const message = await (await fetch(`http://localhost:8025/api/v1/message/${liste.messages[0].ID}`)).json();
  const code = (message.Text.match(/\b\d{6}\b/) || [])[0];
  console.log('code reçu', code ? 'oui' : 'non');
  await js(remplir('#champ-code', code));
  await attendre(300);
  await js(`document.querySelector('form button[type=submit]').click()`);
  await attendre(2500);

  const captures = [
    ['profil', '/profil'],
    ['defraiements-liste', '/defraiements'],
    ['defraiements-fiche', '/defraiements/2'],
    ['defraiements-envoi', '/defraiements/2', defiler('Envoyer le décompte')],
    ['defraiements-controle', '/gestion/defraiements'],
    ['inscriptions-liste', '/gestion/inscriptions'],
    ['inscriptions-fiche', '/gestion/inscriptions/7'],
    ['plan-horaire', '/gestion/plan-horaire'],
    ['page-groupe', '/gestion/groupes/1/page'],
    ['resultats', '/gestion/resultats'],
    ['galerie', '/galerie'],
    ['membre-fiche', '/membres/2/modifier'],
    ['comite', '/gestion/comite'],
    ['groupes', '/gestion/cours'],
    ['salles', '/gestion/salles'],
    ['texte-modifier', '/', defiler('Modifier', 'button') + `; document.querySelectorAll('p, div').forEach((e) => { if (e.childElementCount === 0 || e.tagName === 'P') e.innerHTML = e.innerHTML.replace(/contacter [^<]*? sur/, 'contacter la présidence sur'); })`],
    ['annonces', '/gestion/annonces'],
    ['partenaires', '/gestion/partenaires'],
    ['ventes', '/gestion/ventes'],
  ];
  const seulement = process.argv.slice(2);
  for (const [nom, url, avant] of captures.filter(([n]) => seulement.length === 0 || seulement.includes(n))) {
    await aller(url);
    await capturer(nom, avant);
  }

  ws.close();
  edge.kill();
}

main().catch((e) => { console.error(e); process.exit(1); });
