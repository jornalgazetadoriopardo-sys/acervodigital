// Leitor de edições: mostra as páginas do PDF em rolagem contínua
// e conta quantos segundos o leitor passa em cada página.
import * as pdfjs from '../vendor/pdfjs/pdf.min.js';
import { blocosDaPagina, blocoNoPonto, frases } from './texto.js';
import { qrDaPagina } from './qr.js';

pdfjs.GlobalWorkerOptions.workerSrc = new URL('../vendor/pdfjs/pdf.worker.min.js', import.meta.url).href;

const cfg = JSON.parse(document.getElementById('dados-leitor').textContent);
const rolo = document.getElementById('rolo');
const caixa = document.getElementById('paginas');
const estado = document.getElementById('estado');
const seletor = document.getElementById('ir-pagina');
const toast = document.getElementById('toast');

const ZOOMS = [1, 1.5, 2, 3];
const ZOOM_MAXIMO = 5;
let zoom = 1;
let pdf = null;
let paginaAtual = 1;
const folhas = []; // { el, canvas, pronta, tarefa, perto, blocos }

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
    procurarQr(n);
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
    mostrarPagina();
  }
}

// ---------- Passar e voltar a página ----------

const passador = document.getElementById('passador');
const botaoAnterior = document.getElementById('pagina-anterior');
const botaoSeguinte = document.getElementById('pagina-seguinte');

function mostrarPagina() {
  if (!pdf) return;
  document.getElementById('passador-texto').textContent = `Página ${paginaAtual} de ${pdf.numPages}`;
  botaoAnterior.disabled = paginaAtual <= 1;
  botaoSeguinte.disabled = paginaAtual >= pdf.numPages;
}

function passar(delta) {
  const alvo = Math.min(Math.max(1, paginaAtual + delta), pdf.numPages);
  if (alvo === paginaAtual && delta > 0) return;
  // Voltar no meio de uma página leva primeiro ao começo dela.
  const topo = folhas[paginaAtual - 1].el.getBoundingClientRect().top;
  const barra = document.querySelector('.leitor__barra').offsetHeight;
  irPara(delta < 0 && topo < barra - 40 ? paginaAtual : alvo, true);
}

botaoAnterior.addEventListener('click', () => passar(-1));
botaoSeguinte.addEventListener('click', () => passar(1));
// No computador: setas para os lados e PageUp/PageDown passam a página.
window.addEventListener('keydown', (ev) => {
  if (!pdf || ev.altKey || ev.ctrlKey || ev.metaKey || /^(SELECT|INPUT|TEXTAREA)$/.test(ev.target.tagName) || document.getElementById('dicas').open) return;
  if (ev.key === 'ArrowRight' || ev.key === 'PageDown') { ev.preventDefault(); passar(1); }
  if (ev.key === 'ArrowLeft' || ev.key === 'PageUp') { ev.preventDefault(); passar(-1); }
});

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

/**
 * Muda o zoom mantendo um ponto da página no lugar.
 * ancora: { n, fx, fy, telaX, telaY } — o ponto (fração da página n) e onde ele deve ficar na tela.
 */
function aplicarZoom(novo, ancora = null) {
  if (!ancora) {
    // Sem ponto definido: mantém o que está no meio da tela.
    const r = folhas[paginaAtual - 1].el.getBoundingClientRect();
    const telaX = window.innerWidth / 2;
    const telaY = window.innerHeight / 2;
    ancora = { n: paginaAtual, fx: (telaX - r.left) / r.width, fy: (telaY - r.top) / r.height, telaX, telaY };
  }
  zoom = Math.max(1, Math.min(ZOOM_MAXIMO, novo));
  caixa.style.setProperty('--zoom', zoom);
  rolo.classList.toggle('leitor__rolo--zoom', zoom > 1);
  document.getElementById('zoom-menos').disabled = zoom <= 1;
  document.getElementById('zoom-mais').disabled = zoom >= ZOOMS[ZOOMS.length - 1];
  for (const folha of folhas) {
    folha.pronta = false;
    if (folha.tarefa) folha.tarefa.cancel();
  }
  const r = folhas[ancora.n - 1].el.getBoundingClientRect();
  rolo.scrollLeft += r.left + ancora.fx * r.width - ancora.telaX;
  window.scrollBy(0, r.top + ancora.fy * r.height - ancora.telaY);
  folhas.forEach((f, i) => { if (f.perto) desenhar(i + 1); });
}

