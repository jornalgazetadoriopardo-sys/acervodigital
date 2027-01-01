// Painel, página de uma edição e lista de edições:
// refaz a capa e a imagem do link (WhatsApp) e troca o PDF de uma edição.
import * as pdfjs from '../vendor/pdfjs/pdf.min.js';
import { lerPdf, pedir, enviarEmPedacos, imagemDoLink, quadroAutomatico } from './pdf-envio.js';

const cfg = JSON.parse(document.getElementById('dados-edicao').textContent);

/** Baixa e lê o PDF de uma edição: texto, capa, imagem do link e sugestões da capa. */
async function baixarELer(id, dizer) {
  dizer('Baixando o PDF…');
  let resposta;
  try {
    resposta = await fetch(`${cfg.base}/${id}/pdf`, { credentials: 'same-origin' });
  } catch {
    throw new Error('Sem conexão com o servidor.');
  }
  if (!resposta.ok) throw new Error('Não foi possível baixar o PDF desta edição.');
  const dados = new Uint8Array(await resposta.arrayBuffer());
  try {
    return await lerPdf(dados, (n, total) => dizer(`Lendo página ${n} de ${total}…`), cfg);
  } catch (erro) {
    console.error(erro);
    throw new Error('Não foi possível ler o PDF desta edição.');
  }
}

/** Relê as chamadas da capa de uma edição e grava no lugar das que havia. Devolve quantas achou. */
async function lerChamadas(id, dizer) {
  const lido = await baixarELer(id, dizer);
  dizer('Guardando as chamadas…');
  const form = new FormData();
  form.set('so_chamadas', '1');
  form.set('chamadas', JSON.stringify(lido.sugestao?.chamadas || []));
  form.set('pagina_manchete', String(lido.sugestao?.paginaTitulo || ''));
  return (await pedir(`${cfg.base}/${id}/imagens`, { method: 'POST', body: form }, cfg)).chamadas;
}

/** Redesenha a capa e o recorte largo de uma edição e manda para o servidor. */
async function refazerImagens(id, dizer) {
  const lido = await baixarELer(id, dizer);
  dizer('Guardando as imagens…');
  const form = new FormData();
  form.set('capa', lido.capa, 'capa.jpg');
  form.set('previa', lido.previa, 'previa.jpg');
  form.set('titulo', lido.sugestao?.titulo || '');
  form.set('descricao', lido.sugestao?.descricao || '');
  form.set('numero', lido.sugestao?.numero || '');
  form.set('chamadas', JSON.stringify(lido.sugestao?.chamadas || []));
  form.set('pagina_manchete', String(lido.sugestao?.paginaTitulo || ''));
  await pedir(`${cfg.base}/${id}/imagens`, { method: 'POST', body: form }, cfg);
}

// ---------- Página de uma edição ----------

const botaoImagens = document.getElementById('refazer-imagens');
if (botaoImagens) {
  const estado = document.getElementById('estado-imagens');
  botaoImagens.addEventListener('click', async () => {
    botaoImagens.disabled = true;
    try {
      await refazerImagens(cfg.id, (t) => { estado.textContent = t; });
      estado.textContent = 'Imagens refeitas. Atualizando a página…';
      location.reload();
    } catch (erro) {
      estado.textContent = erro.message;
      botaoImagens.disabled = false;
    }
  });
}

const botaoChamadas = document.getElementById('ler-chamadas');
if (botaoChamadas) {
  const estado = document.getElementById('estado-imagens');
  botaoChamadas.addEventListener('click', async () => {
    botaoChamadas.disabled = true;
    try {
      const achadas = await lerChamadas(cfg.id, (t) => { estado.textContent = t; });
      estado.textContent = achadas ? `${achadas} chamada(s) lida(s). Atualizando a página…` : 'Nenhuma chamada com página foi encontrada na capa. Atualizando a página…';
      setTimeout(() => location.reload(), achadas ? 0 : 2500);
    } catch (erro) {
      estado.textContent = erro.message;
      botaoChamadas.disabled = false;
    }
  });
}

// ---------- Enquadramento manual da imagem do link ----------

