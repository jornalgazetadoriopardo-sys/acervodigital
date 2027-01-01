// Lê a primeira página de uma edição e sugere manchete, subtítulo, data e número.
// Não há marcação de "manchete" dentro de um PDF: a escolha é feita pelo tamanho das letras
// e pela posição do texto. Por isso o resultado é sempre uma sugestão, para a redação conferir.

const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

const semAcento = (s) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
const parecido = (a, b) => Math.abs(a - b) <= Math.max(a, b) * 0.08;

/** Converte os itens de texto do PDF.js em { texto, x, topo, tamanho, largura }. */
export function itensDaPagina(conteudo, alturaPagina) {
  const itens = [];
  for (const it of conteudo.items) {
    if (!('str' in it) || !it.str.trim()) continue;
    const t = it.transform;
    const tamanho = Math.hypot(t[2], t[3]) || it.height || 0;
    if (tamanho <= 0) continue;
    itens.push({ texto: it.str, x: t[4], topo: alturaPagina - t[5] - tamanho, tamanho, largura: it.width || 0 });
  }
  return itens;
}

/** Junta os itens em linhas (mesmo tamanho de letra, mesma altura na página). */
function linhas(itens) {
  const ordenados = [...itens].sort((a, b) => a.topo - b.topo || a.x - b.x);
  const saida = [];
  for (const it of ordenados) {
    const l = saida.findLast((c) => parecido(c.tamanho, it.tamanho)
      && Math.abs(c.topo - it.topo) < it.tamanho * 0.45
      && it.x - c.fim < it.tamanho * 3 && it.x >= c.x - it.tamanho);
    if (l) {
      const espaco = it.x - l.fim > it.tamanho * 0.12 && !l.texto.endsWith(' ') && !it.texto.startsWith(' ');
      l.texto += (espaco ? ' ' : '') + it.texto;
      l.fim = Math.max(l.fim, it.x + it.largura);
    } else {
      saida.push({ texto: it.texto, x: it.x, fim: it.x + it.largura, topo: it.topo, tamanho: it.tamanho });
    }
  }
  return saida;
}

/** Junta linhas vizinhas do mesmo tamanho em blocos (um título de duas linhas vira um bloco). */
function blocos(ls) {
  const saida = [];
  for (const l of [...ls].sort((a, b) => a.topo - b.topo)) {
    const b = saida.findLast((c) => parecido(c.tamanho, l.tamanho)
      && l.topo - c.base < l.tamanho * 0.9 && l.topo >= c.topo
      && l.x < c.fim && l.fim > c.x);
    if (b) {
      const hifen = /\p{L}-$/u.test(b.texto) && /^\p{Ll}/u.test(l.texto);
      b.texto = hifen ? b.texto.slice(0, -1) + l.texto : b.texto + ' ' + l.texto;
      b.base = l.topo + l.tamanho;
      b.x = Math.min(b.x, l.x);
      b.fim = Math.max(b.fim, l.fim);
    } else {
      saida.push({ texto: l.texto, x: l.x, fim: l.fim, topo: l.topo, base: l.topo + l.tamanho, tamanho: l.tamanho });
    }
  }
  for (const b of saida) b.texto = b.texto.replace(/\s+/g, ' ').trim();
  return saida;
}

/** Procura uma data por extenso ou em números. Devolve "AAAA-MM-DD" ou ''. */
export function dataDoTexto(texto) {
  const valida = (a, m, d) => {
    const dt = new Date(Date.UTC(a, m - 1, d));
    return a >= 1990 && a <= 2100 && dt.getUTCMonth() === m - 1 && dt.getUTCDate() === d
      ? `${a}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}` : '';
  };
  const t = semAcento(texto);
  let m = t.match(/(\d{1,2})\s*(?:º|o)?\s*de\s+(janeiro|fevereiro|marco|abril|maio|junho|julho|agosto|setembro|outubro|novembro|dezembro)\s+de\s+(\d{4})/);
  if (m) {
    const r = valida(+m[3], MESES.map(semAcento).indexOf(m[2]) + 1, +m[1]);
    if (r) return r;
  }
  m = t.match(/(?<!\d)(\d{1,2})[/.](\d{1,2})[/.](\d{4})(?!\d)/);
  return m ? valida(+m[3], +m[2], +m[1]) : '';
}

