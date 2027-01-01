// Lê QR codes fora da tela principal, para não travar a rolagem do leitor.
// Usado só nos navegadores que não têm leitor de QR próprio.
importScripts('../vendor/jsqr/jsQR.js');

self.onmessage = (ev) => {
  const { id, dados, largura, altura } = ev.data;
  let achado = null;
  try {
    const r = jsQR(new Uint8ClampedArray(dados), largura, altura, { inversionAttempts: 'dontInvert' });
    if (r && r.data) {
      const p = r.location;
      const xs = [p.topLeftCorner.x, p.topRightCorner.x, p.bottomLeftCorner.x, p.bottomRightCorner.x];
      const ys = [p.topLeftCorner.y, p.topRightCorner.y, p.bottomLeftCorner.y, p.bottomRightCorner.y];
      achado = { texto: r.data, x0: Math.min(...xs), y0: Math.min(...ys), x1: Math.max(...xs), y1: Math.max(...ys) };
    }
  } catch { /* pedaço sem QR legível */ }
  self.postMessage({ id, achado });
};
