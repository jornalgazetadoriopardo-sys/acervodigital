// Instalar o site como aplicativo e ativar os avisos de novas edições.
// O convite muda conforme o aparelho: instalar (Android e computador), passo a passo (iPhone) ou só ativar avisos.
const cfg = JSON.parse(document.getElementById('dados-app').textContent);
const caixa = document.querySelector('[data-convite]');
const titulo = caixa.querySelector('[data-convite-titulo]');
const apoio = caixa.querySelector('[data-convite-apoio]');
const acao = caixa.querySelector('[data-convite-acao]');
const passos = caixa.querySelector('[data-convite-passos]');
const passosAndroid = caixa.querySelector('[data-convite-passos-android]');
const estado = caixa.querySelector('[data-convite-estado]');
const android = /Android/.test(navigator.userAgent);

const instalado = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
const iphone = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const temPush = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && !!cfg.chave;
let pedidoDeInstalacao = null;
let registro = null;

const guardado = (chave) => { try { return localStorage.getItem(chave); } catch { return null; } };
const guardar = (chave, valor) => { try { localStorage.setItem(chave, valor); } catch { /* sem armazenamento */ } };
const adiado = () => Number(guardado('acervo_convite_adiado') || 0) > Date.now();

function bytesDaChave(texto) {
  const b64 = (texto + '='.repeat((4 - (texto.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
  return Uint8Array.from(atob(b64), (c) => c.charCodeAt(0));
}
const emTexto = (buffer) => btoa(String.fromCharCode(...new Uint8Array(buffer))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

/** Manda a inscrição deste aparelho para o servidor (também quando ela já existia, para manter o cadastro em dia). */
async function registrarInscricao(inscricao) {
  const resposta = await fetch(cfg.inscrever, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      endpoint: inscricao.endpoint,
      p256dh: emTexto(inscricao.getKey('p256dh')),
      auth: emTexto(inscricao.getKey('auth')),
      instalado: instalado ? 1 : 0,
    }),
  });
  if (!resposta.ok) throw new Error('O servidor não aceitou a inscrição.');
  guardar('acervo_avisos_em', String(Date.now()));
}

async function ativarAvisos() {
  estado.textContent = '';
  const permissao = await Notification.requestPermission();
  if (permissao !== 'granted') {
    estado.textContent = permissao === 'denied'
      ? 'Os avisos estão bloqueados neste navegador. Para liberar, toque no cadeado ao lado do endereço e permita as notificações.'
      : 'Sem a sua permissão os avisos não são enviados. Você pode ativar depois.';
    return false;
  }
  try {
    const inscricao = await registro.pushManager.getSubscription()
      || await registro.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytesDaChave(cfg.chave) });
    await registrarInscricao(inscricao);
  } catch (erro) {
    console.error(erro);
    estado.textContent = 'Não foi possível ativar os avisos agora. Tente de novo mais tarde.';
    return false;
  }
  titulo.textContent = 'Avisos ativados';
  apoio.textContent = 'Você vai receber um aviso neste aparelho quando sair uma edição nova.';
  acao.hidden = true;
  caixa.querySelector('[data-convite-fechar]').textContent = 'Fechar';
  return true;
}

/** Decide o que o convite oferece neste aparelho, ou esconde o convite. */
function montar() {
  passos.hidden = true;
  passosAndroid.hidden = true;
  acao.hidden = false;
  const podeAvisar = temPush && registro && Notification.permission === 'default';
  if (pedidoDeInstalacao) {
    titulo.textContent = `Instale o aplicativo da ${cfg.nome}`;
    apoio.textContent = temPush ? 'Abra as edições pela tela inicial e receba um aviso quando sair uma nova.' : 'Abra as edições direto pela tela inicial do aparelho.';
    acao.textContent = 'Instalar o aplicativo';
    acao.onclick = async () => {
      const pedido = pedidoDeInstalacao;
      pedidoDeInstalacao = null;
      pedido.prompt();
      const { outcome } = await pedido.userChoice;
      if (outcome === 'accepted' && podeAvisar) {
        if (!(await ativarAvisos())) montar();
      } else {
        montar();
      }
    };
  } else if (iphone && !instalado) {
    titulo.textContent = `Coloque a ${cfg.nome} na tela inicial`;
    apoio.textContent = 'No iPhone, os avisos de edição nova funcionam depois de instalar o aplicativo.';
    acao.textContent = 'Ver como instalar';
    acao.onclick = () => { passos.hidden = !passos.hidden; };
  } else if (podeAvisar) {
    titulo.textContent = 'Receba um aviso quando sair edição nova';
    apoio.textContent = 'Uma notificação neste aparelho a cada edição publicada. Você pode desligar quando quiser.';
    acao.textContent = 'Ativar avisos';
    acao.onclick = ativarAvisos;
  } else if (android && !instalado) {
    // O navegador não ofereceu a instalação direta: mostra o caminho pelo menu.
    titulo.textContent = `Coloque a ${cfg.nome} na tela inicial`;
    apoio.textContent = 'Abra as edições como um aplicativo, direto pelo ícone.';
    acao.textContent = 'Ver como instalar';
    acao.onclick = () => { passosAndroid.hidden = !passosAndroid.hidden; };
  } else {
    caixa.hidden = true;
    return;
  }
  caixa.hidden = adiado();
}

caixa.querySelector('[data-convite-fechar]').addEventListener('click', () => {
  guardar('acervo_convite_adiado', String(Date.now() + 14 * 86400000));
  caixa.hidden = true;
});

window.addEventListener('beforeinstallprompt', (ev) => {
  ev.preventDefault();
  pedidoDeInstalacao = ev;
  montar();
});
window.addEventListener('appinstalled', () => { pedidoDeInstalacao = null; montar(); });

(async () => {
  if ('serviceWorker' in navigator) {
    try {
      registro = await navigator.serviceWorker.register(cfg.sw, { scope: cfg.escopo });
      // Quem já aceitou os avisos: confirma a inscrição de tempos em tempos (liga o aparelho ao cadastro do leitor).
      if (temPush && Notification.permission === 'granted' && Date.now() - Number(guardado('acervo_avisos_em') || 0) > 86400000) {
        const pronto = await navigator.serviceWorker.ready;
        const inscricao = await pronto.pushManager.getSubscription()
          || await pronto.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytesDaChave(cfg.chave) });
        await registrarInscricao(inscricao);
      }
    } catch (erro) {
      console.error(erro);
    }
  }
  montar();
})();