const painelEnquadre = document.getElementById('enquadre');
if (painelEnquadre) {
  const estado = document.getElementById('estado-imagens');
  const abrir = document.getElementById('abrir-enquadre');
  const palco = document.getElementById('enquadre-palco');
  const tela = document.getElementById('enquadre-capa');
  const quadroEl = document.getElementById('enquadre-quadro');
  const tamanho = document.getElementById('enquadre-tamanho');
  const salvar = document.getElementById('enquadre-salvar');
  let pdf = null;
  let pagina = null;
  let base = null;
  const altura = document.getElementById('enquadre-altura');
  const padrao = document.getElementById('enquadre-padrao');
  const quadro = { x: 0, y: 0, l: 1, a: 0.3 }; // frações da página: canto, largura e altura (proporção livre)

  function ajustar() {
    quadro.l = Math.min(Math.max(quadro.l, 0.2), 1);
    quadro.a = Math.min(Math.max(quadro.a, 0.08), 1);
    quadro.x = Math.min(Math.max(quadro.x, 0), 1 - quadro.l);
    quadro.y = Math.min(Math.max(quadro.y, 0), 1 - quadro.a);
    quadroEl.style.left = `${quadro.x * 100}%`;
    quadroEl.style.top = `${quadro.y * 100}%`;
    quadroEl.style.width = `${quadro.l * 100}%`;
    quadroEl.style.height = `${quadro.a * 100}%`;
    tamanho.value = String(Math.round(quadro.l * 100));
    altura.value = String(Math.round(quadro.a * 100));
  }

  abrir.addEventListener('click', async () => {
    abrir.disabled = true;
    try {
      estado.textContent = 'Abrindo a capa…';
      const resposta = await fetch(`${cfg.base}/${cfg.id}/pdf`, { credentials: 'same-origin' });
      if (!resposta.ok) throw new Error('Não foi possível baixar o PDF desta edição.');
      pdf = await pdfjs.getDocument({ data: new Uint8Array(await resposta.arrayBuffer()), standardFontDataUrl: cfg.fontes }).promise;
      pagina = await pdf.getPage(1);
      base = pagina.getViewport({ scale: 1 });
      Object.assign(quadro, quadroAutomatico(pagina, cfg));
      ajustar();
      painelEnquadre.hidden = false;
      const vp = pagina.getViewport({ scale: (palco.clientWidth * Math.min(window.devicePixelRatio || 1, 2)) / base.width });
      tela.width = Math.round(vp.width);
      tela.height = Math.round(vp.height);
      palco.style.aspectRatio = `${base.width} / ${base.height}`;
      await pagina.render({ canvasContext: tela.getContext('2d'), viewport: vp }).promise;
      estado.textContent = '';
      painelEnquadre.scrollIntoView({ block: 'start', behavior: 'smooth' });
    } catch (erro) {
      console.error(erro);
      estado.textContent = erro.message || 'Não foi possível abrir a capa.';
      abrir.disabled = false;
    }
  });

  // Arrastar o quadro (mouse ou dedo).
  let arrasto = null;
  quadroEl.addEventListener('pointerdown', (ev) => {
    quadroEl.setPointerCapture(ev.pointerId);
    arrasto = { px: ev.clientX, py: ev.clientY, x: quadro.x, y: quadro.y };
  });
  quadroEl.addEventListener('pointermove', (ev) => {
    if (!arrasto) return;
    const r = palco.getBoundingClientRect();
    quadro.x = arrasto.x + (ev.clientX - arrasto.px) / r.width;
    quadro.y = arrasto.y + (ev.clientY - arrasto.py) / r.height;
    ajustar();
  });
  ['pointerup', 'pointercancel'].forEach((t) => quadroEl.addEventListener(t, () => { arrasto = null; }));
  quadroEl.addEventListener('keydown', (ev) => {
    const passo = ev.shiftKey ? 0.05 : 0.01;
    const mov = { ArrowLeft: [-passo, 0], ArrowRight: [passo, 0], ArrowUp: [0, -passo], ArrowDown: [0, passo] }[ev.key];
    if (!mov) return;
    ev.preventDefault();
    quadro.x += mov[0];
    quadro.y += mov[1];
    ajustar();
  });
  tamanho.addEventListener('input', () => {
    const meioX = quadro.x + quadro.l / 2;
    quadro.l = Number(tamanho.value) / 100;
    quadro.x = meioX - quadro.l / 2;
    ajustar();
  });
  // A altura cresce para baixo: o alto do quadro fica onde a redação o deixou.
  altura.addEventListener('input', () => {
    quadro.a = Number(altura.value) / 100;
    ajustar();
  });

  function fechar() {
    painelEnquadre.hidden = true;
    abrir.disabled = false;
    pdf?.destroy();
    pdf = null;
  }
  document.getElementById('enquadre-cancelar').addEventListener('click', fechar);

  const paraJpeg = (canvas, qualidade) => new Promise((ok) => canvas.toBlob(ok, 'image/jpeg', qualidade));
  salvar.addEventListener('click', async () => {
    salvar.disabled = true;
    try {
      estado.textContent = 'Gerando a imagem…';
      const canvas = document.createElement('canvas');
      const ctx = canvas.getContext('2d');
      // Capa inteira (vitrine do site).
      const vpCapa = pagina.getViewport({ scale: 640 / base.width });
      canvas.width = Math.round(vpCapa.width);
      canvas.height = Math.round(vpCapa.height);
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      await pagina.render({ canvasContext: ctx, viewport: vpCapa }).promise;
      const capa = await paraJpeg(canvas, 0.82);
      canvas.width = 0;
      // Trecho escolhido, inteiro, em 1200 x 630.
      const previa = await imagemDoLink(pagina, quadro);
      const form = new FormData();
      form.set('capa', capa, 'capa.jpg');
      form.set('previa', previa, 'previa.jpg');
      if (padrao.checked) form.set('quadro_padrao', JSON.stringify(quadro));
      await pedir(`${cfg.base}/${cfg.id}/imagens`, { method: 'POST', body: form }, cfg);
      estado.textContent = 'Imagem salva. Atualizando a página…';
      location.reload();
    } catch (erro) {
      console.error(erro);
      estado.textContent = erro.message || 'Não foi possível gerar a imagem.';
      salvar.disabled = false;
    }
  });
}