/** Procura "Edição nº 1.502", "Nº 1502", "Edição 1502". Devolve só os dígitos ou ''. */
export function numeroDoTexto(texto) {
  const m = texto.match(/(?:edi[cç][aã]o|n[úu]mero|\bn\s?[ºo°.])\s*(?:n\s?[ºo°.]\s*)?(\d{1,2}\.\d{3}|\d{2,5})(?![\d/])/i);
  return m ? m[1].replace('.', '') : '';
}

/**
 * Sugestão para a capa. `itens` vem de itensDaPagina(); `nomeJornal` evita confundir o logotipo com a manchete.
 * Devolve { titulo, descricao, data, numero } (cada campo pode vir vazio).
 */
export function analisarCapa(itens, alturaPagina, nomeJornal = '') {
  const vazio = { titulo: '', descricao: '', data: '', numero: '' };
  if (!itens.length) return vazio;
  const ls = linhas(itens);

  // Data e número costumam estar no cabeçalho: procura primeiro no terço de cima da página.
  const textoDe = (lista) => lista.map((l) => l.texto).join('\n');
  const alto = ls.filter((l) => l.topo < alturaPagina * 0.35);
  const data = dataDoTexto(textoDe(alto)) || dataDoTexto(textoDe(ls));
  const numero = numeroDoTexto(textoDe(alto));

  // Tamanho do texto corrido: o tamanho de letra com mais caracteres na página.
  const porTamanho = new Map();
  for (const it of itens) {
    const k = Math.round(it.tamanho * 2) / 2;
    porTamanho.set(k, (porTamanho.get(k) || 0) + it.texto.length);
  }
  const corpo = [...porTamanho.entries()].sort((a, b) => b[1] - a[1])[0][0];

  const jornal = semAcento(nomeJornal).replace(/[^a-z0-9]/g, '');
  const ehLogotipo = (t) => {
    const limpo = semAcento(t).replace(/[^a-z0-9]/g, '');
    return jornal.length >= 4 && limpo.includes(jornal) && limpo.length < jornal.length + 12;
  };
  const candidatos = blocos(ls).filter((b) => {
    const palavras = b.texto.split(' ').filter((p) => /\p{L}{2,}/u.test(p)).length;
    return palavras >= 3 && b.texto.length >= 15 && !ehLogotipo(b.texto) && !dataDoTexto(b.texto);
  });

  // Manchete: o bloco com as maiores letras (no empate, o mais alto na página), bem maior que o texto corrido.
  const manchete = candidatos
    .filter((b) => b.tamanho >= corpo * 1.6)
    .sort((a, b) => b.tamanho - a.tamanho || a.topo - b.topo)[0];
  if (!manchete) return { ...vazio, data, numero };

  // Subtítulo: o bloco mais próximo logo abaixo da manchete, com letra menor que a dela e maior que a do texto corrido.
  const subtitulo = candidatos
    .filter((b) => b !== manchete
      && b.topo >= manchete.base - manchete.tamanho * 0.3
      && b.topo - manchete.base < manchete.tamanho * 2.5
      && b.x < manchete.fim && b.fim > manchete.x
      && b.tamanho < manchete.tamanho * 0.85 && b.tamanho >= corpo * 1.15
      && b.texto.length >= 25)
    .sort((a, b) => a.topo - b.topo)[0];

  const cortar = (t, n) => (t.length > n ? t.slice(0, n - 1).replace(/\s+\S*$/, '') + '…' : t);
  return { titulo: cortar(manchete.texto, 200), descricao: subtitulo ? cortar(subtitulo.texto, 300) : '', data, numero };
}
