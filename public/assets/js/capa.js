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
      && it.x - c.fim < it.tamanho * 0.7 && it.x >= c.x - it.tamanho); // espaço maior que isso é a calha entre duas colunas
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
 * Devolve { titulo, descricao, data, numero, paginaTitulo, chamadas } (cada campo pode vir vazio).
 * `chamadas` são os outros títulos da capa: [{ titulo, pagina }], com a página indicada na capa ("Página 11") ou 0.
 */
export function analisarCapa(itens, alturaPagina, nomeJornal = '') {
  const vazio = { titulo: '', descricao: '', data: '', numero: '', paginaTitulo: 0, chamadas: [] };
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
  const todos = blocos(ls);
  const candidatos = todos.filter((b) => {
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

  // Outras chamadas da capa. O sinal mais seguro é a indicação "Página 11" que fecha cada chamada:
  // o título é o texto de letra maior logo acima dela, na mesma coluna. Anúncios não têm essa indicação e ficam de fora.
  const refs = ls.map((l) => {
    const m = l.texto.trim().match(/^(?:p[áa]gs?\.?|p[áa]ginas?)\s*(\d{1,3})(?:\s*(?:e|a|-|–|,|\/)\s*\d{1,3})*\.?$/i);
    return m ? { pagina: +m[1], x: l.x, fim: l.fim, topo: l.topo } : null;
  }).filter(Boolean);
  const titulos = todos.filter((b) => {
    const palavras = b.texto.split(' ').filter((p) => /\p{L}{2,}/u.test(p)).length;
    return palavras >= 2 && b.texto.length >= 10 && b.tamanho >= corpo * 1.25 && !ehLogotipo(b.texto) && !dataDoTexto(b.texto)
      && !/^(?:p[áa]gs?\.?|p[áa]ginas?)\s*\d/i.test(b.texto);
  });
  const naColuna = (b, r) => {
    const meio = (r.x + r.fim) / 2;
    const folga = (b.fim - b.x) * 0.35 + 20;
    return meio >= b.x - 5 && meio <= b.fim + folga; // a indicação fica à direita, no pé da coluna do título
  };
  const usados = new Set();
  let paginaTitulo = 0;
  const chamadas = [];
  for (const r of [...refs].sort((a, b) => a.topo - b.topo)) {
    const zona = titulos.filter((b) => !usados.has(b) && b !== subtitulo
      && b.topo < r.topo && r.topo - b.base < alturaPagina * 0.3 && naColuna(b, r)
      && !refs.some((o) => o !== r && o.topo > b.topo && o.topo < r.topo && naColuna(b, o)));
    // Entre os títulos possíveis, vale a coluna que começa mais perto da indicação; nela, o de letra maior.
    const maisADireita = Math.max(...zona.map((b) => b.x));
    const dono = zona.filter((b) => b.x >= maisADireita - 30).sort((a, b) => b.tamanho - a.tamanho || b.base - a.base)[0];
    if (!dono) continue;
    usados.add(dono);
    if (dono === manchete) paginaTitulo = r.pagina;
    else chamadas.push({ titulo: cortar(dono.texto, 160), pagina: r.pagina, topo: dono.topo, x: dono.x });
  }
  if (!refs.length) {
    // Capa sem indicação de página: ficam os títulos de letra grande; a página é procurada depois, no texto da edição.
    for (const b of titulos) {
      const palavras = b.texto.split(' ').filter((p) => /\p{L}{2,}/u.test(p)).length;
      if (b !== manchete && b !== subtitulo && b.tamanho >= corpo * 1.5 && palavras >= 3) {
        chamadas.push({ titulo: cortar(b.texto, 160), pagina: 0, topo: b.topo, x: b.x });
      }
    }
  }
  chamadas.sort((a, b) => a.topo - b.topo || a.x - b.x);
  return {
    titulo: cortar(manchete.texto, 200), descricao: subtitulo ? cortar(subtitulo.texto, 300) : '', data, numero, paginaTitulo,
    chamadas: chamadas.slice(0, 8).map(({ titulo, pagina }) => ({ titulo, pagina })),
  };
}

/** Procura em que página (da 2 em diante) está a matéria de um título: a que contém quase todas as palavras dele. */
export function paginaDoTitulo(titulo, textos) {
  const palavras = [...new Set(semAcento(titulo).split(/[^a-z0-9]+/).filter((p) => p.length >= 4))];
  if (palavras.length < 3) return 0;
  let melhor = 0;
  let nota = 0.74;
  textos.forEach((texto, i) => {
    if (i === 0) return;
    const limpo = ' ' + semAcento(texto).replace(/[^a-z0-9]+/g, ' ') + ' ';
    const achadas = palavras.filter((p) => limpo.includes(' ' + p + ' ')).length / palavras.length;
    if (achadas > nota) { nota = achadas; melhor = i + 1; }
  });
  return melhor;
}