document.getElementById('zoom-mais').addEventListener('click', () => aplicarZoom(ZOOMS.find((z) => z > zoom + 0.01) ?? zoom));
document.getElementById('zoom-menos').addEventListener('click', () => aplicarZoom([...ZOOMS].reverse().find((z) => z < zoom - 0.01) ?? 1));

// ---------- Texto da página (para aproximar a coluna e para narrar) ----------

async function blocosDe(n) {
  const folha = folhas[n - 1];
  if (!folha.blocos) {
    folha.blocos = pdf.getPage(n).then(blocosDaPagina).catch((erro) => { console.error(erro); return []; });
  }
  return folha.blocos;
}

/** Converte um ponto da tela em página e fração dentro dela. */
function pontoNaPagina(el, x, y) {
  const folhaEl = el.closest?.('.folha');
  if (!folhaEl) return null;
  const r = folhaEl.getBoundingClientRect();
  return { n: Number(folhaEl.dataset.n), fx: (x - r.left) / r.width, fy: (y - r.top) / r.height };
}

// Toque duplo: aproxima a coluna tocada até ela ocupar a largura da tela. De novo: volta.
async function aproximar(ponto, x, y) {
  if (zoom > 1.01) {
    aplicarZoom(1, { ...ponto, telaX: x, telaY: y });
    return;
  }
  const bloco = blocoNoPonto(await blocosDe(ponto.n), ponto.fx, ponto.fy);
  const larguraPagina = folhas[ponto.n - 1].el.getBoundingClientRect().width;
  if (!bloco || bloco.x1 - bloco.x0 > 0.85) {
    // Foto, anúncio ou um título de lado a lado: aproxima o ponto tocado.
    aplicarZoom(2, { ...ponto, telaX: x, telaY: y });
    return;
  }
  const margem = 12;
  const largura = Math.min(window.innerWidth - margem * 2, 720); // largura confortável de leitura
  const novo = Math.max(1.2, Math.min(ZOOM_MAXIMO, largura / ((bloco.x1 - bloco.x0) * larguraPagina)));
  const ocupado = (bloco.x1 - bloco.x0) * larguraPagina * novo;
  aplicarZoom(novo, { n: ponto.n, fx: bloco.x0, fy: ponto.fy, telaX: (window.innerWidth - ocupado) / 2, telaY: y });
}

let toqueAnterior = null;
let toqueInicio = null;
caixa.addEventListener('pointerdown', (ev) => { toqueInicio = { x: ev.clientX, y: ev.clientY, t: Date.now() }; });
caixa.addEventListener('pointerup', (ev) => {
  if (!ev.isPrimary || ev.button > 0 || !toqueInicio) return;
  const parado = Math.hypot(ev.clientX - toqueInicio.x, ev.clientY - toqueInicio.y) < 12 && Date.now() - toqueInicio.t < 500;
  toqueInicio = null;
  if (!parado) { toqueAnterior = null; return; }
  const ponto = pontoNaPagina(ev.target, ev.clientX, ev.clientY);
  if (!ponto) return;
  const agora = Date.now();
  const duplo = toqueAnterior && agora - toqueAnterior.t < 350 && Math.hypot(ev.clientX - toqueAnterior.x, ev.clientY - toqueAnterior.y) < 40;
  if (duplo) {
    toqueAnterior = null;
    clearTimeout(toqueSimples);
    window.getSelection()?.removeAllRanges();
    aproximar(ponto, ev.clientX, ev.clientY);
    return;
  }
  toqueAnterior = { x: ev.clientX, y: ev.clientY, t: agora };
  // Com a narração ligada, um toque simples num texto passa a ler a partir dele.
  clearTimeout(toqueSimples);
  if (narrador.ligado) toqueSimples = setTimeout(() => narrarDoPonto(ponto), 360);
});
let toqueSimples = 0;

// ---------- QR codes: botão com o link em cima do código ----------

const filaQr = [];
let lendoQr = false;

function procurarQr(n) {
  const folha = folhas[n - 1];
  if (folha.qr) return;
  folha.qr = true;
  filaQr.push(n);
  if (!lendoQr) setTimeout(proximoQr, 400);
}

