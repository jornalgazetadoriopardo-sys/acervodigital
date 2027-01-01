// Painel, página de uma edição e lista de edições:
// refaz a capa e a imagem do link (WhatsApp) e troca o PDF de uma edição.
import * as pdfjs from '../vendor/pdfjs/pdf.min.js';
import { lerPdf, pedir, enviarEmPedacos } from './pdf-envio.js';

const cfg = JSON.parse(document.getElementById('dados-edicao').textContent);

/** Baixa o PDF da edição, redesenha a capa e o recorte largo e manda para o servidor. */
async function refazerImagens(id, dizer) {
  dizer('Baixando o PDF…');
  let resposta;
  try {
    resposta = await fetch(`${cfg.base}/${id}/pdf`, { credentials: 'same-origin' });
  } catch {
    throw new Error('Sem conexão com o servidor.');
  }
  if (!resposta.ok) throw new Error('Não foi possível baixar o PDF desta edição.');
  const dados = new Uint8Array(await resposta.arrayBuffer());
  let lido;
  try {
    lido = await lerPdf(dados, (n, total) => dizer(`Lendo página ${n} de ${total}…`), cfg);
  } catch (erro) {
    console.error(erro);
    throw new Error('Não foi possível ler o PDF desta edição.');
  }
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

// ---------- Enquadramento manual da imagem do link ----------

const PROPORCAO = 630 / 1200; // altura / largura da imagem do link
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
  const quadro = { x: 0, y: 0, l: 1 }; // frações da página: canto e largura

  const alturaDoQuadro = () => (quadro.l * base.width * PROPORCAO) / base.height;
  function ajustar() {
    // A página pode ser mais baixa que o quadro inteiro: a largura encolhe até caber.
    const maxima = Math.min(1, base.height / (base.width * PROPORCAO));
    quadro.l = Math.min(Math.max(quadro.l, 0.2), maxima);
    quadro.x = Math.min(Math.max(quadro.x, 0), 1 - quadro.l);
    quadro.y = Math.min(Math.max(quadro.y, 0), 1 - alturaDoQuadro());
    quadroEl.style.left = `${quadro.x * 100}%`;
    quadroEl.style.top = `${quadro.y * 100}%`;
    quadroEl.style.width = `${quadro.l * 100}%`;
    quadroEl.style.height = `${alturaDoQuadro() * 100}%`;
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
      quadro.x = 0; quadro.y = 0; quadro.l = 1;
      tamanho.value = '100';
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
    const meioY = quadro.y + alturaDoQuadro() / 2;
    quadro.l = Number(tamanho.value) / 100;
    quadro.x = meioX - quadro.l / 2;
    quadro.y = meioY - alturaDoQuadro() / 2;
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
      // Trecho escolhido, em 1200 x 630.
      const vp = pagina.getViewport({ scale: 1200 / (quadro.l * base.width) });
      canvas.width = 1200;
      canvas.height = 630;
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, 1200, 630);
      await pagina.render({ canvasContext: ctx, viewport: vp, transform: [1, 0, 0, 1, -quadro.x * vp.width, -quadro.y * vp.height] }).promise;
      const previa = await paraJpeg(canvas, 0.82);
      canvas.width = 0;
      const form = new FormData();
      form.set('capa', capa, 'capa.jpg');
      form.set('previa', previa, 'previa.jpg');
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