const formTroca = document.getElementById('trocar-pdf');
if (formTroca) {
  const campo = document.getElementById('novo-pdf');
  const estado = document.getElementById('estado-troca');
  const botao = formTroca.querySelector('button');
  formTroca.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const arquivo = campo.files[0];
    if (!arquivo) { estado.textContent = 'Escolha o arquivo PDF novo.'; return; }
    if (!window.confirm(`Trocar o PDF desta edição por "${arquivo.name}"? O arquivo atual será apagado.`)) return;
    botao.disabled = true;
    campo.disabled = true;
    try {
      estado.textContent = 'Lendo o PDF…';
      let lido;
      try {
        lido = await lerPdf(arquivo, (n, total) => { estado.textContent = `Lendo página ${n} de ${total}…`; }, cfg);
      } catch (erro) {
        console.error(erro);
        throw new Error('Não foi possível ler este PDF. Ele pode estar corrompido ou protegido por senha.');
      }
      const envio = await enviarEmPedacos(arquivo, cfg, (pct) => { estado.textContent = `Enviando ${pct}%`; });
      estado.textContent = 'Trocando o arquivo…';
      const form = new FormData();
      form.set('id', envio);
      form.set('tamanho', String(arquivo.size));
      form.set('paginas', String(lido.paginas));
      form.set('textos', JSON.stringify(lido.textos));
      form.set('chamadas', JSON.stringify(lido.sugestao?.chamadas || []));
      form.set('pagina_manchete', String(lido.sugestao?.paginaTitulo || ''));
      if (lido.capa) form.set('capa', lido.capa, 'capa.jpg');
      if (lido.previa) form.set('previa', lido.previa, 'previa.jpg');
      await pedir(`${cfg.base}/${cfg.id}/arquivo`, { method: 'POST', body: form }, cfg);
      location.reload();
    } catch (erro) {
      estado.textContent = erro.message;
      botao.disabled = false;
      campo.disabled = false;
    }
  });
}

// ---------- Lista de edições: refaz de uma vez as que estão sem a imagem do link ----------

const botaoTodas = document.getElementById('refazer-todas');
if (botaoTodas) {
  const estado = document.getElementById('estado-todas');
  botaoTodas.addEventListener('click', async () => {
    botaoTodas.disabled = true;
    const falhas = [];
    for (let i = 0; i < cfg.semImagem.length; i++) {
      const ed = cfg.semImagem[i];
      const rotulo = `Edição de ${ed.data} (${i + 1} de ${cfg.semImagem.length})`;
      try {
        await refazerImagens(ed.id, (t) => { estado.textContent = `${rotulo}: ${t}`; });
      } catch (erro) {
        falhas.push(`${ed.data}: ${erro.message}`);
      }
    }
    if (falhas.length) {
      estado.textContent = `Terminou com ${falhas.length} falha(s). ${falhas.join(' ')}`;
      botaoTodas.disabled = false;
    } else {
      estado.textContent = 'Pronto. Atualizando a página…';
      location.reload();
    }
  });
}

// ---------- Lista de edições: atualizar de uma vez as edições já cadastradas ----------

/** Passa por uma lista de edições, uma de cada vez, e conta o andamento e as falhas. */
async function emSerie(lista, botoes, estado, fazer) {
  botoes.forEach((b) => { b.disabled = true; });
  const falhas = [];
  for (let i = 0; i < lista.length; i++) {
    const ed = lista[i];
    const rotulo = `Edição de ${ed.data} (${i + 1} de ${lista.length})`;
    try {
      await fazer(ed.id, (t) => { estado.textContent = `${rotulo}: ${t}`; });
    } catch (erro) {
      falhas.push(`${ed.data}: ${erro.message}`);
    }
  }
  if (falhas.length) {
    estado.textContent = `Terminou com ${falhas.length} falha(s). ${falhas.join(' ')} Recarregue a página para tentar de novo.`;
  } else {
    estado.textContent = 'Pronto. Atualizando a página…';
    location.reload();
  }
}

const botaoChamadasFaltam = document.getElementById('chamadas-faltam');
const botaoImagensDeNovo = document.getElementById('imagens-de-novo');
if (botaoChamadasFaltam && botaoImagensDeNovo) {
  const estado = document.getElementById('estado-manutencao');
  const botoes = [botaoChamadasFaltam, botaoImagensDeNovo];
  botaoChamadasFaltam.addEventListener('click', () => emSerie(cfg.semChamadas, botoes, estado, lerChamadas));
  botaoImagensDeNovo.addEventListener('click', () => {
    if (!window.confirm(`Gerar de novo a imagem do link das ${cfg.todas.length} edições? Enquadramentos feitos à mão serão substituídos.`)) return;
    emSerie(cfg.todas, botoes, estado, refazerImagens);
  });
}