async function proximoQr() {
  const n = filaQr.shift();
  if (n === undefined) { lendoQr = false; return; }
  lendoQr = true;
  try {
    const codigos = await qrDaPagina(await pdf.getPage(n));
    for (const c of codigos) {
      const a = document.createElement('a');
      a.className = 'folha__qr';
      a.href = c.url;
      a.target = '_blank';
      a.rel = 'noopener noreferrer';
      const site = new URL(c.url).hostname.replace(/^www\./, '');
      a.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M14 5h5v5M19 5l-8 8M11 7H6v11h11v-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg><span></span>';
      a.querySelector('span').textContent = 'Abrir ' + site;
      a.setAttribute('aria-label', `Abrir o link do QR code: ${site} (abre em nova janela)`);
      a.style.top = `${c.y1 * 100}%`;
      a.style.left = '50%';
      folhas[n - 1].el.append(a);
      // Fica centrado no código, sem sair pela borda da página.
      const meio = a.offsetWidth / 2 + 4;
      a.style.left = `clamp(${meio}px, ${((c.x0 + c.x1) / 2) * 100}%, calc(100% - ${meio}px))`;
    }
  } catch (erro) {
    console.error(erro);
  }
  setTimeout(proximoQr, 150);
}

// ---------- Tela acesa enquanto o aparelho lê ou rola sozinho ----------

let telaAcesa = null;
async function manterTelaAcesa(sim) {
  try {
    if (sim && !telaAcesa && navigator.wakeLock) {
      telaAcesa = await navigator.wakeLock.request('screen');
      telaAcesa.addEventListener('release', () => { telaAcesa = null; });
    } else if (!sim && telaAcesa) {
      await telaAcesa.release();
    }
  } catch { /* o aparelho não deixou; segue normalmente */ }
}
document.addEventListener('visibilitychange', () => {
  if (document.visibilityState === 'visible' && (narrador.ligado || (rolagem.ligada && !rolagem.pausada))) manterTelaAcesa(true);
});

// ---------- Rolagem automática ----------

const painelRolagem = document.getElementById('rolagem');
const botaoRolar = document.getElementById('rolar');
const botaoRolagemPausa = document.getElementById('rolagem-pausa');
const textoRitmo = document.getElementById('rolagem-ritmo');
const PASSOS = [12, 20, 32, 48, 70, 100, 140]; // pixels por segundo
const rolagem = { ligada: false, pausada: false, passo: 2, resto: 0, antes: 0, segurando: false, quadro: 0 };

function quadroDaRolagem(agora) {
  if (!rolagem.ligada) return;
  rolagem.quadro = requestAnimationFrame(quadroDaRolagem);
  const dt = Math.min(agora - rolagem.antes, 100);
  rolagem.antes = agora;
  if (rolagem.pausada || rolagem.segurando || document.visibilityState !== 'visible') return;
  rolagem.resto += (PASSOS[rolagem.passo] * dt) / 1000;
  const inteiro = Math.floor(rolagem.resto);
  if (inteiro < 1) return;
  rolagem.resto -= inteiro;
  window.scrollBy({ top: inteiro, behavior: 'instant' });
  ultimaAtividade = Date.now(); // acompanhar a rolagem conta como leitura
  if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2) {
    pararRolagem();
    avisar('Fim da edição');
  }
}

function mostrarRitmo() {
  textoRitmo.textContent = `Velocidade ${rolagem.passo + 1}`;
  document.getElementById('rolagem-menos').disabled = rolagem.passo === 0;
  document.getElementById('rolagem-mais').disabled = rolagem.passo === PASSOS.length - 1;
}

function pausarRolagem(pausar) {
  rolagem.pausada = pausar;
  botaoRolagemPausa.textContent = pausar ? 'Continuar' : 'Pausar';
  manterTelaAcesa(!pausar);
}

function pararRolagem() {
  rolagem.ligada = false;
  cancelAnimationFrame(rolagem.quadro);
  painelRolagem.hidden = true;
  document.body.classList.remove('leitor--ouvindo');
  botaoRolar.setAttribute('aria-pressed', 'false');
  manterTelaAcesa(false);
}

function comecarRolagem() {
  if (narrador.ligado) pararNarracao();
  rolagem.ligada = true;
  rolagem.resto = 0;
  rolagem.antes = performance.now();
  try { rolagem.passo = Math.min(PASSOS.length - 1, Math.max(0, Number(localStorage.getItem('acervo_rolagem') ?? 2))); } catch { /* usa o padrão */ }
  pausarRolagem(false);
  mostrarRitmo();
  painelRolagem.hidden = false;
  document.body.classList.add('leitor--ouvindo');
  botaoRolar.setAttribute('aria-pressed', 'true');
  rolagem.quadro = requestAnimationFrame(quadroDaRolagem);
}

function mudarRitmo(delta) {
  rolagem.passo = Math.min(PASSOS.length - 1, Math.max(0, rolagem.passo + delta));
  try { localStorage.setItem('acervo_rolagem', String(rolagem.passo)); } catch { /* sem armazenamento */ }
  mostrarRitmo();
}

