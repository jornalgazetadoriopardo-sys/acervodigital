// Procura QR codes numa página do PDF e devolve os links que eles guardam.
// A página é desenhada fora da tela num tamanho bom para leitura do código.

const LARGURA_DE_LEITURA = 2000; // pixels; um QR de 2 cm fica com uns 140 px
const PEDACO = 900;              // a página é lida em pedaços que se sobrepõem,
const PASSO = 600;               // para achar códigos pequenos e mais de um por página

let detectorNativo; // undefined = ainda não testado; null = não existe
async function nativo() {
  if (detectorNativo !== undefined) return detectorNativo;
  detectorNativo = null;
  try {
    if ('BarcodeDetector' in window && (await window.BarcodeDetector.getSupportedFormats()).includes('qr_code')) {
      detectorNativo = new window.BarcodeDetector({ formats: ['qr_code'] });
    }
  } catch { /* segue com a leitura própria */ }
  return detectorNativo;
}

let trabalhador = null;
let proximoId = 0;
const esperando = new Map();
function lerPedaco(imagem) {
  if (!trabalhador) {
    trabalhador = new Worker(new URL('./qr-worker.js', import.meta.url));
    trabalhador.onmessage = (ev) => { esperando.get(ev.data.id)?.(ev.data.achado); esperando.delete(ev.data.id); };
    trabalhador.onerror = () => { for (const f of esperando.values()) f(null); esperando.clear(); };
  }
  return new Promise((ok) => {
    const id = ++proximoId;
    esperando.set(id, ok);
    trabalhador.postMessage({ id, dados: imagem.data.buffer, largura: imagem.width, altura: imagem.height }, [imagem.data.buffer]);
  });
}

/** Só links de internet viram botão; outros conteúdos (Wi-Fi, Pix, texto) ficam de fora. */
export function linkDoQr(texto) {
  let t = String(texto || '').trim();
  if (/^www\./i.test(t)) t = 'https://' + t;
  if (!/^https?:\/\//i.test(t)) return null;
  try {
    const u = new URL(t);
    return u.hostname.includes('.') ? u.href : null;
  } catch { return null; }
}

/** Links dos QR codes da página: [{ url, x0, y0, x1, y1 }], posições em fração da página. */
export async function qrDaPagina(pagina) {
  const base = pagina.getViewport({ scale: 1 });
  const vp = pagina.getViewport({ scale: LARGURA_DE_LEITURA / base.width });
  const canvas = document.createElement('canvas');
  canvas.width = Math.floor(vp.width);
  canvas.height = Math.floor(vp.height);
  const ctx = canvas.getContext('2d', { willReadFrequently: true });
  const brutos = [];
  try {
    await pagina.render({ canvasContext: ctx, viewport: vp }).promise;
    const detector = await nativo();
    if (detector) {
      for (const c of await detector.detect(canvas)) {
        const b = c.boundingBox;
        brutos.push({ texto: c.rawValue, x0: b.x, y0: b.y, x1: b.x + b.width, y1: b.y + b.height });
      }
    } else {
      for (let y = 0; y < canvas.height; y += PASSO) {
        for (let x = 0; x < canvas.width; x += PASSO) {
          const l = Math.min(PEDACO, canvas.width - x);
          const a = Math.min(PEDACO, canvas.height - y);
          if (l < 60 || a < 60) continue;
          const r = await lerPedaco(ctx.getImageData(x, y, l, a));
          if (r) brutos.push({ texto: r.texto, x0: r.x0 + x, y0: r.y0 + y, x1: r.x1 + x, y1: r.y1 + y });
        }
      }
    }
  } finally {
    canvas.width = 0; // devolve a memória
    canvas.height = 0;
  }
  const saida = [];
  for (const b of brutos) {
    const url = linkDoQr(b.texto);
    if (!url) continue;
    const q = { url, x0: b.x0 / vp.width, y0: b.y0 / vp.height, x1: b.x1 / vp.width, y1: b.y1 / vp.height };
    // O mesmo código aparece em mais de um pedaço: fica só uma vez.
    const repetido = saida.some((s) => s.url === q.url && Math.abs(s.x0 - q.x0) < 0.03 && Math.abs(s.y0 - q.y0) < 0.03);
    if (!repetido) saida.push(q);
  }
  return saida;
}
