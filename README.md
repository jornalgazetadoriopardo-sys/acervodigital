# Acervo Digital — Gazeta do Rio Pardo

Vitrine e leitor das edições em PDF, com cadastro de leitores, busca no texto das
edições e medição de tempo de leitura por página. PHP + MySQL, sem framework.

O desenho completo do sistema está em [docs/mapeamento.md](docs/mapeamento.md).

## Requisitos

- PHP 8.1 ou mais novo, com `pdo_mysql` e `mbstring`
- MySQL 5.7+ ou MariaDB 10.3+
- Apache com `mod_rewrite` (o padrão das hospedagens que rodam WordPress)

## Instalação

1. Crie um banco de dados vazio no painel da hospedagem (não use o do WordPress).
2. Envie esta pasta para o servidor. O ideal é um subdomínio (por exemplo
   `acervo.seudominio.com.br`) apontando para a pasta `public/`. Se não for possível,
   coloque a pasta inteira dentro do site (por exemplo `/acervo`): o `.htaccess` da raiz
   encaminha tudo para `public/` e bloqueia o resto.
3. Dê permissão de escrita às pastas `storage/pdfs`, `storage/capas` e `storage/tmp`.
4. Abra o endereço no navegador. A tela de instalação pede os dados do banco e cria o
   seu usuário do painel. Ela some depois que o `config.php` é criado.
5. Entre em `/admin` e envie as edições.

Ative HTTPS: o cadastro trafega nome e telefone dos leitores.

## Atualização automática

Cada alteração no ramo `main` é enviada ao servidor por FTP pelo GitHub Actions
(`.github/workflows/publicar.yml`). O envio não mexe no `config.php`, na pasta
`storage/` nem no banco. Cadastre em *Settings › Secrets and variables › Actions*:

- Secrets: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`
- Variables: `FTP_DIR` (pasta do sistema no servidor, terminando em `/`, por exemplo `htdocs/`)
  e, se a hospedagem não aceitar conexão segura, `FTP_PROTOCOL` com o valor `ftp`

Depois de uma atualização, saia e entre de novo em `/admin`: é no login que o banco
recebe colunas novas.

## Estrutura

```
public/      única pasta exposta: index.php, CSS, JS, fontes e PDF.js
app/         rotas, regras e telas (views/)
database/    schema.sql
storage/     PDFs e capas enviados (fora do Git)
tests/       teste de ponta a ponta (Playwright)
config.php   criado pelo instalador (fora do Git)
```

## Desenvolvimento

```
php -S 127.0.0.1:8080 -t public public/index.php
node tests/e2e.js http://127.0.0.1:8080 <pasta-com-pdfs> <pasta-para-capturas>
```

O teste precisa de um banco vazio `acervo_teste` (usuário `acervo`, senha
`senha-de-teste`) e de que não exista `config.php`.

## Terceiros

PDF.js (Apache 2.0) e as fontes Bricolage Grotesque e Source Serif 4 (OFL) estão
incluídos em `public/assets/`, com as licenças ao lado. Nada é carregado de outros sites.