botaoRolar.addEventListener('click', () => { if (rolagem.ligada) pararRolagem(); else if (pdf) comecarRolagem(); });
botaoRolagemPausa.addEventListener('click', () => pausarRolagem(!rolagem.pausada));
document.getElementById('rolagem-parar').addEventListener('click', pararRolagem);
document.getElementById('rolagem-menos').addEventListener('click', () => mudarRitmo(-1));
document.getElementById('rolagem-mais').addEventListener('click', () => mudarRitmo(1));
// Enquanto o dedo está na página, a rolagem espera; ao soltar, continua.
caixa.addEventListener('pointerdown', () => { rolagem.segurando = true; });
['pointerup', 'pointercancel'].forEach((tipo) => window.addEventListener(tipo, () => { rolagem.segurando = false; }));
// Barra de espaço pausa e continua (no computador).
window.addEventListener('keydown', (ev) => {
  if (ev.code === 'Space' && rolagem.ligada && !/^(BUTTON|SELECT|INPUT|A)$/.test(ev.target.tagName)) {
    ev.preventDefault();
    pausarRolagem(!rolagem.pausada);
  }
});

// ---------- Narração (voz do próprio aparelho) ----------

const fala = window.speechSynthesis;
const painelVoz = document.getElementById('narrador');
const botaoOuvir = document.getElementById('ouvir');
const botaoPausa = document.getElementById('narrador-pausa');
const botaoRitmo = document.getElementById('narrador-ritmo');
const RITMOS = [1, 1.25, 1.5, 0.85];
const narrador = { ligado: false, pausado: false, n: 1, i: 0, fila: [], ritmo: 0, vez: 0, marca: null };

function vozEmPortugues() {
  const vozes = fala.getVoices().filter((v) => /^pt/i.test(v.lang));
  return vozes.find((v) => /^pt[-_]BR/i.test(v.lang) && v.localService) || vozes.find((v) => /^pt[-_]BR/i.test(v.lang)) || vozes[0] || null;
}

function marcar(n, bloco) {
  narrador.marca?.remove();
  narrador.marca = null;
  if (!bloco) return;
  const marca = document.createElement('div');
  marca.className = 'folha__lendo';
  marca.style.cssText = `left:${bloco.x0 * 100}%;top:${bloco.y0 * 100}%;width:${(bloco.x1 - bloco.x0) * 100}%;height:${(bloco.y1 - bloco.y0) * 100}%`;
  folhas[n - 1].el.append(marca);
  narrador.marca = marca;
  // Traz o trecho para a tela se ele estiver fora dela.
  const r = marca.getBoundingClientRect();
  const topo = document.querySelector('.leitor__barra').offsetHeight + 8;
  const base = window.innerHeight - painelVoz.offsetHeight - 8;
  if (r.top < topo || r.top > base - 60) window.scrollBy({ top: r.top - topo - 40, behavior: 'smooth' });
  if (r.left < 0 || r.right > window.innerWidth) rolo.scrollBy({ left: r.left - 12, behavior: 'smooth' });
}

/** Lê o bloco i da página n e segue adiante, passando para a página seguinte no fim. */
async function narrar(n, i) {
  const vez = ++narrador.vez;
  fala.cancel();
  while (n <= pdf.numPages) {
    const blocos = await blocosDe(n);
    if (vez !== narrador.vez) return;
    if (i < blocos.length) {
      narrador.n = n;
      narrador.i = i;
      narrador.fila = frases(blocos[i].texto);
      marcar(n, blocos[i]);
      falarProxima(vez);
      return;
    }
    n += 1;
    i = 0;
  }
  pararNarracao();
  avisar('Fim da edição');
}

function falarProxima(vez) {
  if (vez !== narrador.vez || !narrador.ligado) return;
  const texto = narrador.fila.shift();
  if (texto === undefined) { narrar(narrador.n, narrador.i + 1); return; }
  const u = new SpeechSynthesisUtterance(texto);
  const voz = vozEmPortugues();
  if (voz) u.voice = voz;
  u.lang = voz?.lang || 'pt-BR';
  u.rate = RITMOS[narrador.ritmo];
  u.onend = () => { ultimaAtividade = Date.now(); falarProxima(vez); };
  u.onerror = (ev) => {
    if (ev.error === 'interrupted' || ev.error === 'canceled') return;
    pararNarracao();
    avisar('Este aparelho não conseguiu narrar o texto');
  };
  narrador.atual = u; // sem esta referência, alguns navegadores descartam a fala antes do fim
  ultimaAtividade = Date.now();
  fala.speak(u);
}

