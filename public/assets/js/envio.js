// Envio de edições pelo painel. Para cada PDF:
//  1. lê o texto de cada página (alimenta a busca) e gera a imagem da capa, aqui no navegador;
//  2. envia o arquivo em pedaços pequenos, para não esbarrar no limite de upload da hospedagem;
//  3. pede ao servidor para cadastrar a edição.
import * as pdfjs from '../vendor/pdfjs/pdf.min.js';
import { itensDaPagina, analisarCapa } from './capa.js';

pdfjs.GlobalWorkerOptions.workerSrc = new URL('../vendor/pdfjs/pdf.worker.min.js', import.meta.url).href;

const cfg = JSON.parse(document.getElementById('dados-envio').textContent);
const TAMANHO_PEDACO = 1024 * 1024;

const entrada = document.getElementById('arquivos');
const soltar = document.getElementById('soltar');
const corpo = document.getElementById('fila');
const caixaFila = document.getElementById('fila-caixa');
const resumo = document.getElementById('fila-resumo');
const botao = document.getElementById('publicar');
const itens = [];
let enviando = false;

// ---------- Data e número a partir do nome do arquivo ----------

const dataOk = (a, m, d) => {
  const dt = new Date(Date.UTC(a, m - 1, d));
  return a >= 1990 && a <= 2100 && dt.getUTCMonth() === m - 1 && dt.getUTCDate() === d;
};
const iso = (a, m, d) => `${a}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;

export function dataDoNome(nome) {
  const s = nome.replace(/\.pdf$/i, '');
  let m;
  if ((m = s.match(/(?<!\d)(20\d{2}|19\d{2})[-_. ]?(\d{2})[-_. ]?(\d{2})(?!\d)/)) && dataOk(+m[1], +m[2], +m[3])) return iso(+m[1], +m[2], +m[3]);
  if ((m = s.match(/(?<!\d)(\d{1,2})[-_. /](\d{1,2})[-_. /](20\d{2}|19\d{2})(?!\d)/)) && dataOk(+m[3], +m[2], +m[1])) return iso(+m[3], +m[2], +m[1]);
  if ((m = s.match(/(?<!\d)(\d{2})(\d{2})(20\d{2}|19\d{2})(?!\d)/)) && dataOk(+m[3], +m[2], +m[1])) return iso(+m[3], +m[2], +m[1]);
  if ((m = s.match(/(?<!\d)(\d{1,2})[-_. /](\d{1,2})[-_. /](\d{2})(?!\d)/)) && dataOk(2000 + +m[3], +m[2], +m[1])) return iso(2000 + +m[3], +m[2], +m[1]);
  return '';
}

export function numeroDoNome(nome) {
  const m = nome.match(/(?:edi[cç][aã]o|ed|n[ºo°]?)[-_. ]*(\d{2,5})(?!\d)/i);
  return m ? m[1] : '';
}

// ---------- Leitura do PDF ----------

function limparTexto(t) {
  return t
    .replace(/-\n(?=\p{Ll})/gu, '') // junta palavras quebradas no fim da linha
    .replace(/\s+/g, ' ')
    .trim();
}

async function sugestaoDaCapa(pagina) {
  const conteudo = await pagina.getTextContent();
  const altura = pagina.getViewport({ scale: 1 }).height;
  return analisarCapa(itensDaPagina(conteudo, altura), altura, cfg.jornal);
}

/** Abre só a primeira página, para sugerir manchete, subtítulo, data e número. */
async function lerCapa(arquivo) {
  const pdf = await pdfjs.getDocument({ data: new Uint8Array(await arquivo.arrayBuffer()), standardFontDataUrl: cfg.fontes }).promise;
  try {
    return await sugestaoDaCapa(await pdf.getPage(1));
  } finally {
    await pdf.destroy();
  }
}

async function lerPdf(arquivo, aoAvancar) {
  const dados = new Uint8Array(await arquivo.arrayBuffer());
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
    const sugestao = await sugestaoDaCapa(primeira);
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

async function pedir(url, opcoes) {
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

async function enviarItem(item) {
  const { arquivo } = item;
  item.situacao('Lendo o PDF…');
  let lido;
  try {
    lido = await lerPdf(arquivo, (n, total) => item.situacao(`Lendo página ${n} de ${total}…`));
  } catch (erro) {
    console.error(erro);
    throw new Error('Não foi possível ler este PDF. Ele pode estar corrompido ou protegido por senha.');
  }

  const id = [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('');
  const total = Math.max(1, Math.ceil(arquivo.size / TAMANHO_PEDACO));
  for (let i = 0; i < total; i++) {
    item.situacao(`Enviando ${Math.round((i / total) * 100)}%`);
    const pedaco = arquivo.slice(i * TAMANHO_PEDACO, (i + 1) * TAMANHO_PEDACO);
    await pedir(`${cfg.parte}?id=${id}&i=${i}`, { method: 'POST', body: pedaco, headers: { 'Content-Type': 'application/octet-stream' } });
  }

  // Se a capa ainda não tinha sido lida, aproveita agora para preencher o que ficou em branco.
  if (!item.analisado) aplicarSugestao(item, lido.sugestao);

  item.situacao('Cadastrando…');
  const form = new FormData();
  form.set('id', id);
  form.set('tamanho', String(arquivo.size));
  form.set('data', item.campoData.value);
  form.set('numero', item.campoNumero.value.trim());
  form.set('titulo', item.campoTitulo.value.trim());
  form.set('paginas', String(lido.paginas));
  form.set('textos', JSON.stringify(lido.textos));
  if (document.getElementById('permitir-repetida').checked) form.set('permitir_repetida', '1');
  form.set('descricao', item.campoDescricao.value.trim());
  if (lido.capa) form.set('capa', lido.capa, 'capa.jpg');
  if (lido.previa) form.set('previa', lido.previa, 'previa.jpg');
  return pedir(cfg.concluir, { method: 'POST', body: form });
}

function atualizarResumo() {
  const prontos = itens.filter((i) => i.estado === 'ok').length;
  const falhas = itens.filter((i) => i.estado === 'erro').length;
  const semData = itens.filter((i) => i.estado === 'espera' && !i.campoData.value).length;
  const partes = [`${itens.length} ${itens.length === 1 ? 'arquivo' : 'arquivos'}`];
  if (prontos) partes.push(`${prontos} ${prontos === 1 ? 'publicado' : 'publicados'}`);
  if (falhas) partes.push(`${falhas} com erro`);
  if (semData) partes.push(`${semData} sem data (preencha para publicar)`);
  resumo.textContent = partes.join(', ') + '.';
  const pendentes = itens.some((i) => (i.estado === 'espera' || i.estado === 'erro') && i.campoData.value);
  botao.disabled = enviando || !pendentes;
  botao.textContent = enviando ? 'Publicando…' : (falhas && !itens.some((i) => i.estado === 'espera') ? 'Tentar de novo as que falharam' : 'Publicar todas');
}

const dataBr = (iso) => iso.split('-').reverse().join('/');

function situacaoDeEspera(item) {
  if (item.estado !== 'espera') return;
  if (!item.campoData.value) item.situacao('Informe a data', 'alerta');
  else if (item.dataNoPdf && item.dataNoPdf !== item.campoData.value) item.situacao(`Confira a data: na capa consta ${dataBr(item.dataNoPdf)}`, 'alerta');
  else item.situacao('Pronto para publicar');
}

/** Preenche com a leitura da capa só os campos que estão em branco: o que a redação digitou não é trocado. */
function aplicarSugestao(item, s) {
  item.analisado = true;
  if (!s) return;
  item.dataNoPdf = s.data;
  if (!item.campoData.value && s.data) item.campoData.value = s.data;
  if (!item.campoNumero.value && s.numero) item.campoNumero.value = s.numero;
  if (!item.campoTitulo.value && s.titulo) item.campoTitulo.value = s.titulo;
  if (!item.campoDescricao.value && s.descricao) item.campoDescricao.value = s.descricao;
}

// As capas são lidas uma por vez, em segundo plano, assim que os arquivos entram na lista.
const paraLer = [];
let lendoCapas = false;
async function lerCapasPendentes() {
  if (lendoCapas) return;
  lendoCapas = true;
  while (paraLer.length) {
    const item = paraLer.shift();
    if (item.analisado || item.estado !== 'espera' || !itens.includes(item)) continue;
    item.situacao('Lendo a capa…');
    let s = null;
    try { s = await lerCapa(item.arquivo); } catch (erro) { console.error(erro); }
    if (item.estado === 'espera') {
      aplicarSugestao(item, s);
      situacaoDeEspera(item);
      atualizarResumo();
    }
  }
  lendoCapas = false;
}

function adicionar(arquivo) {
  if (!/\.pdf$/i.test(arquivo.name) && arquivo.type !== 'application/pdf') return;
  if (itens.some((i) => i.arquivo.name === arquivo.name && i.arquivo.size === arquivo.size)) return;

  const tr = document.createElement('tr');
  const celula = (filho) => { const td = document.createElement('td'); if (filho) td.append(filho); tr.append(td); return td; };
  const campo = (tipo, rotulo, valor) => {
    const el = document.createElement('input');
    el.type = tipo;
    el.value = valor;
    el.setAttribute('aria-label', `${rotulo} de ${arquivo.name}`);
    return el;
  };

  const nome = document.createElement('span');
  nome.className = 'fila__nome';
  nome.textContent = arquivo.name;
  const tamanho = document.createElement('small');
  tamanho.textContent = ` ${(arquivo.size / 1048576).toFixed(1).replace('.', ',')} MB`;
  nome.append(tamanho);
  celula(nome);

  const item = {
    arquivo,
    estado: 'espera',
    campoData: campo('date', 'Data', dataDoNome(arquivo.name)),
    campoNumero: campo('number', 'Número', numeroDoNome(arquivo.name)),
    campoTitulo: campo('text', 'Título de destaque', ''),
    campoDescricao: campo('text', 'Descrição breve', ''),
  };
  item.campoNumero.min = '0';
  item.campoTitulo.maxLength = 200;
  item.campoDescricao.maxLength = 300;
  celula(item.campoData);
  celula(item.campoNumero);
  celula(item.campoTitulo);
  celula(item.campoDescricao);

  const tdSituacao = celula();
  tdSituacao.className = 'fila__situacao';
  item.celulaSituacao = tdSituacao;
  item.situacao = (texto, classe = '') => { tdSituacao.textContent = texto; tdSituacao.dataset.estado = classe; };
  situacaoDeEspera(item);

  const remover = document.createElement('button');
  remover.type = 'button';
  remover.className = 'link-perigo';
  remover.textContent = 'Tirar';
  remover.setAttribute('aria-label', `Tirar ${arquivo.name} da lista`);
  remover.addEventListener('click', () => {
    if (item.estado === 'enviando') return;
    itens.splice(itens.indexOf(item), 1);
    tr.remove();
    caixaFila.hidden = itens.length === 0;
    atualizarResumo();
  });
  celula(remover);
  item.remover = remover;

  item.campoData.addEventListener('input', () => {
    situacaoDeEspera(item);
    atualizarResumo();
  });

  itens.push(item);
  paraLer.push(item);
  corpo.append(tr);
}

function receber(lista) {
  [...lista].sort((a, b) => a.name.localeCompare(b.name, 'pt-BR', { numeric: true })).forEach(adicionar);
  caixaFila.hidden = itens.length === 0;
  atualizarResumo();
  lerCapasPendentes();
}

entrada.addEventListener('change', () => { receber(entrada.files); entrada.value = ''; });
['dragenter', 'dragover'].forEach((t) => soltar.addEventListener(t, (ev) => { ev.preventDefault(); soltar.classList.add('soltar--ativo'); }));
['dragleave', 'drop'].forEach((t) => soltar.addEventListener(t, (ev) => { ev.preventDefault(); soltar.classList.remove('soltar--ativo'); }));
soltar.addEventListener('drop', (ev) => receber(ev.dataTransfer.files));

botao.addEventListener('click', async () => {
  if (enviando) return;
  enviando = true;
  atualizarResumo();
  for (const item of [...itens]) {
    if (!['espera', 'erro'].includes(item.estado) || !item.campoData.value) continue;
    item.estado = 'enviando';
    [item.campoData, item.campoNumero, item.campoTitulo, item.campoDescricao].forEach((c) => { c.disabled = true; });
    try {
      const r = await enviarItem(item);
      item.estado = 'ok';
      item.situacao('', r.tem_texto ? 'ok' : 'alerta');
      const link = document.createElement('a');
      link.href = r.link;
      link.target = '_blank';
      link.rel = 'noopener';
      link.textContent = r.tem_texto ? 'Publicada' : 'Publicada, sem texto para a busca';
      item.celulaSituacao.append(link);
      item.remover.remove();
    } catch (erro) {
      item.estado = 'erro';
      item.situacao(erro.message, 'erro');
      [item.campoData, item.campoNumero, item.campoTitulo, item.campoDescricao].forEach((c) => { c.disabled = false; });
    }
    atualizarResumo();
  }
  enviando = false;
  atualizarResumo();
});

window.addEventListener('beforeunload', (ev) => {
  if (enviando) { ev.preventDefault(); ev.returnValue = ''; }
});
