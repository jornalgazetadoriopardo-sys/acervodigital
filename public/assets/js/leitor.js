// Leitor de edições: mostra as páginas do PDF em rolagem contínua
// e conta quantos segundos o leitor passa em cada página.
import * as pdfjs from '../vendor/pdfjs/pdf.min.js';

pdfjs.GlobalWorkerOptions.workerSrc = new URL('../vendor/pdfjs/pdf.worker.min.js', import.meta.url).href;

const cfg = JSON.parse(document.getElementById('dados-leitor').textContent);
const rolo = document.getElementById('rolo');
const caixa = document.getElementById('paginas');
const estado = document.getElementById('estado');
const seletor = document.getElementById('ir-pagina');
const toast = document.getElementById('toast');

const ZOOMS = [1, 1.5, 2, 3];
let zoom = 0;
let pdf = null;
let paginaAtual = 1;
const folhas = []; // { el, canvas, pronta, tarefa }

// ---------- Contagem de tempo ----------

const INATIVO_APOS = 90000; // sem tocar na tela por 90 s, o relógio para
const acumulado = new Map();
let ultimaAtividade = Date.now();

['scroll', 'touchstart', 'pointerdown', 'pointermove', 'keydown', 'wheel'].forEach((tipo) => {
  window.addEventListener(tipo, () => { ultimaAtividade = Date.now(); }, { passive: true, capture: true });
});

setInterval(() => {
  if (!pdf || document.visibilityState !== 'visible') return;
  if (Date.now() - ultimaAtividade > INATIVO_APOS) return;
  acumulado.set(paginaAtual, (acumulado.get(paginaAtual) || 0) + 1);
}, 1000);

function enviarTempo() {
  if (!acumulado.size) return;
  const corpo = JSON.stringify({ s: cfg.sessao, k: cfg.chave, p: [...acumulado.entries()] });
  acumulado.clear();
  if (!navigator.sendBeacon || !navigator.sendBeacon(cfg.api, corpo)) {
    fetch(cfg.api, { method: 'POST', body: corpo, keepalive: true }).catch(() => {});
  }
}

setInterval(enviarTempo, 15000);
document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') enviarTempo(); });
window.addEventListener('pagehide', enviarTempo);

// ---------- Páginas ----------

async function desenhar(n) {
  const folha = folhas[n - 1];
  if (!folha || folha.pronta || folha.tarefa) return;
  const zoomNoInicio = zoom;
  try {
    const pagina = await pdf.getPage(n);
    const base = pagina.getViewport({ scale: 1 });
    folha.el.style.aspectRatio = `${base.width} / ${base.height}`;
    const largura = folha.el.clientWidth;
    let escala = (largura / base.width) * Math.min(window.devicePixelRatio || 1, 2);
    // Celulares têm limite de tamanho de canvas; 12 megapixels é seguro.
    const pixels = base.width * escala * base.height * escala;
    if (pixels > 12e6) escala *= Math.sqrt(12e6 / pixels);
    const vp = pagina.getViewport({ scale: escala });
    const canvas = folha.canvas;
    canvas.width = Math.floor(vp.width);
    canvas.height = Math.floor(vp.height);
    folha.tarefa = pagina.render({ canvasContext: canvas.getContext('2d'), viewport: vp });
    await folha.tarefa.promise;
    folha.pronta = zoomNoInicio === zoom;
    folha.el.classList.add('folha--pronta');
  } catch (erro) {
    if (erro?.name !== 'RenderingCancelledException') console.error(erro);
  } finally {
    folha.tarefa = null;
    if (zoomNoInicio !== zoom && folha.perto) desenhar(n);
  }
}

function liberar(n) {
  const folha = folhas[n - 1];
  if (!folha.pronta) return;
  folha.canvas.width = 0;
  folha.canvas.height = 0;
  folha.pronta = false;
  folha.el.classList.remove('folha--pronta');
}

const perto = new IntersectionObserver((entradas) => {
  for (const e of entradas) {
    const n = Number(e.target.dataset.n);
    folhas[n - 1].perto = e.isIntersecting;
    if (e.isIntersecting) desenhar(n);
  }
}, { rootMargin: '150% 0px' });

// Páginas muito distantes devolvem a memória (importante em celulares).
const longe = new IntersectionObserver((entradas) => {
  for (const e of entradas) {
    if (!e.isIntersecting) liberar(Number(e.target.dataset.n));
  }
}, { rootMargin: '500% 0px' });

