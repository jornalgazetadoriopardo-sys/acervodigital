// Parte comum ao envio de edições e à troca do PDF de uma edição:
// leitura do PDF no navegador (texto, capa, imagem do link) e envio em pedaços.
import * as pdfjs from '../vendor/pdfjs/pdf.min.js';
import { itensDaPagina, analisarCapa, paginaDoTitulo } from './capa.js';

pdfjs.GlobalWorkerOptions.workerSrc = new URL('../vendor/pdfjs/pdf.worker.min.js', import.meta.url).href;

const TAMANHO_PEDACO = 1024 * 1024;

// ---------- Leitura do PDF ----------

function limparTexto(t) {
  return t
    .replace(/-\n(?=\p{Ll})/gu, '') // junta palavras quebradas no fim da linha
    .replace(/\s+/g, ' ')
    .trim();
}

async function sugestaoDaCapa(pagina, cfg) {
  const conteudo = await pagina.getTextContent();
  const altura = pagina.getViewport({ scale: 1 }).height;
  return analisarCapa(itensDaPagina(conteudo, altura), altura, cfg.jornal);
}

/** Abre só a primeira página, para sugerir manchete, subtítulo, data e número. */
export async function lerCapa(arquivo, cfg) {
  const pdf = await pdfjs.getDocument({ data: new Uint8Array(await arquivo.arrayBuffer()), standardFontDataUrl: cfg.fontes }).promise;
  try {
    return await sugestaoDaCapa(await pdf.getPage(1), cfg);
  } finally {
    await pdf.destroy();
  }
}

/** Lê um PDF (arquivo escolhido ou bytes já baixados): texto das páginas, capa, imagem do link e sugestões. */
export async function lerPdf(arquivo, aoAvancar, cfg) {
  const dados = arquivo instanceof Uint8Array ? arquivo : new Uint8Array(await arquivo.arrayBuffer());
  const pdf = await pdfjs.getDocument({ data: dados, standardFontDataUrl: cfg.fontes }).promise;
  try {
    const textos = [];
    for (let n = 1; n <= pdf.numPages; n++) {
      const pagina = await pdf.getPage(n);
      const conteudo = await pagina.getTextContent();
      let t = '';
      for (const item of conteudo.items) {
        if (!('str' in item)) continue;
        t += item.str + (item.hasEOL ? '\n' : '');
      }
      textos.push(limparTexto(t));
      pagina.cleanup();
      aoAvancar(n, pdf.numPages);
    }

    const primeira = await pdf.getPage(1);
    const sugestao = await sugestaoDaCapa(primeira, cfg);
    // Chamadas sem "Página N" na capa: a página é a da matéria que tem o mesmo título. Sem página certa, a chamada sai.
    if (sugestao.titulo && !sugestao.paginaTitulo) sugestao.paginaTitulo = paginaDoTitulo(sugestao.titulo, textos);
    sugestao.chamadas = sugestao.chamadas
      .map((c) => ({ titulo: c.titulo, pagina: c.pagina || paginaDoTitulo(c.titulo, textos) }))
      .filter((c) => c.pagina >= 1 && c.pagina <= pdf.numPages);
    if (sugestao.paginaTitulo > pdf.numPages) sugestao.paginaTitulo = 0;
    const base = primeira.getViewport({ scale: 1 });
    const vp = primeira.getViewport({ scale: 640 / base.width });
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(vp.width);
    canvas.height = Math.round(vp.height);
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    await primeira.render({ canvasContext: ctx, viewport: vp }).promise;
    const capa = await new Promise((ok) => canvas.toBlob(ok, 'image/jpeg', 0.82));
    // Recorte do alto da capa (cabeçalho e manchete) em 1200 x 630, para a prévia do link no WhatsApp.
    const vpPrevia = primeira.getViewport({ scale: 1200 / base.width });
    canvas.width = 1200;
    canvas.height = 630;
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, 1200, 630);
    await primeira.render({ canvasContext: ctx, viewport: vpPrevia }).promise;
    const previa = await new Promise((ok) => canvas.toBlob(ok, 'image/jpeg', 0.8));
    canvas.width = 0;
    return { textos, capa, previa, sugestao, paginas: pdf.numPages };
  } finally {
    await pdf.destroy();
  }
}

// ---------- Envio ----------

export async function pedir(url, opcoes, cfg) {
  let resposta;
  try {
    resposta = await fetch(url, { credentials: 'same-origin', ...opcoes, headers: { 'X-CSRF': cfg.csrf, ...(opcoes.headers || {}) } });
  } catch {
    throw new Error('Sem conexão com o servidor.');
  }
  let json = null;
  try { json = await resposta.json(); } catch { /* resposta sem JSON */ }
  if (!resposta.ok) {
    throw new Error(json?.erro || `O servidor recusou o envio (erro ${resposta.status}).`);
  }
  return json;
}

/** Envia o arquivo em pedaços pequenos e devolve o código do envio, para o servidor juntar depois. */
export async function enviarEmPedacos(arquivo, cfg, aoAvancar) {
  const id = [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('');
  const total = Math.max(1, Math.ceil(arquivo.size / TAMANHO_PEDACO));
  for (let i = 0; i < total; i++) {
    aoAvancar(Math.round((i / total) * 100));
    const pedaco = arquivo.slice(i * TAMANHO_PEDACO, (i + 1) * TAMANHO_PEDACO);
    await pedir(`${cfg.parte}?id=${id}&i=${i}`, { method: 'POST', body: pedaco, headers: { 'Content-Type': 'application/octet-stream' } }, cfg);
  }
  return id;
}
