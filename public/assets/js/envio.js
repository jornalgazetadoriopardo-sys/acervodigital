// Envio de edições pelo painel. Para cada PDF:
//  1. lê o texto de cada página (alimenta a busca) e gera a imagem da capa, aqui no navegador;
//  2. envia o arquivo em pedaços pequenos, para não esbarrar no limite de upload da hospedagem;
//  3. pede ao servidor para cadastrar a edição.
import { lerPdf, lerCapa, pedir, enviarEmPedacos } from './pdf-envio.js';

const cfg = JSON.parse(document.getElementById('dados-envio').textContent);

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

async function enviarItem(item) {
  const { arquivo } = item;
  item.situacao('Lendo o PDF…');
  let lido;
  try {
    lido = await lerPdf(arquivo, (n, total) => item.situacao(`Lendo página ${n} de ${total}…`), cfg);
  } catch (erro) {
    console.error(erro);
    throw new Error('Não foi possível ler este PDF. Ele pode estar corrompido ou protegido por senha.');
  }

  const id = await enviarEmPedacos(arquivo, cfg, (pct) => item.situacao(`Enviando ${pct}%`));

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
  form.set('chamadas', JSON.stringify(lido.sugestao?.chamadas || []));
  // A página da manchete só vale se o título ainda é o que foi lido na capa.
  if (lido.sugestao?.paginaTitulo && item.campoTitulo.value.trim() === lido.sugestao.titulo) form.set('pagina_manchete', String(lido.sugestao.paginaTitulo));
  if (lido.capa) form.set('capa', lido.capa, 'capa.jpg');
  if (lido.previa) form.set('previa', lido.previa, 'previa.jpg');
  return pedir(cfg.concluir, { method: 'POST', body: form }, cfg);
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
    try { s = await lerCapa(item.arquivo, cfg); } catch (erro) { console.error(erro); }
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
      if (cfg.podeAvisar) {
        const avisar = document.createElement('a');
        avisar.href = r.link + '#avisar';
        avisar.className = 'fila__avisar';
        avisar.textContent = 'Avisar os leitores';
        item.celulaSituacao.append(document.createElement('br'), avisar);
      }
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