function descobrirPaginaAtual() {
  const meio = window.innerHeight / 2;
  let melhor = paginaAtual;
  let menor = Infinity;
  for (let i = 0; i < folhas.length; i++) {
    const r = folhas[i].el.getBoundingClientRect();
    if (r.bottom < 0 || r.top > window.innerHeight) continue;
    const distancia = r.top <= meio && r.bottom >= meio ? 0 : Math.min(Math.abs(r.top - meio), Math.abs(r.bottom - meio));
    if (distancia < menor) { menor = distancia; melhor = i + 1; }
  }
  if (melhor !== paginaAtual) {
    paginaAtual = melhor;
    seletor.value = String(melhor);
  }
}

let quadro = 0;
window.addEventListener('scroll', () => {
  if (quadro) return;
  quadro = requestAnimationFrame(() => { quadro = 0; descobrirPaginaAtual(); });
}, { passive: true });

function irPara(n, suave = false) {
  const folha = folhas[n - 1];
  if (!folha) return;
  const barra = document.querySelector('.leitor__barra').offsetHeight;
  const y = folha.el.getBoundingClientRect().top + window.scrollY - barra - 8;
  window.scrollTo({ top: y, behavior: suave ? 'smooth' : 'auto' });
}

seletor.addEventListener('change', () => irPara(Number(seletor.value)));

// ---------- Zoom ----------

function aplicarZoom(novo) {
  const alvo = paginaAtual;
  zoom = Math.max(0, Math.min(ZOOMS.length - 1, novo));
  caixa.style.setProperty('--zoom', ZOOMS[zoom]);
  rolo.classList.toggle('leitor__rolo--zoom', zoom > 0);
  document.getElementById('zoom-menos').disabled = zoom === 0;
  document.getElementById('zoom-mais').disabled = zoom === ZOOMS.length - 1;
  for (const folha of folhas) {
    folha.pronta = false;
    if (folha.tarefa) folha.tarefa.cancel();
  }
  requestAnimationFrame(() => {
    irPara(alvo);
    if (zoom > 0) rolo.scrollLeft = (rolo.scrollWidth - rolo.clientWidth) / 2;
    folhas.forEach((f, i) => { if (f.perto) desenhar(i + 1); });
  });
}

document.getElementById('zoom-mais').addEventListener('click', () => aplicarZoom(zoom + 1));
document.getElementById('zoom-menos').addEventListener('click', () => aplicarZoom(zoom - 1));

// ---------- Compartilhar ----------

function avisar(texto) {
  toast.textContent = texto;
  toast.hidden = false;
  clearTimeout(avisar.t);
  avisar.t = setTimeout(() => { toast.hidden = true; }, 3000);
}

document.getElementById('compartilhar').addEventListener('click', async () => {
  if (navigator.share) {
    try { await navigator.share({ title: cfg.titulo, url: cfg.compartilhar }); } catch { /* o leitor desistiu */ }
    return;
  }
  try {
    await navigator.clipboard.writeText(cfg.compartilhar);
    avisar('Link copiado');
  } catch {
    window.prompt('Copie o link da edição:', cfg.compartilhar);
  }
});

// ---------- Abertura ----------

async function abrir() {
  try {
    pdf = await pdfjs.getDocument({
      url: cfg.pdf,
      withCredentials: true,
      rangeChunkSize: 262144,
      disableAutoFetch: true,
      disableStream: true,
      standardFontDataUrl: cfg.fontes,
    }).promise;
  } catch (erro) {
    console.error(erro);
    estado.textContent = 'Não foi possível abrir a edição. Confira sua conexão e recarregue a página.';
    estado.classList.add('leitor__estado--erro');
    return;
  }

  const primeira = await pdf.getPage(1);
  const base = primeira.getViewport({ scale: 1 });
  const partes = document.createDocumentFragment();
  seletor.innerHTML = '';
  for (let n = 1; n <= pdf.numPages; n++) {
    const el = document.createElement('section');
    el.className = 'folha';
    el.dataset.n = n;
    el.setAttribute('aria-label', `Página ${n}`);
    el.style.aspectRatio = `${base.width} / ${base.height}`;
    const canvas = document.createElement('canvas');
    el.append(canvas);
    partes.append(el);
    folhas.push({ el, canvas, pronta: false, tarefa: null, perto: false });
    seletor.add(new Option(String(n), String(n)));
  }
  caixa.append(partes);
  estado.hidden = true;
  seletor.disabled = false;

  const inicial = Math.min(Math.max(1, cfg.paginaInicial), pdf.numPages);
  if (inicial > 1) {
    irPara(inicial);
    paginaAtual = inicial;
    seletor.value = String(inicial);
  } else {
    document.getElementById('aviso-busca')?.remove();
  }
  folhas.forEach((f) => { perto.observe(f.el); longe.observe(f.el); });
}

abrir();
