# Acervo Digital da Gazeta do Rio Pardo — mapeamento

## O problema

Hoje a edição digital circula como arquivo no WhatsApp. O jornal não sabe quantas
pessoas leem, quem são, nem quais páginas prendem a atenção. As edições antigas
(PDFs desde 2017) não estão disponíveis para consulta.

## O que o sistema faz

| Necessidade | Como foi resolvida |
|---|---|
| Distribuir por link no WhatsApp | Cada edição tem um endereço próprio (`/edicao/2026-12-31`). O painel gera o link com a marcação `?o=whatsapp` e a capa aparece na prévia da mensagem. |
| Saber quem lê | Antes de abrir uma edição o leitor informa nome e WhatsApp (e-mail opcional) e autoriza o uso dos dados. É pedido uma vez por aparelho. |
| Captar contatos | Lista de leitores no painel, com link direto para a conversa e planilha CSV para baixar. |
| Tempo de leitura por página | O leitor de PDF conta os segundos em cada página (só com a aba visível e o leitor ativo) e o painel mostra o total, a média e o número de leitores por página. |
| Comportamento de cada leitor | Página por leitor no painel: dia e horário de cada abertura, quantos dias voltou, aparelho, sistema e navegador, origem do acesso, tempo por página em cada abertura e o que buscou. |
| Acervo desde 2017 | Envio de vários PDFs de uma vez; a data é lida do nome do arquivo. Navegação por ano, mês e data. |
| Pesquisa nas matérias | O texto de cada página é indexado. A busca ignora acentos, aceita frase exata entre aspas, filtra por ano e período e abre a edição já na página encontrada. |
| Vitrine bonita e simples | Página inicial com a edição do dia em destaque, edições anteriores e o acervo por ano. Feita primeiro para celular. |
| Separado do WordPress | Sistema próprio em PHP + MySQL, sem framework e sem dependências a instalar. Usa um banco de dados só dele. |

## Caminho do leitor

1. Recebe o link no WhatsApp e toca.
2. Vê a capa da edição e um formulário curto (nome, WhatsApp, e-mail opcional, autorização).
3. Lê a edição rolando as páginas; pode ampliar, pular de página e compartilhar.
4. Nas próximas edições entra direto, sem novo cadastro.
5. Pode voltar ao acervo, navegar por ano ou pesquisar um assunto.

## Caminho da redação

1. Entra em `/admin`.
2. Em **Edições › Enviar edições**, escolhe o PDF do dia (ou centenas de PDFs antigos), confere as datas e publica.
3. Copia o link da edição e envia nos grupos e listas do WhatsApp.
4. Acompanha no **Resumo** os cadastros, as edições mais lidas, a origem dos acessos e o que os leitores buscam; em cada edição, o tempo por página.

## Decisões tomadas (podem ser revistas)

- **Cadastro obrigatório para ler; vitrine e busca abertas.** Assim o link funciona como chamariz e a leitura gera o contato. Para liberar a leitura, mude `exigir_cadastro` para `false` no `config.php`.
- **WhatsApp obrigatório, e-mail opcional.** Menos campos, mais cadastros.
- **O número não é confirmado por código.** Confirmar exigiria um serviço pago de envio de mensagens. Quem quiser pode digitar um número falso.
- **Manchete, subtítulo, data e número são sugeridos pela leitura da capa**, pelo tamanho das letras e pela posição do texto na primeira página. É uma sugestão: a redação confere antes de publicar. A regra está em `public/assets/js/capa.js`.
- **Texto e capa são extraídos no navegador de quem envia o PDF**, não no servidor. Funciona em qualquer hospedagem, mesmo sem ferramentas de PDF instaladas.
- **O PDF vai ao servidor em pedaços de 1 MB**, para não esbarrar no limite de upload da hospedagem.
- **PDFs digitalizados como imagem** entram no acervo, mas não aparecem na busca (o painel avisa). Torná-los pesquisáveis exige OCR, que fica para uma próxima etapa.
- **Tempo "por página", não "por matéria".** O PDF não informa onde começa e termina cada matéria. O painel mostra o começo do texto de cada página para ajudar a identificar.
- **Cores e nome** estão no topo de `public/assets/css/acervo.css` e no `config.php`. Usa o azul-marinho e o logotipo da Gazeta (`public/assets/img/logo.png`); o amarelo de destaque é um acréscimo.

## LGPD

O sistema coleta dados pessoais, então já inclui: autorização explícita no cadastro,
página "Como usamos seus dados" (`/privacidade`) e exclusão de um leitor e do seu
histórico pelo painel. O texto da página de privacidade é um ponto de partida e
deve ser revisado pelo jornal.

## Próximas etapas possíveis

- OCR para edições digitalizadas.
- Confirmação do WhatsApp por código.
- Marcar matérias dentro das páginas (título e área), para medir por matéria.
- Mais de um usuário no painel, com troca de senha pela tela.
- Envio automático da edição para a lista de leitores.