async function narrarDoPonto(ponto) {
  const blocos = await blocosDe(ponto.n);
  const bloco = blocoNoPonto(blocos, ponto.fx, ponto.fy);
  if (!bloco) return;
  narrador.pausado = false;
  botaoPausa.textContent = 'Pausar';
  narrar(ponto.n, blocos.indexOf(bloco));
}

function pararNarracao() {
  narrador.vez += 1;
  narrador.ligado = false;
  narrador.pausado = false;
  fala?.cancel();
  marcar(0, null);
  painelVoz.hidden = true;
  document.body.classList.remove('leitor--ouvindo');
  botaoOuvir.setAttribute('aria-pressed', 'false');
  manterTelaAcesa(false);
}

async function comecarNarracao() {
  if (rolagem.ligada) pararRolagem();
  manterTelaAcesa(true);
  narrador.ligado = true;
  narrador.pausado = false;
  botaoPausa.textContent = 'Pausar';
  painelVoz.hidden = false;
  document.body.classList.add('leitor--ouvindo');
  botaoOuvir.setAttribute('aria-pressed', 'true');
  // Começa pelo primeiro trecho de texto que está aparecendo na tela.
  const n = paginaAtual;
  const blocos = await blocosDe(n);
  if (!blocos.length && n === pdf.numPages) {
    pararNarracao();
    avisar('Esta página não tem texto para narrar');
    return;
  }
  const r = folhas[n - 1].el.getBoundingClientRect();
  const topo = (document.querySelector('.leitor__barra').offsetHeight - r.top) / r.height;
  const i = blocos.findIndex((b) => b.y1 > topo);
  narrar(n, i < 0 ? blocos.length : i);
}

if (fala && window.SpeechSynthesisUtterance) {
  botaoOuvir.hidden = false;
  fala.getVoices(); // alguns navegadores só carregam a lista de vozes depois do primeiro pedido
  botaoOuvir.addEventListener('click', () => { if (narrador.ligado) pararNarracao(); else if (pdf) comecarNarracao(); });
  document.getElementById('narrador-parar').addEventListener('click', pararNarracao);
  botaoPausa.addEventListener('click', () => {
    narrador.pausado = !narrador.pausado;
    botaoPausa.textContent = narrador.pausado ? 'Continuar' : 'Pausar';
    if (narrador.pausado) {
      narrador.vez += 1; // pausar pela API falha em vários celulares; para e retoma do mesmo trecho
      fala.cancel();
    } else {
      narrar(narrador.n, narrador.i);
    }
  });
  botaoRitmo.addEventListener('click', () => {
    narrador.ritmo = (narrador.ritmo + 1) % RITMOS.length;
    botaoRitmo.textContent = `Velocidade ${String(RITMOS[narrador.ritmo]).replace('.', ',')}×`;
    if (!narrador.pausado) narrar(narrador.n, narrador.i);
  });
  window.addEventListener('pagehide', () => fala.cancel());
}

// ---------- Compartilhar ----------

function avisar(texto, tempo = 3000) {
  toast.textContent = texto;
  toast.hidden = false;
  clearTimeout(avisar.t);
  avisar.t = setTimeout(() => { toast.hidden = true; }, tempo);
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
  passador.hidden = false;
  mostrarPagina();

  const inicial = Math.min(Math.max(1, cfg.paginaInicial), pdf.numPages);
  if (inicial > 1) {
    irPara(inicial);
    paginaAtual = inicial;
    seletor.value = String(inicial);
    mostrarPagina();
  } else {
    document.getElementById('aviso-busca')?.remove();
  }
  folhas.forEach((f) => { perto.observe(f.el); longe.observe(f.el); });

  // No primeiro acesso, mostra as dicas dos recursos do leitor.
  try {
    if (localStorage.getItem('acervo_dicas') !== DICAS_VERSAO) {
      localStorage.setItem('acervo_dicas', DICAS_VERSAO);
      dicas.showModal();
    }
  } catch { /* navegação privada: segue sem as dicas */ }
}

// ---------- Dicas ----------

const DICAS_VERSAO = '1'; // aumente quando entrar recurso novo, para as dicas aparecerem de novo
const dicas = document.getElementById('dicas');
if (!fala || !window.SpeechSynthesisUtterance) document.getElementById('dica-ouvir').hidden = true;
document.getElementById('abrir-dicas').addEventListener('click', () => dicas.showModal());
dicas.addEventListener('click', (ev) => { if (ev.target === dicas) dicas.close(); }); // toque fora fecha

abrir();
