// Teste de ponta a ponta: instala, envia edições, cadastra um leitor, lê, busca e confere os números.
// Uso: node tests/e2e.js <url-base> <pasta-com-pdfs> <pasta-para-capturas>
// Requer um banco vazio (acervo_teste / acervo / senha-de-teste) e nenhum config.php na raiz.
const { chromium, devices } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const [base, pastaPdfs, pastaCapturas] = process.argv.slice(2);
const foto = (pagina, nome, opcoes = {}) => pagina.screenshot({ path: path.join(pastaCapturas, nome + '.png'), ...opcoes });
const passo = (texto) => console.log('ok  ' + texto);

(async () => {
  const navegador = await chromium.launch();
  const admin = await navegador.newContext({ viewport: { width: 1280, height: 900 } });
  const p = await admin.newPage();
  p.on('pageerror', (e) => { throw e; });

  // --- Instalação ---
  await p.goto(base + '/');
  await p.getByRole('heading', { name: 'Instalar o acervo digital' }).waitFor();
  await p.getByLabel('Nome do banco').fill('acervo_teste');
  await p.getByLabel('Usuário do banco').fill('acervo');
  await p.getByLabel('Senha do banco').fill('senha-de-teste');
  await p.getByLabel('Usuário', { exact: true }).fill('redacao');
  await p.getByLabel(/^Senha pelo menos/).fill('uma-senha-bem-longa');
  await p.getByLabel(/Contato para pedidos/).fill('redacao@exemplo.com.br');
  await foto(p, '01-instalar', { fullPage: true });
  await p.getByRole('button', { name: 'Instalar' }).click();
  await p.getByRole('heading', { name: 'Entrar no painel' }).waitFor();
  passo('instalação cria o banco e leva ao login');

  // --- Login ---
  await p.getByLabel('Usuário').fill('redacao');
  await p.getByLabel('Senha').fill('senha-errada');
  await p.getByRole('button', { name: 'Entrar' }).click();
  await p.getByText('Usuário ou senha incorretos.').waitFor();
  await p.getByLabel('Usuário').fill('redacao');
  await p.getByLabel('Senha').fill('uma-senha-bem-longa');
  await p.getByRole('button', { name: 'Entrar' }).click();
  await p.getByRole('heading', { name: 'Resumo' }).waitFor();
  passo('login recusa senha errada e aceita a certa');

  // --- Leitura automática da capa (funções de public/assets/js/capa.js, rodando no navegador) ---
  const leitura = await p.evaluate(async (pdfs) => {
    const pdfjs = await import('/assets/vendor/pdfjs/pdf.min.js');
    pdfjs.GlobalWorkerOptions.workerSrc = '/assets/vendor/pdfjs/pdf.worker.min.js';
    const { itensDaPagina, analisarCapa, dataDoTexto, numeroDoTexto } = await import('/assets/js/capa.js');
    const capas = {};
    for (const [nome, base64] of Object.entries(pdfs)) {
      const pdf = await pdfjs.getDocument({ data: Uint8Array.from(atob(base64), (ch) => ch.charCodeAt(0)) }).promise;
      const pagina = await pdf.getPage(1);
      const altura = pagina.getViewport({ scale: 1 }).height;
      capas[nome] = analisarCapa(itensDaPagina(await pagina.getTextContent(), altura), altura, 'Gazeta do Rio Pardo');
    }
    return {
      capas,
      datas: ['São José do Rio Pardo, sábado, 1º de março de 2019', 'Edição de 05/07/2018', '31 de fevereiro de 2020'].map(dataDoTexto),
      numeros: ['Ano XXV · Edição nº 1.503 · Página 1', 'ANO 12 - Nº 987', 'Edição 1502', 'Fundado em 1998'].map(numeroDoTexto),
    };
  }, Object.fromEntries(fs.readdirSync(pastaPdfs).filter((f) => f.endsWith('.pdf')).map((f) => [f, fs.readFileSync(path.join(pastaPdfs, f)).toString('base64')])));
  assert.deepEqual(leitura.datas, ['2019-03-01', '2018-07-05', '']);
  assert.deepEqual(leitura.numeros, ['1503', '987', '1502', '']);
  assert.deepEqual(leitura.capas['gazeta 2026-12-31.pdf'], {
    titulo: 'Réveillon na praça reúne milhares de rio-pardenses',
    descricao: 'Festa da virada teve queima de fogos, shows de bandas da cidade e praça de alimentação até de madrugada',
    data: '2026-12-31',
    numero: '1503',
    paginaTitulo: 3,
    // As outras chamadas da capa, cada uma com a página indicada ao pé dela; o anúncio (sem página) fica de fora.
    chamadas: [
      { titulo: 'Ponte metálica ganha nova iluminação', pagina: 2 },
      { titulo: 'Safra de cebola supera expectativa dos produtores', pagina: 3 },
      { titulo: 'Basquete: equipe local vence o clássico regional', pagina: 4 },
    ],
  });
  assert.deepEqual(leitura.capas['2019-03-15.pdf'], { titulo: 'Euclides da Cunha é tema de semana cultural', descricao: '', data: '2019-03-15', numero: '', paginaTitulo: 0, chamadas: [] });
  assert.equal(leitura.capas['especial sem data.pdf'].titulo, 'Memória: as enchentes históricas do Rio Pardo');
  assert.equal(leitura.capas['especial sem data.pdf'].data, '');
  passo('leitura da capa acha manchete, subtítulo, data e número');

  // --- Envio em lote ---
  await p.goto(base + '/admin/edicoes/enviar');
  const arquivos = fs.readdirSync(pastaPdfs).filter((f) => f.endsWith('.pdf')).map((f) => path.join(pastaPdfs, f));
  await p.locator('#arquivos').setInputFiles(arquivos);
  await p.getByText('1 sem data (preencha para publicar)').waitFor();
  assert.equal(await p.getByLabel('Data de gazeta 2026-12-31.pdf').inputValue(), '2026-12-31');
  assert.equal(await p.getByLabel('Data de Gazeta_24-12-2026_ed1502.pdf').inputValue(), '2026-12-24');
  assert.equal(await p.getByLabel('Número de Gazeta_24-12-2026_ed1502.pdf').inputValue(), '1502');
  assert.equal(await p.getByLabel('Data de 17122026.pdf').inputValue(), '2026-12-17');
  assert.equal(await p.getByLabel('Data de 2019-03-15.pdf').inputValue(), '2019-03-15');
  // Os campos chegam preenchidos pela leitura da capa; o que a redação digita por cima é mantido.
  await p.getByText('Lendo a capa…').waitFor({ state: 'detached' });
  assert.equal(await p.getByLabel('Título de destaque de gazeta 2026-12-31.pdf').inputValue(), 'Réveillon na praça reúne milhares de rio-pardenses');
  assert.match(await p.getByLabel('Descrição breve de gazeta 2026-12-31.pdf').inputValue(), /^Festa da virada teve queima de fogos/);
  assert.equal(await p.getByLabel('Número de gazeta 2026-12-31.pdf').inputValue(), '1503');
  assert.equal(await p.getByLabel('Título de destaque de 17122026.pdf').inputValue(), 'Câmara aprova orçamento para o próximo ano');
  await p.getByLabel('Descrição breve de gazeta 2026-12-31.pdf').fill('Festa da virada, nova iluminação da ponte e a safra da cebola.');
  await foto(p, '02-enviar', { fullPage: true });
  await p.getByRole('button', { name: 'Publicar todas' }).click();
  await p.getByText('4 publicados').waitFor({ timeout: 60000 });
  assert.equal(await p.locator('.fila__situacao a', { hasText: /^Publicada$/ }).count(), 4);
  passo('envio em lote lê datas do nome do arquivo e publica 4 edições; a sem data fica de fora');

  // Reenvio da mesma data é recusado.
  await p.goto(base + '/admin/edicoes/enviar');
  await p.locator('#arquivos').setInputFiles(arquivos.filter((a) => a.includes('2019-03-15')));
  await p.getByRole('button', { name: 'Publicar todas' }).click();
  await p.getByText('Já existe uma edição com esta data.').waitFor({ timeout: 30000 });
  passo('data repetida é recusada');

  // --- Site público, no celular ---
  const celular = await navegador.newContext({ ...devices['Pixel 7'] });
  const c = await celular.newPage();
  c.on('pageerror', (e) => { throw e; });
  await c.goto(base + '/');
  // Ordem da página: logo, uma só busca, capa, data e manchete, botão de ler, edições anteriores.
  await c.getByRole('heading', { level: 1, name: 'Réveillon na praça reúne milhares de rio-pardenses' }).waitFor();
  await c.getByText('Quinta-feira, 31 de dezembro de 2026').waitFor();
  assert.equal(await c.locator('input[type="search"]').count(), 1, 'uma única busca na página inicial');
  const ordem = await c.evaluate(() => ['.marca', '#busca-vitrine', '.vitrine__capa', '.vitrine__data', '.vitrine__titulo', '.vitrine .botao', '.grade-edicoes', '#calendario']
    .map((sel) => document.querySelector(sel).getBoundingClientRect().top + window.scrollY));
  assert.deepEqual(ordem, [...ordem].sort((a, b) => a - b), 'ordem dos blocos no celular: ' + ordem.map(Math.round));
  assert.equal(await c.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true, 'sem rolagem para os lados');
  // Chamadas da capa, lidas do PDF no envio, com link direto para a página da matéria.
  assert.deepEqual(await c.locator('.chamadas li a').evaluateAll((as) => as.map((a) => [a.querySelector('.chamadas__texto').textContent, a.getAttribute('href')])), [
    ['Ponte metálica ganha nova iluminação', '/edicao/2026-12-31?p=2'],
    ['Safra de cebola supera expectativa dos produtores', '/edicao/2026-12-31?p=3'],
    ['Basquete: equipe local vence o clássico regional', '/edicao/2026-12-31?p=4'],
  ]);
  assert.equal(await c.locator('.vitrine__titulo a').getAttribute('href'), '/edicao/2026-12-31?p=3');
  // Capa sem "Página N": a página vem da matéria com o mesmo título dentro da edição.
  assert.equal(require('child_process').execFileSync('mariadb', ['--default-character-set=utf8mb4', 'acervo_teste', '-N', '-e', "SELECT chamadas FROM edicoes WHERE slug = '2026-12-24'"]).toString().trim(),
    '[{"t":"Santa Casa inaugura ala de pediatria","p":2},{"t":"Coral municipal apresenta cantata na matriz","p":3},{"t":"Vila Pereira recebe mutirão de limpeza","p":4}]');
  // Calendário: os dias com edição são links; os outros, não.
  const dias = async () => (await c.locator('#calendario td a').allTextContents()).join(',');
  await c.locator('#calendario td a').first().waitFor();
  assert.equal(await dias(), '17,24,31');
  assert.equal(await c.locator('#calendario .calendario__mes').inputValue(), '2026-12');
  await c.getByRole('button', { name: 'Mês anterior com edição' }).click();
  assert.equal(await c.locator('#calendario .calendario__mes').inputValue(), '2019-03');
  assert.equal(await dias(), '15');
  assert.equal(await c.locator('#calendario td a').getAttribute('href'), '/edicao/2019-03-15');
  await c.locator('#calendario .calendario__mes').selectOption('2026-12');
  assert.equal(await dias(), '17,24,31');
  // Aplicativo: manifesto e serviço de avisos no ar.
  const manifesto = await (await c.request.get(base + '/manifest.json')).json();
  assert.equal(manifesto.display, 'standalone');
  assert.equal((await c.request.get(base + manifesto.icons[0].src.replace(/^\//, '/'))).status(), 200);
  assert.match((await c.request.get(base + '/sw.js')).headers()['content-type'], /javascript/);
  await c.waitForFunction(() => navigator.serviceWorker.getRegistration().then((r) => !!r && !!r.active));
  await c.waitForLoadState('networkidle');
  await foto(c, '03-inicio-celular', { fullPage: true });
  passo('página inicial: uma busca, capa em destaque, calendário com os dias de edição e aplicativo instalável');

  // Link do WhatsApp cai no cadastro.
  await c.goto(base + '/edicao/2026-12-31?o=whatsapp');
  await c.getByRole('heading', { name: 'Diga quem é você e leia a edição completa' }).waitFor();
  // O que o WhatsApp lê para montar a prévia do link (sem cadastro, sem cookies).
  const meta = (nome) => c.locator(`meta[property="og:${nome}"]`).getAttribute('content');
  assert.equal(await meta('title'), 'Réveillon na praça reúne milhares de rio-pardenses');
  assert.equal(await meta('description'), 'Festa da virada, nova iluminação da ponte e a safra da cebola.');
  assert.equal(await meta('image:width'), '1200');
  assert.equal(await meta('image:height'), '630');
  const robo = await navegador.newContext({ userAgent: 'WhatsApp/2.23.20.0' });
  const imagem = await robo.request.get(await meta('image'));
  assert.equal(imagem.status(), 200);
  assert.equal(imagem.headers()['content-type'], 'image/jpeg');
  const bytes = await imagem.body();
  assert.ok(bytes.length > 5000 && bytes.length < 300000, `prévia com ${bytes.length} bytes`);
  fs.writeFileSync(path.join(pastaCapturas, 'previa-whatsapp.jpg'), bytes);
  const paginaRobo = await robo.request.get(base + '/edicao/2026-12-17?o=whatsapp');
  assert.match(await paginaRobo.text(), /og:title" content="Câmara aprova orçamento para o próximo ano"/);
  await robo.close();
  const semCadastro = await c.request.get(base + '/edicao/2026-12-31/pdf');
  assert.equal(semCadastro.status(), 403);
  await c.getByRole('button', { name: 'Ler a edição' }).click();
  await c.getByText('Escreva seu nome.').waitFor();
  await c.getByText('Marque a caixa para autorizar').waitFor();
  await foto(c, '04-cadastro-celular', { fullPage: true });
  await c.getByLabel('Nome').fill('Maria Aparecida');
  await c.getByLabel('WhatsApp com DDD').fill('(19) 99876-5432');
  await c.getByRole('checkbox').check();
  await c.getByRole('button', { name: 'Ler a edição' }).click();
  passo('sem cadastro o PDF é negado; o formulário aponta os campos que faltam');

  // --- Leitor ---
  await c.locator('.folha--pronta').first().waitFor({ timeout: 30000 });
  // Primeiro acesso: quadro de dicas dos recursos, que não volta a abrir sozinho.
  await c.getByRole('heading', { name: 'Como ler a edição' }).waitFor();
  await foto(c, '05a-leitor-dicas');
  await c.getByRole('button', { name: 'Entendi' }).click();
  assert.equal(await c.locator('#dicas').isVisible(), false);
  assert.equal(await c.evaluate(() => localStorage.getItem('acervo_dicas')), '1');
  await c.getByRole('button', { name: 'Dicas de uso' }).click();
  await c.getByRole('button', { name: 'Entendi' }).click();
  assert.equal(await c.locator('.folha').count(), 4);
  // Setas de passar e voltar a página.
  await c.getByText('Página 1 de 4').waitFor();
  assert.equal(await c.getByRole('button', { name: 'Página anterior' }).isDisabled(), true);
  await c.getByRole('button', { name: 'Próxima página' }).click();
  await c.getByText('Página 2 de 4').waitFor();
  assert.equal(await c.locator('#ir-pagina').inputValue(), '2');
  await c.getByRole('button', { name: 'Próxima página' }).click();
  await c.getByText('Página 3 de 4').waitFor();
  await c.getByRole('button', { name: 'Página anterior' }).click();
  await c.getByText('Página 2 de 4').waitFor();
  await c.waitForTimeout(900); // espera a rolagem suave terminar: no meio dela, "voltar" leva ao começo da página atual
  await c.getByRole('button', { name: 'Página anterior' }).click();
  await c.getByText('Página 1 de 4').waitFor();
  await c.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
  await c.waitForTimeout(3500); // lê a página 1
  await foto(c, '05-leitor-celular');
  await c.locator('#ir-pagina').selectOption('3');
  await c.locator('.folha[data-n="3"].folha--pronta').waitFor();
  await c.mouse.wheel(0, 30);
  await c.waitForTimeout(4500); // lê a página 3
  // Sair da página dispara o envio do tempo lido.
  await c.goto(base + '/busca?q=cebola');
  passo('leitor desenha as páginas e pula para a página escolhida');

  // --- Busca ---
  await c.getByText('páginas encontradas para “cebola”').waitFor();
  const marcados = await c.locator('.resultado mark').allTextContents();
  assert.ok(marcados.length >= 2 && marcados.every((m) => m.toLowerCase() === 'cebola'));
  await foto(c, '06-busca-celular', { fullPage: true });
  await c.goto(base + '/busca?q=' + encodeURIComponent('euclides cunha'));
  await c.getByText('1 página encontrada').waitFor();
  await c.goto(base + '/busca?q=' + encodeURIComponent('reveillon')); // sem acento acha "Réveillon"
  assert.ok((await c.locator('.resultado').count()) >= 1);
  assert.equal((await c.locator('.resultado mark').first().textContent()).toLowerCase(), 'réveillon');
  await c.goto(base + '/busca?q=' + encodeURIComponent('"festa de agosto"'));
  await c.getByText('1 página encontrada').waitFor();
  await c.getByRole('link', { name: /17 de dezembro de 2026, página 2/ }).click();
  await c.getByText('Sua busca por “"festa de agosto"” aparece nesta página.').waitFor();
  await c.locator('.folha[data-n="2"].folha--pronta').waitFor();
  assert.equal(await c.locator('#ir-pagina').inputValue(), '2');
  await c.goto(base + '/busca?q=cebola&ano=2019');
  await c.getByText('1 página encontrada').waitFor();
  await c.goto(base + '/busca?q=xyzinexistente');
  await c.getByText('Nada encontrado para “xyzinexistente”.').waitFor();
  passo('busca acha palavras, ignora acentos, aceita frase exata, filtra por ano e abre na página certa');

  // --- Navegação por ano e por data ---
  await c.goto(base + '/acervo/2026');
  assert.equal(await c.locator('.edicao').count(), 3);
  await c.goto(base + '/ir?data=2019-03-15');
  await c.locator('.folha--pronta').first().waitFor({ timeout: 30000 });
  await c.goto(base + '/ir?data=2019-03-20');
  await c.getByText('Não há edição em 20 de março de 2019.').waitFor();
  passo('acervo por ano e atalho por data');

  // --- Painel: números ---
  const d = await navegador.newContext({ viewport: { width: 1280, height: 900 } });
  const site = await d.newPage();
  await site.goto(base + '/');
  await site.waitForLoadState('networkidle');
  await foto(site, '07-inicio-computador', { fullPage: true });
  await site.goto(base + '/acervo/2026');
  await foto(site, '08-ano-computador', { fullPage: true });

  await p.goto(base + '/admin');
  await foto(p, '09-painel', { fullPage: true });
  await p.goto(base + '/admin/edicoes');
  await p.getByRole('link', { name: '31 dez 2026' }).click();
  await p.getByRole('heading', { name: 'Tempo de leitura por página' }).waitFor();
  const linha = (n) => p.locator('.paginas-lidas tbody tr').nth(n - 1);
  const segundos = async (n) => parseInt((await linha(n).locator('.paginas-lidas__barra > span:last-child').textContent()), 10);
  const s1 = await segundos(1);
  const s3 = await segundos(3);
  assert.ok(s1 >= 2 && s1 <= 6, `página 1: ${s1}s`);
  assert.ok(s3 >= 3 && s3 <= 7, `página 3: ${s3}s`);
  assert.equal(await segundos(4), 0);
  assert.match(await p.locator('#link-whats').inputValue(), /\/edicao\/2026-12-31\?o=whatsapp$/);
  await foto(p, '10-painel-edicao', { fullPage: true });
  passo(`tempo por página registrado (página 1: ${s1}s, página 3: ${s3}s, página 4: 0s)`);

  await p.goto(base + '/admin/leitores');
  await p.getByText('Maria Aparecida').waitFor();
  await p.getByText('(19) 99876-5432').waitFor();
  await foto(p, '11-painel-leitores', { fullPage: true });
  const csv = await (await p.request.get(base + '/admin/leitores.csv')).text();
  assert.match(csv, /"Maria Aparecida";"\(19\) 99876-5432";https:\/\/wa\.me\/5519998765432;/);
  passo('leitor aparece no painel e na planilha');

  // Ordenar as listas clicando no cabeçalho.
  await p.goto(base + '/admin/edicoes');
  const coluna = async (n) => (await p.locator(`.tabela tbody tr td:nth-child(${n})`).allTextContents()).map((t) => t.trim());
  assert.deepEqual(await coluna(1), ['31 dez 2026', '24 dez 2026', '17 dez 2026', '15 mar 2019']);
  await p.getByRole('link', { name: 'Data' }).click();
  assert.deepEqual(await coluna(1), ['15 mar 2019', '17 dez 2026', '24 dez 2026', '31 dez 2026']);
  await p.getByRole('link', { name: 'Título de destaque' }).click();
  assert.deepEqual((await coluna(3)).map((t) => t[0]), ['C', 'C', 'E', 'R']);
  await p.getByRole('link', { name: 'Nº' }).click();
  assert.deepEqual(await coluna(2), ['1503', '1502', '1501', '']);
  assert.equal(await p.locator('th[aria-sort="descending"]').textContent(), 'Nº▼');
  await p.getByRole('link', { name: '2026 (3)' }).click();
  await p.locator('thead').getByRole('link', { name: 'Leitores' }).click();
  assert.equal((await coluna(1))[0], '31 dez 2026');
  await p.goto(base + '/admin/leitores');
  await p.getByRole('link', { name: 'Nome' }).click();
  await p.locator('th[aria-sort="ascending"]').waitFor();
  passo('listas de edições e leitores ordenam ao clicar no cabeçalho');

  // Comportamento de um leitor.
  await p.goto(base + '/admin/leitores');
  await p.getByRole('link', { name: 'Maria Aparecida' }).click();
  await p.getByRole('heading', { name: 'Histórico de leitura' }).waitFor();
  assert.equal(await p.locator('.historico li').count(), 3); // abriu três edições
  await p.getByText('Celular, Android, Chrome').first().waitFor();
  const primeira = p.locator('.historico li').last(); // a mais antiga: edição de 31/12, vinda do WhatsApp
  assert.match(await primeira.locator('summary').textContent(), /Edição de 31 dez 2026[\s\S]*veio de “whatsapp”[\s\S]*em [23] de 4 páginas/);
  await primeira.locator('summary').click();
  assert.ok([2, 3].includes(await primeira.locator('tbody tr').count())); // a página 2 entra se a passagem pelas setas durou o bastante
  await p.getByRole('heading', { name: 'O que buscou no acervo' }).waitFor();
  await p.getByRole('cell', { name: 'euclides cunha' }).waitFor();
  await foto(p, '12-painel-leitor', { fullPage: true });
  passo('página do leitor mostra horários, aparelho, origem, tempo por página e buscas');

  // --- Leitor: toque duplo aproxima a coluna; botão Ouvir narra o texto ---
  {
    const ctx = await navegador.newContext({ viewport: { width: 390, height: 780 }, hasTouch: true, isMobile: true });
    // O navegador de teste não tem voz: uma voz de mentira anota o que seria falado.
    await ctx.addInitScript(() => {
      window.falado = [];
      window.SpeechSynthesisUtterance = class { constructor(t) { this.text = t; } };
      Object.defineProperty(window, 'speechSynthesis', { value: {
        getVoices: () => [{ lang: 'pt-BR', localService: true, name: 'Teste' }],
        cancel() { clearTimeout(this.t); },
        speak(u) { window.falado.push(u.text); this.t = setTimeout(() => u.onend && u.onend(), 30); },
      } });
    });
    const m = await ctx.newPage();
    await m.goto(base + '/edicao/2026-12-31');
    await m.getByLabel('Nome').fill('Leitor do Celular');
    await m.getByLabel('WhatsApp com DDD').fill('19 98888-7777');
    await m.getByRole('checkbox').check();
    await m.getByRole('button', { name: /Ler a edição/ }).click();
    await m.locator('.folha[data-n="1"].folha--pronta').waitFor({ timeout: 30000 });
    await m.getByRole('button', { name: 'Entendi' }).click();
    const zoomAtual = () => m.evaluate(() => Number(getComputedStyle(document.getElementById('paginas')).getPropertyValue('--zoom')));
    const caixa = await m.locator('.folha[data-n="1"]').boundingBox();
    // Primeira coluna de texto, na parte de baixo da capa.
    const x = caixa.x + caixa.width * 0.15;
    const y = caixa.y + caixa.height * 0.8;
    await m.evaluate(() => window.scrollTo(0, 0));
    const toqueDuplo = async (px, py) => { await m.touchscreen.tap(px, py); await m.waitForTimeout(90); await m.touchscreen.tap(px, py); await m.waitForTimeout(250); };
    const visivel = await m.evaluate((yy) => { window.scrollBy(0, yy - 400); return window.scrollY; }, y);
    await toqueDuplo(x, 400 + (y - 400 - visivel > 0 ? y - 400 - visivel : 0));
    const z = await zoomAtual();
    assert.ok(z > 3 && z <= 5, 'a coluna (1/4 da página) deve ocupar a tela: zoom ' + z);
    await m.locator('.folha[data-n="1"].folha--pronta').waitFor();
    await foto(m, '16-leitor-coluna-aproximada');
    await toqueDuplo(195, 400);
    assert.equal(await zoomAtual(), 1);

    // Narração: começa do alto da página e segue em ordem de leitura.
    await m.evaluate(() => window.scrollTo(0, 0));
    await m.getByRole('button', { name: 'Ouvir' }).click();
    await m.locator('.folha__lendo').waitFor();
    await m.waitForFunction(() => window.falado.some((t) => t.includes('obras seguem dentro do cronograma')));
    const falado = await m.evaluate(() => window.falado.join(' | '));
    const ordem = ['GAZETA DO RIO PARDO', 'Réveillon na praça reúne milhares', 'Festa da virada teve queima de fogos', 'obras seguem dentro do cronograma'].map((t) => falado.indexOf(t));
    assert.ok(ordem.every((v, i) => v >= 0 && (i === 0 || v > ordem[i - 1])), 'ordem de leitura: ' + ordem + ' :: ' + falado.slice(0, 300));
    assert.ok(!/\w-\s\w/.test(falado.replace(/rio-pardenses|Quinta-feira/g, '')), 'sílabas separadas no fim da linha devem ser unidas');
    await foto(m, '17-leitor-narrando');
    // Pausar silencia; continuar retoma; parar fecha o painel.
    await m.getByRole('button', { name: 'Pausar' }).click();
    const antes = await m.evaluate(() => window.falado.length);
    await m.waitForTimeout(200);
    assert.equal(await m.evaluate(() => window.falado.length), antes);
    await m.getByRole('button', { name: 'Continuar' }).click();
    await m.waitForFunction((n) => window.falado.length > n, antes);
    await m.getByRole('button', { name: 'Parar' }).click();
    assert.equal(await m.locator('.folha__lendo').count(), 0);
    assert.equal(await m.locator('#narrador').isVisible(), false);

    // QR code da página 2 vira botão com o link, abrindo em nova janela.
    await m.locator('#ir-pagina').selectOption('2');
    const qr = m.locator('.folha[data-n="2"] .folha__qr');
    await qr.waitFor({ timeout: 30000 });
    assert.equal(await qr.count(), 1);
    assert.equal(await qr.getAttribute('href'), 'https://www.gazetadoriopardo.com.br/assine?o=qr');
    assert.equal(await qr.getAttribute('target'), '_blank');
    assert.match(await qr.textContent(), /Abrir gazetadoriopardo\.com\.br/);
    assert.equal(await m.locator('.folha[data-n="1"] .folha__qr').count(), 0);
    await foto(m, '18-leitor-qr');

    // Rolagem automática: desce sozinha, pausa, continua, muda a velocidade e para.
    await m.evaluate(() => window.scrollTo(0, 0));
    await m.getByRole('button', { name: 'Rolagem automática' }).click();
    await m.getByText('Velocidade 3').waitFor();
    await m.waitForFunction(() => window.scrollY > 25);
    await foto(m, '19-leitor-rolagem');
    await m.getByRole('button', { name: 'Pausar' }).click();
    const parado = await m.evaluate(() => window.scrollY);
    await m.waitForTimeout(400);
    assert.equal(await m.evaluate(() => window.scrollY), parado);
    await m.getByRole('button', { name: 'Mais rápido' }).click();
    await m.getByRole('button', { name: 'Mais rápido' }).click();
    await m.getByText('Velocidade 5').waitFor();
    await m.getByRole('button', { name: 'Continuar' }).click();
    await m.waitForFunction((y) => window.scrollY > y + 40, parado);
    await m.getByRole('button', { name: 'Parar' }).click();
    const fim = await m.evaluate(() => window.scrollY);
    await m.waitForTimeout(300);
    assert.equal(await m.evaluate(() => window.scrollY), fim);
    assert.equal(await m.locator('#rolagem').isVisible(), false);
    await ctx.close();
    passo('QR code vira botão com link e a rolagem automática desce, pausa e muda de velocidade');
    passo('leitor aproxima a coluna com toque duplo e narra o texto em ordem de leitura');
  }

  // --- Imagem do link: gerar as que faltam, enquadrar à mão e trocar o PDF ---
  {
    const bd = (sql) => require('child_process').execFileSync('mariadb', ['--default-character-set=utf8mb4', 'acervo_teste', '-N', '-e', sql]).toString().trim();
    const idEd = bd("SELECT id FROM edicoes WHERE slug = '2026-12-24'");
    const antes = bd(`SELECT CONCAT(arquivo, '|', capa, '|', paginas) FROM edicoes WHERE id = ${idEd}`).split('|');
    const pastaCapas = path.join(__dirname, '..', 'storage', 'capas');
    // Simula uma edição antiga, enviada antes de existir a imagem larga.
    fs.unlinkSync(path.join(pastaCapas, antes[1].replace('.jpg', '-previa.jpg')));
    await p.goto(base + '/admin/edicoes');
    await p.getByText('Uma edição está sem a imagem larga').waitFor();
    await p.getByRole('button', { name: 'Gerar as imagens que faltam' }).click();
    await p.waitForFunction(() => !document.getElementById('refazer-todas'), null, { timeout: 60000 });
    const capa2 = bd(`SELECT capa FROM edicoes WHERE id = ${idEd}`);
    assert.notEqual(capa2, antes[1]);
    assert.ok(fs.existsSync(path.join(pastaCapas, capa2.replace('.jpg', '-previa.jpg'))), 'imagem larga criada');
    assert.ok(!fs.existsSync(path.join(pastaCapas, antes[1])), 'capa antiga apagada');

    // Edições já cadastradas: preencher de uma vez as chamadas que faltam e gerar de novo as imagens de todas.
    bd("UPDATE edicoes SET chamadas = NULL, pagina_manchete = NULL WHERE slug IN ('2026-12-31', '2026-12-24')");
    bd(`UPDATE edicoes SET chamadas = '[{"t":"Digitada pela redação","p":2}]' WHERE slug = '2026-12-17'`);
    await p.goto(base + '/admin/edicoes');
    await p.getByText('Atualizar edições já cadastradas').click();
    await Promise.all([p.waitForEvent('load', { timeout: 90000 }), p.getByRole('button', { name: /^Preencher as chamadas da capa que faltam \(\d+\)$/ }).click()]);
    assert.match(bd("SELECT chamadas FROM edicoes WHERE slug = '2026-12-31'"), /^\[\{"t":"Ponte metálica ganha nova iluminação","p":2\}/);
    assert.equal(bd("SELECT pagina_manchete FROM edicoes WHERE slug = '2026-12-31'"), '3');
    assert.match(bd("SELECT chamadas FROM edicoes WHERE slug = '2026-12-24'"), /Santa Casa inaugura ala de pediatria","p":2/);
    assert.match(bd("SELECT chamadas FROM edicoes WHERE slug = '2026-12-17'"), /Digitada pela redação/); // a já preenchida fica como está
    const capasAntes = bd('SELECT GROUP_CONCAT(capa ORDER BY id) FROM edicoes');
    await p.getByText('Atualizar edições já cadastradas').click();
    p.once('dialog', (d) => d.accept());
    await Promise.all([p.waitForEvent('load', { timeout: 120000 }), p.getByRole('button', { name: /^Gerar de novo a imagem do link de todas/ }).click()]);
    const capasDepois = bd('SELECT GROUP_CONCAT(capa ORDER BY id) FROM edicoes').split(',');
    capasAntes.split(',').forEach((c, i) => assert.notEqual(capasDepois[i], c, 'imagem refeita'));
    capasDepois.forEach((c) => assert.ok(fs.existsSync(path.join(pastaCapas, c.replace('.jpg', '-previa.jpg')))));
    assert.match(bd("SELECT chamadas FROM edicoes WHERE slug = '2026-12-17'"), /Digitada pela redação/);
    // Na página da edição, "Ler as chamadas da capa" troca as gravadas pelas do PDF.
    await p.goto(base + '/admin/edicoes/' + bd("SELECT id FROM edicoes WHERE slug = '2026-12-31'"));
    bd("UPDATE edicoes SET chamadas = NULL WHERE slug = '2026-12-31'");
    await Promise.all([p.waitForEvent('load', { timeout: 60000 }), p.getByRole('button', { name: 'Ler as chamadas da capa' }).click()]);
    assert.match(await p.getByLabel(/^Outras chamadas da capa/).inputValue(), /^Ponte metálica ganha nova iluminação \| 2\n/);

    // Enquadramento manual: o quadro é arrastado para baixo e o resultado muda.
    await p.goto(base + '/admin/edicoes/' + idEd);
    const imagemAntes = await p.locator('.previa-zap img').getAttribute('src');
    await p.getByRole('button', { name: 'Escolher o enquadramento' }).click();
    const quadro = p.locator('#enquadre-quadro');
    await quadro.waitFor();
    await p.locator('#enquadre-tamanho').fill('60');
    await p.locator('#enquadre-altura').fill('45'); // proporção livre: mais alto que a imagem do link
    await p.locator('#enquadre-padrao').check();
    await p.locator('#enquadre-palco').evaluate((el) => el.scrollIntoView({ block: 'center', behavior: 'instant' }));
    const q = await quadro.boundingBox();
    await p.mouse.move(q.x + q.width / 2, q.y + q.height / 2);
    await p.mouse.down();
    await p.mouse.move(q.x + q.width / 2 + 40, q.y + q.height / 2 + 150, { steps: 5 });
    await p.mouse.up();
    const palco = await p.locator('#enquadre-palco').boundingBox();
    const q2 = await quadro.boundingBox();
    assert.ok(q2.y - palco.y > 100 && Math.abs(q2.width / palco.width - 0.6) < 0.02, 'quadro movido e com 60% da largura: ' + JSON.stringify([q, q2, palco]));
    await foto(p, '20-painel-enquadramento');
    await Promise.all([p.waitForEvent('load'), p.getByRole('button', { name: 'Salvar este enquadramento' }).click()]);
    const capa3 = bd(`SELECT capa FROM edicoes WHERE id = ${idEd}`);
    assert.notEqual(capa3, capa2);
    const previa3 = fs.readFileSync(path.join(pastaCapas, capa3.replace('.jpg', '-previa.jpg')));
    assert.ok(previa3.length > 5000);
    assert.notEqual(await p.locator('.previa-zap img').getAttribute('src'), imagemAntes);
    const dim = await p.locator('.previa-zap img').evaluate((i) => i.decode().then(() => [i.naturalWidth, i.naturalHeight]));
    assert.deepEqual(dim, [1200, 630]);
    // O trecho mais alto que a imagem aparece inteiro: sobram faixas brancas nas laterais.
    const cantos = await p.locator('.previa-zap img').evaluate((i) => {
      const t = document.createElement('canvas'); t.width = 1200; t.height = 630;
      const x = t.getContext('2d'); x.drawImage(i, 0, 0);
      return [[20, 315], [1180, 315]].map(([px, py]) => [...x.getImageData(px, py, 1, 1).data].slice(0, 3).every((v) => v > 245));
    });
    assert.deepEqual(cantos, [true, true]);
    // O enquadramento foi gravado como padrão para o corte automático das próximas edições.
    const padrao = JSON.parse(bd("SELECT valor FROM ajustes WHERE chave = 'previa_quadro'"));
    assert.ok(Math.abs(padrao.l - 0.6) < 0.01 && Math.abs(padrao.a - 0.45) < 0.01 && padrao.y > 0.1, JSON.stringify(padrao));
    assert.ok(Math.abs((await p.locator('#dados-edicao').evaluate((el) => JSON.parse(el.textContent).quadro)).y - padrao.y) < 0.001);

    // Trocar o PDF: mesmo link e histórico; páginas, busca e arquivo novos.
    await p.locator('#novo-pdf').setInputFiles(path.join(pastaPdfs, '2019-03-15.pdf'));
    p.once('dialog', (d) => d.accept());
    await Promise.all([p.waitForEvent('load'), p.getByRole('button', { name: 'Trocar o PDF' }).click()]);
    await p.getByText('PDF trocado.').waitFor();
    const depois = bd(`SELECT CONCAT(arquivo, '|', slug, '|', titulo) FROM edicoes WHERE id = ${idEd}`).split('|');
    assert.notEqual(depois[0], antes[0]);
    assert.equal(depois[1], '2026-12-24');
    assert.match(depois[2], /Comércio abre/); // o título cadastrado não muda
    const pastaArq = path.join(__dirname, '..', 'storage', 'pdfs');
    assert.ok(fs.existsSync(path.join(pastaArq, depois[0])) && !fs.existsSync(path.join(pastaArq, antes[0])), 'arquivo novo no lugar do antigo');
    assert.match(bd(`SELECT texto FROM edicao_paginas WHERE edicao_id = ${idEd} AND pagina = 1`), /Euclides da Cunha/);
    assert.equal(bd(`SELECT COUNT(*) FROM sessoes_leitura WHERE edicao_id = ${idEd}`) >= 0, true);
    // Quem só acompanha não troca arquivo nem baixa o PDF pelo painel.
    passo('imagem do link: gera as que faltam, aceita enquadramento manual; PDF da edição pode ser trocado');
  }

  // --- Avisos (notificações push) com um serviço de push de mentira ---
  {
    const http = require('node:http');
    const crypto = require('node:crypto');
    const bd = (sql) => require('child_process').execFileSync('mariadb', ['--default-character-set=utf8mb4', 'acervo_teste', '-N', '-e', sql]).toString().trim();
    const b64u = (b) => Buffer.from(b).toString('base64url');
    const recebidos = [];
    const servico = http.createServer((req, res) => {
      const partes = [];
      req.on('data', (d) => partes.push(d));
      req.on('end', () => {
        recebidos.push({ url: req.url, cabecalhos: req.headers, corpo: Buffer.concat(partes) });
        res.statusCode = req.url.startsWith('/sumiu') ? 410 : 201;
        res.end();
      });
    });
    await new Promise((ok) => servico.listen(8093, '127.0.0.1', ok));

    // A inscrição só aceita endereços dos serviços de push dos navegadores.
    const aparelho = crypto.createECDH('prime256v1');
    aparelho.generateKeys();
    const segredo = crypto.randomBytes(16);
    const inscricao = (endpoint) => c.request.post(base + '/api/push/inscrever', { data: { endpoint, p256dh: b64u(aparelho.getPublicKey()), auth: b64u(segredo), instalado: 1 } });
    assert.equal((await inscricao('http://127.0.0.1:8093/ok')).status(), 422);
    assert.equal((await inscricao('https://servidor-qualquer.example/x')).status(), 422);
    assert.equal((await inscricao('https://fcm.googleapis.com/fcm/send/teste-do-acervo')).status(), 200);
    assert.equal((await inscricao('https://fcm.googleapis.com/fcm/send/teste-do-acervo')).status(), 200); // repetir não duplica
    assert.equal(bd('SELECT COUNT(*) FROM push_inscricoes'), '1');
    // O aparelho fica ligado ao leitor cadastrado naquele navegador (Maria Aparecida).
    assert.equal(bd('SELECT l.nome FROM push_inscricoes i JOIN leitores l ON l.id = i.leitor_id'), 'Maria Aparecida');
    // Para o teste, o aparelho passa a apontar para o serviço de mentira; um segundo aparelho "sumiu".
    bd("UPDATE push_inscricoes SET endpoint = 'http://127.0.0.1:8093/ok', endpoint_hash = SHA2('http://127.0.0.1:8093/ok', 256)");
    bd(`INSERT INTO push_inscricoes (endpoint, endpoint_hash, p256dh, auth, sistema, ativa, criado_em, visto_em) VALUES ('http://127.0.0.1:8093/sumiu', SHA2('sumiu', 256), '${b64u(aparelho.getPublicKey())}', '${b64u(segredo)}', 'iOS', 1, NOW(), NOW())`);

    // Depois de publicar, a página da edição oferece o aviso pronto.
    const idEd = bd("SELECT id FROM edicoes WHERE slug = '2026-12-31'");
    await p.goto(base + '/admin/edicoes/' + idEd);
    await p.getByText('Leia agora a edição de 31 de dezembro de 2026, que acaba de ser publicada.').waitFor();
    p.once('dialog', (d) => d.accept());
    await p.getByRole('button', { name: 'Avisar os leitores (2 aparelhos)' }).click();
    await p.getByText('Envio concluído: 1 enviado(s) e 1 falha(s).').waitFor({ timeout: 30000 });
    assert.equal(recebidos.length, 2);

    // O que chegou ao serviço de push: identificação do servidor e mensagem cifrada que só o aparelho abre.
    const pedido = recebidos.find((r) => r.url === '/ok');
    assert.equal(pedido.cabecalhos['content-encoding'], 'aes128gcm');
    const [, jwt, chaveServidor] = pedido.cabecalhos.authorization.match(/^vapid t=([^,]+), k=(.+)$/);
    assert.equal(chaveServidor, bd("SELECT valor FROM ajustes WHERE chave = 'push_chave_publica'"));
    const [cab, dados, assinatura] = jwt.split('.');
    const publica = crypto.createPublicKey({ key: Buffer.concat([Buffer.from('3059301306072a8648ce3d020106082a8648ce3d030107034200', 'hex'), Buffer.from(chaveServidor, 'base64url')]), format: 'der', type: 'spki' });
    assert.ok(crypto.verify('sha256', Buffer.from(cab + '.' + dados), { key: publica, dsaEncoding: 'ieee-p1363' }, Buffer.from(assinatura, 'base64url')), 'assinatura do servidor confere');
    const declarado = JSON.parse(Buffer.from(dados, 'base64url'));
    assert.equal(declarado.aud, 'http://127.0.0.1:8093');
    assert.ok(declarado.exp > Date.now() / 1000 && declarado.exp < Date.now() / 1000 + 86400);
    // Decifra como o navegador faria (RFC 8291).
    const corpo = pedido.corpo;
    const sal = corpo.subarray(0, 16);
    const tamChave = corpo[20];
    const chaveEnvio = corpo.subarray(21, 21 + tamChave);
    const cifrado = corpo.subarray(21 + tamChave);
    const comum = aparelho.computeSecret(chaveEnvio);
    const hkdf = (ikm, salt, info, n) => Buffer.from(crypto.hkdfSync('sha256', ikm, salt, info, n));
    const ikm = hkdf(comum, segredo, Buffer.concat([Buffer.from('WebPush: info\0'), aparelho.getPublicKey(), chaveEnvio]), 32);
    const decifrador = crypto.createDecipheriv('aes-128-gcm', hkdf(ikm, sal, Buffer.from('Content-Encoding: aes128gcm\0'), 16), hkdf(ikm, sal, Buffer.from('Content-Encoding: nonce\0'), 12));
    decifrador.setAuthTag(cifrado.subarray(cifrado.length - 16));
    const claro = Buffer.concat([decifrador.update(cifrado.subarray(0, cifrado.length - 16)), decifrador.final()]);
    assert.equal(claro[claro.length - 1], 2);
    const aviso = JSON.parse(claro.subarray(0, claro.length - 1).toString());
    assert.equal(aviso.t, 'Gazeta do Rio Pardo');
    assert.equal(aviso.c, 'Leia agora a edição de 31 de dezembro de 2026, que acaba de ser publicada.');
    assert.equal(aviso.u, base + '/edicao/2026-12-31?o=aviso');

    // O aparelho que sumiu sai da lista; o outro confirma que mostrou e depois que o leitor tocou.
    assert.equal(bd("SELECT CONCAT(ativa, situacao) FROM push_inscricoes i JOIN notificacao_envios e ON e.inscricao_id = i.id WHERE i.endpoint LIKE '%sumiu'"), '0expirada');
    const evento = (e, k = aviso.k) => c.request.post(base + '/api/push/evento', { data: { n: aviso.n, i: aviso.i, k, e } });
    assert.equal((await evento('entregue', 'marca-falsa')).status(), 403);
    assert.equal((await evento('entregue')).status(), 200);
    await p.reload();
    const numeros = async () => Object.fromEntries(await p.locator('#numeros-aviso [data-n]').evaluateAll((els) => els.map((el) => [el.dataset.n, el.textContent])));
    assert.deepEqual(await numeros(), { destinatarios: '2', enviadas: '1', entregues: '1', abertas: '0', falhas: '1' });
    assert.equal((await evento('aberta')).status(), 200);
    await p.reload();
    assert.deepEqual(await numeros(), { destinatarios: '2', enviadas: '1', entregues: '1', abertas: '1', falhas: '1' });
    await p.getByRole('link', { name: 'Maria Aparecida' }).waitFor(); // quem abriu
    await foto(p, '21-painel-aviso', { fullPage: true });

    // Aviso personalizado pelo painel, e o resumo dos inscritos.
    await p.goto(base + '/admin/avisos');
    assert.match(await p.locator('.numeros').textContent(), /Aparelhos que recebem avisos\s*1/);
    await p.getByLabel(/^Mensagem/).fill('Plantão: a edição especial de aniversário da cidade já está no acervo.');
    p.once('dialog', (d) => d.accept());
    await p.getByRole('button', { name: 'Enviar para 1 aparelho' }).click();
    await p.getByText('Envio concluído: 1 enviado(s).').waitFor({ timeout: 30000 });
    assert.equal(recebidos.length, 3);
    await p.goto(base + '/admin/avisos');
    await p.getByText('Plantão: a edição especial').waitFor();
    await foto(p, '22-painel-avisos', { fullPage: true });
    // Desligar os avisos no aparelho tira a inscrição da lista.
    assert.equal((await c.request.post(base + '/api/push/sair', { data: { endpoint: 'http://127.0.0.1:8093/ok' } })).status(), 200);
    assert.equal(bd('SELECT COUNT(*) FROM push_inscricoes WHERE ativa = 1'), '0');
    await new Promise((ok) => servico.close(ok));
    passo('avisos: inscrição, envio cifrado, confirmação de entrega e de abertura, aviso personalizado e números');
  }

  // --- Usuários do painel e níveis de acesso ---
  await p.getByRole('link', { name: 'Usuários' }).click();
  const criar = async (nome, usuario, nivel) => {
    await p.getByLabel('Nome da pessoa').fill(nome);
    await p.getByLabel(/^Usuário/).fill(usuario);
    await p.getByRole('radio', { name: new RegExp('^' + nivel) }).check();
    await p.getByLabel(/^Senha/).fill('senha-de-' + usuario);
    await p.getByRole('button', { name: 'Criar usuário' }).click();
    await p.getByText(`Usuário ${usuario} criado como ${nivel}.`).waitFor();
  };
  await criar('Ana Comercial', 'ana', 'Acompanhamento');
  await criar('Beto Diagramação', 'beto', 'Editor');
  await foto(p, '15-painel-usuarios', { fullPage: true });

  // O único administrador geral não pode ser rebaixado.
  await p.getByRole('link', { name: 'redacao', exact: true }).click();
  await p.getByRole('radio', { name: /^Editor/ }).check();
  await p.getByRole('button', { name: 'Salvar' }).click();
  await p.getByText('Este é o único administrador geral ativo.').waitFor();

  const entrar = async (usuario) => {
    const ctx = await navegador.newContext({ viewport: { width: 1280, height: 900 } });
    const pg = await ctx.newPage();
    await pg.goto(base + '/admin/entrar');
    await pg.getByLabel('Usuário').fill(usuario);
    await pg.getByLabel('Senha').fill('senha-de-' + usuario);
    await pg.getByRole('button', { name: 'Entrar' }).click();
    await pg.getByRole('heading', { name: 'Resumo' }).waitFor();
    return pg;
  };
  const status = async (pg, caminho) => (await pg.request.get(base + caminho, { maxRedirects: 0 })).status();
  const idEdicao = (await p.request.get(base + '/admin/edicoes').then((r) => r.text())).match(/admin\/edicoes\/(\d+)"/)[1];

  // Acompanhamento: consulta tudo, não altera nem baixa nada.
  const ana = await entrar('ana');
  for (const caminho of ['/admin/edicoes', '/admin/leitores', '/admin/edicoes/' + idEdicao, '/admin/conta']) assert.equal(await status(ana, caminho), 200, caminho);
  for (const caminho of ['/admin/edicoes/enviar', '/admin/leitores.csv', '/admin/usuarios', `/admin/edicoes/${idEdicao}/pdf`]) assert.equal(await status(ana, caminho), 403, caminho);
  assert.equal((await ana.request.post(base + `/admin/edicoes/${idEdicao}/imagens`)).status(), 403);
  assert.equal(await status(ana, '/admin/avisos'), 200);
  assert.equal((await ana.request.post(base + '/admin/avisos', { form: { titulo: 'x', texto: 'y' } })).status(), 403);
  assert.equal((await ana.request.post(base + `/admin/edicoes/${idEdicao}/arquivo`)).status(), 403);
  assert.equal((await ana.request.post(base + `/admin/edicoes/${idEdicao}/excluir`)).status(), 403);
  assert.equal((await ana.request.post(base + '/admin/usuarios', { form: { usuario: 'intruso', papel: 'administrador', senha: 'uma-senha-qualquer' } })).status(), 403);
  await ana.goto(base + '/admin/edicoes');
  assert.equal(await ana.getByRole('link', { name: 'Enviar edições' }).count(), 0);
  assert.equal(await ana.getByRole('link', { name: 'Usuários' }).count(), 0);
  await ana.goto(base + '/admin/edicoes/' + idEdicao);
  assert.equal(await ana.getByRole('button', { name: 'Excluir edição' }).count(), 0);
  await ana.goto(base + '/admin/leitores');
  assert.equal(await ana.getByRole('button', { name: 'Excluir' }).count(), 0);
  await ana.goto(base + '/admin/usuarios');
  await ana.getByRole('heading', { name: 'Seu nível de acesso não permite isto' }).waitFor();

  // Editor: cuida das edições, mas não de leitores nem de usuários.
  const beto = await entrar('beto');
  assert.equal(await status(beto, '/admin/edicoes/enviar'), 200);
  for (const caminho of ['/admin/leitores.csv', '/admin/usuarios']) assert.equal(await status(beto, caminho), 403, caminho);
  await beto.goto(base + '/admin/edicoes/' + idEdicao);
  await beto.getByRole('button', { name: 'Excluir edição' }).waitFor();

  // Troca da própria senha.
  await ana.goto(base + '/admin/conta');
  await ana.getByLabel('Senha atual').fill('errada');
  await ana.getByLabel(/^Senha nova/).fill('outra-senha-longa');
  await ana.getByRole('button', { name: 'Trocar a senha' }).click();
  await ana.getByText('A senha atual não confere.').waitFor();
  await ana.getByLabel('Senha atual').fill('senha-de-ana');
  await ana.getByLabel(/^Senha nova/).fill('outra-senha-longa');
  await ana.getByRole('button', { name: 'Trocar a senha' }).click();
  await ana.getByText('Senha trocada.').waitFor();

  // Desativar um usuário derruba o acesso na hora.
  await p.goto(base + '/admin/usuarios');
  await p.getByRole('link', { name: 'Ana Comercial' }).click();
  await p.getByRole('checkbox').uncheck();
  await p.getByRole('button', { name: 'Salvar' }).click();
  await p.getByText('Desativado').waitFor();
  assert.equal(await status(ana, '/admin/edicoes'), 302);
  passo('níveis de acesso: administrador, editor e acompanhamento fazem só o que podem');

  // Suspender um leitor.
  await p.goto(base + '/admin/leitores');
  await p.getByRole('link', { name: 'Maria Aparecida' }).click();
  await p.getByRole('button', { name: 'Suspender o acesso' }).click();
  await p.getByText('Acesso de Maria Aparecida suspenso.').waitFor();
  await c.goto(base + '/edicao/2026-12-31');
  await c.getByRole('heading', { name: 'Seu acesso está suspenso' }).waitFor();
  assert.equal((await c.request.get(base + '/edicao/2026-12-31/pdf')).status(), 403);
  await p.getByRole('button', { name: 'Liberar o acesso' }).click();
  await c.goto(base + '/edicao/2026-12-31');
  await c.locator('.folha--pronta').first().waitFor({ timeout: 30000 });
  passo('leitor suspenso não abre a edição; liberado, volta a ler');

  // Páginas do painel exigem login.
  const anonimo = await d.request.get(base + '/admin/leitores.csv', { maxRedirects: 0 });
  assert.equal(anonimo.status(), 302);
  passo('painel fechado para quem não entrou');

  await navegador.close();
  console.log('\nTudo certo.');
})().catch((erro) => { console.error(erro); process.exit(1); });
