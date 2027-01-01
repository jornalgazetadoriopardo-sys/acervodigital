// Página de um aviso: envia em lotes pequenos (para caber no tempo da hospedagem) e mostra o andamento.
const cfg = JSON.parse(document.getElementById('dados-aviso').textContent);
const andamento = document.getElementById('andamento');
const botao = document.getElementById('continuar-envio');
const numero = (n) => Number(n).toLocaleString('pt-BR');

async function enviar() {
  if (botao) botao.hidden = true;
  andamento.hidden = false;
  let falhasSeguidas = 0;
  for (;;) {
    let n;
    try {
      const r = await fetch(cfg.enviar, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF': cfg.csrf } });
      if (!r.ok) throw new Error((await r.json().catch(() => ({}))).erro || `erro ${r.status}`);
      n = await r.json();
      falhasSeguidas = 0;
    } catch (erro) {
      if (++falhasSeguidas >= 3) {
        andamento.textContent = `O envio parou (${erro.message}). Recarregue a página e toque em "Continuar o envio".`;
        andamento.classList.add('aviso--erro');
        return;
      }
      await new Promise((ok) => setTimeout(ok, 2000));
      continue;
    }
    for (const el of document.querySelectorAll('#numeros-aviso [data-n]')) el.textContent = numero(n[el.dataset.n]);
    if (n.pendentes > 0) {
      andamento.textContent = `Enviando… ${numero(n.destinatarios - n.pendentes)} de ${numero(n.destinatarios)} aparelhos. Mantenha esta página aberta.`;
    } else {
      andamento.textContent = `Envio concluído: ${numero(n.enviadas)} enviado(s)${n.falhas ? ` e ${numero(n.falhas)} falha(s)` : ''}.${n.motivo ? ` Motivo da falha: ${n.motivo}` : ''}`;
      return;
    }
  }
}

if (botao) botao.addEventListener('click', enviar);
// Aviso recém-criado: começa a enviar sozinho.
if (cfg.pendentes > 0 && cfg.automatico) enviar();
