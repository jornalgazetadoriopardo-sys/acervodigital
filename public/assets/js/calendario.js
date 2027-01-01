// Calendário da página inicial: os dias que tiveram edição ficam marcados e levam direto a ela.
const cfg = JSON.parse(document.getElementById('dados-calendario').textContent);
const caixa = document.getElementById('calendario');
const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
const DIAS = [['D', 'domingo'], ['S', 'segunda-feira'], ['T', 'terça-feira'], ['Q', 'quarta-feira'], ['Q', 'quinta-feira'], ['S', 'sexta-feira'], ['S', 'sábado']];

const datas = Object.keys(cfg.datas).sort();
// Meses que têm pelo menos uma edição, do mais recente para o mais antigo: "2026-12".
const meses = [...new Set(datas.map((d) => d.slice(0, 7)))].reverse();
let atual = meses[0];

const el = (nome, attrs = {}, texto = '') => {
  const e = document.createElement(nome);
  for (const [k, v] of Object.entries(attrs)) e.setAttribute(k, v);
  if (texto !== '') e.textContent = texto;
  return e;
};
const seta = (d) => `<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="${d}" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
const nomeDoMes = (chave) => `${MESES[Number(chave.slice(5)) - 1]} de ${chave.slice(0, 4)}`;

function desenhar() {
  const [ano, mes] = atual.split('-').map(Number);
  const posicao = meses.indexOf(atual);
  caixa.replaceChildren();

  const topo = el('div', { class: 'calendario__topo' });
  const antes = el('button', { type: 'button', 'aria-label': 'Mês anterior com edição' });
  antes.innerHTML = seta('M15 5l-7 7 7 7');
  antes.disabled = posicao === meses.length - 1;
  antes.addEventListener('click', () => { atual = meses[posicao + 1]; desenhar(); });
  const depois = el('button', { type: 'button', 'aria-label': 'Mês seguinte com edição' });
  depois.innerHTML = seta('M9 5l7 7-7 7');
  depois.disabled = posicao === 0;
  depois.addEventListener('click', () => { atual = meses[posicao - 1]; desenhar(); });
  const escolha = el('select', { class: 'calendario__mes', 'aria-label': 'Mês' });
  for (const m of meses) escolha.add(new Option(nomeDoMes(m), m, false, m === atual));
  escolha.addEventListener('change', () => { atual = escolha.value; desenhar(); });
  topo.append(antes, escolha, depois);

  const tabela = el('table');
  const cabeca = el('tr');
  for (const [letra, nome] of DIAS) {
    const th = el('th', { scope: 'col' });
    th.append(el('abbr', { title: nome, style: 'text-decoration:none' }, letra));
    cabeca.append(th);
  }
  const thead = el('thead');
  thead.append(cabeca);
  const corpo = el('tbody');
  const primeiro = new Date(Date.UTC(ano, mes - 1, 1)).getUTCDay();
  const total = new Date(Date.UTC(ano, mes, 0)).getUTCDate();
  let linha = el('tr');
  for (let i = 0; i < primeiro; i++) linha.append(el('td'));
  for (let dia = 1; dia <= total; dia++) {
    const data = `${atual}-${String(dia).padStart(2, '0')}`;
    const td = el('td');
    if (cfg.datas[data]) {
      td.append(el('a', { href: cfg.base + cfg.datas[data], 'aria-label': `Edição de ${dia} de ${nomeDoMes(atual)}` }, String(dia)));
    } else {
      td.append(el('span', {}, String(dia)));
    }
    linha.append(td);
    if ((primeiro + dia) % 7 === 0) { corpo.append(linha); linha = el('tr'); }
  }
  if (linha.children.length) corpo.append(linha);
  tabela.append(thead, corpo);

  const noMes = datas.filter((d) => d.startsWith(atual)).length;
  const legenda = el('p', { class: 'calendario__legenda' });
  legenda.append(el('i'), document.createTextNode(`${noMes === 1 ? 'Dia com edição: 1' : `Dias com edição: ${noMes}`} em ${nomeDoMes(atual)}`));
  caixa.append(topo, tabela, legenda);
}

if (meses.length) desenhar();
