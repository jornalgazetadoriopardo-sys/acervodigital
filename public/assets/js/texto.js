// Entende o texto de uma página do PDF: agrupa as linhas em blocos (um trecho de
// coluna, um título), coloca os blocos em ordem de leitura e monta o texto de cada um.
// As medidas dos blocos são frações da página (0 a 1), para valer em qualquer zoom.

/** Trechos de texto da página, com posição em pontos (origem no canto de cima, à esquerda). */
function trechos(conteudo, vp) {
  const saida = [];
  for (const it of conteudo.items) {
    if (!it.str || !it.str.trim()) continue;
    const [a, b, , d, e, f] = it.transform;
    if (Math.abs(b) > Math.abs(a)) continue; // texto de lado (créditos de foto, por exemplo)
    const tam = Math.abs(d) || Math.hypot(a, b) || it.height;
    if (!tam || !it.width) continue;
    const [x, y] = vp.convertToViewportPoint(e, f);
    saida.push({ x0: x, x1: x + it.width, y0: y - tam, y1: y, tam, str: it.str });
  }
  return saida;
}

/** Junta trechos vizinhos: na mesma linha (bem perto) ou em linhas seguidas da mesma coluna. */
function agrupar(ts) {
  const pai = ts.map((_, i) => i);
  const raiz = (i) => { while (pai[i] !== i) { pai[i] = pai[pai[i]]; i = pai[i]; } return i; };
  const ordem = ts.map((_, i) => i).sort((i, j) => ts[i].y0 - ts[j].y0);
  for (let p = 0; p < ordem.length; p++) {
    const a = ts[ordem[p]];
    for (let q = p + 1; q < ordem.length; q++) {
      const b = ts[ordem[q]];
      if (b.y0 - a.y1 > a.tam * 0.9) break;
      const maior = Math.max(a.tam, b.tam);
      if (maior / Math.min(a.tam, b.tam) > 1.25) continue; // título e texto não se misturam
      const mesmaLinha = Math.abs(a.y1 - b.y1) < maior * 0.4;
      let junta;
      if (mesmaLinha) {
        junta = Math.max(a.x0, b.x0) - Math.min(a.x1, b.x1) < maior * 0.7;
      } else {
        const comum = Math.min(a.x1, b.x1) - Math.max(a.x0, b.x0);
        junta = b.y0 - a.y1 < maior * 0.9 && comum > 0.5 * Math.min(a.x1 - a.x0, b.x1 - b.x0);
      }
      if (junta) pai[raiz(ordem[q])] = raiz(ordem[p]);
    }
  }
  const grupos = new Map();
  ts.forEach((t, i) => {
    const r = raiz(i);
    if (!grupos.has(r)) grupos.set(r, []);
    grupos.get(r).push(t);
  });
  return [...grupos.values()];
}

/** Texto corrido de um grupo de trechos, desfazendo a separação de sílabas do fim da linha. */
function textoDoGrupo(grupo) {
  const itens = [...grupo].sort((a, b) => a.y1 - b.y1 || a.x0 - b.x0);
  const linhas = [];
  for (const t of itens) {
    const ultima = linhas[linhas.length - 1];
    if (ultima && Math.abs(ultima.y1 - t.y1) < t.tam * 0.4) ultima.itens.push(t);
    else linhas.push({ y1: t.y1, itens: [t] });
  }
  let texto = '';
  for (const l of linhas) {
    l.itens.sort((a, b) => a.x0 - b.x0);
    let linha = '';
    for (let i = 0; i < l.itens.length; i++) {
      const t = l.itens[i];
      const colado = i > 0 && t.x0 - l.itens[i - 1].x1 < t.tam * 0.15;
      linha += (i === 0 || colado || /\s$/.test(linha) || /^\s/.test(t.str) ? '' : ' ') + t.str;
    }
    linha = linha.trim();
    if (/[A-Za-zÀ-ÿ][-\u00ad\u2010]$/.test(texto) && /^[a-zà-ÿ]/.test(linha)) texto = texto.slice(0, -1) + linha;
    else texto += (texto ? ' ' : '') + linha;
  }
  return texto.replace(/\u00ad/g, '').replace(/\s+/g, ' ').trim();
}

/** Ordem de leitura: corta a página em faixas e colunas pelos espaços em branco, de fora para dentro. */
function ordenar(blocos) {
  if (blocos.length < 2) return blocos;
  for (const [ini, fim] of [['y0', 'y1'], ['x0', 'x1']]) {
    const fila = [...blocos].sort((a, b) => a[ini] - b[ini]);
    const partes = [[fila[0]]];
    let limite = fila[0][fim];
    for (let i = 1; i < fila.length; i++) {
      if (fila[i][ini] >= limite) partes.push([]);
      partes[partes.length - 1].push(fila[i]);
      limite = Math.max(limite, fila[i][fim]);
    }
    if (partes.length > 1) return partes.flatMap(ordenar);
  }
  return [...blocos].sort((a, b) => a.y0 - b.y0 || a.x0 - b.x0);
}

/** Blocos de texto de uma página, em ordem de leitura: [{ x0, y0, x1, y1, texto }]. */
export async function blocosDaPagina(pagina) {
  const vp = pagina.getViewport({ scale: 1 });
  const conteudo = await pagina.getTextContent();
  const blocos = agrupar(trechos(conteudo, vp)).map((g) => ({
    x0: Math.min(...g.map((t) => t.x0)) / vp.width,
    x1: Math.max(...g.map((t) => t.x1)) / vp.width,
    y0: Math.min(...g.map((t) => t.y0)) / vp.height,
    y1: Math.max(...g.map((t) => t.y1)) / vp.height,
    texto: textoDoGrupo(g),
  })).filter((b) => b.texto.length > 1);
  return ordenar(blocos);
}

/** Bloco que contém o ponto (frações da página) ou o mais próximo dele, se estiver bem perto. */
export function blocoNoPonto(blocos, fx, fy, folga = 0.02) {
  let melhor = null;
  let menor = Infinity;
  for (const b of blocos) {
    const dx = Math.max(b.x0 - fx, 0, fx - b.x1);
    const dy = Math.max(b.y0 - fy, 0, fy - b.y1);
    const d = Math.hypot(dx, dy);
    if (d < menor) { menor = d; melhor = b; }
  }
  return menor <= folga ? melhor : null;
}

/** Divide um texto em frases curtas: os navegadores interrompem falas muito longas. */
export function frases(texto, max = 220) {
  const saida = [];
  for (const frase of texto.match(/[^.!?;:]+[.!?;:]*\s*/g) || []) {
    let resto = frase.trim();
    while (resto.length > max) {
      let corte = resto.lastIndexOf(',', max);
      if (corte < max * 0.4) corte = resto.lastIndexOf(' ', max);
      if (corte <= 0) corte = max;
      saida.push(resto.slice(0, corte + 1).trim());
      resto = resto.slice(corte + 1).trim();
    }
    if (resto) saida.push(resto);
  }
  return saida;
}
