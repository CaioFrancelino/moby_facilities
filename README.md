# Moby Facilities

Site institucional em HTML, CSS e JavaScript. O formulário de orçamento usa PHP, PHPMailer e SMTP autenticado. A equipe recebe o pedido em `MAIL_TO` e pode responder diretamente ao visitante. Após a aceitação pelo SMTP, o visitante recebe uma confirmação com o assunto e a mensagem enviados. A resposta à confirmação vai para `MAIL_TO`, que deve ser uma caixa monitorada e adequada para divulgação. Ambos os envios usam `MAIL_FROM` como remetente.

## Identidade visual dos e-mails

O modelo compartilhado em `src/email.php` usa o logo horizontal hospedado no domínio da Moby via HTTPS, sem anexos, o verde escuro `#063d42`, o menta `#64efcb` e o fundo `#f1f7f5` do site. Ao alterar a identidade em `styles.css`, atualize também o modelo. Os estilos ficam no HTML para funcionar em leitores de e-mail. A fonte de preferência é Avenir, com Segoe UI e Arial como alternativas. O modo escuro usa uma base branca para preservar as cores da marca. Se o aplicativo bloquear imagens remotas, a logo tem texto alternativo. Cada envio inclui texto simples.

Se o primeiro envio falhar, o site retorna 503 e não envia confirmação. Se apenas a confirmação falhar, o site registra o erro sem dados do formulário e mantém o sucesso do pedido. Não há reenvio automático.

## Instalação local

Use PHP 8.3 ou superior da série 8 com OpenSSL e Composer 2. A pasta `vendor/` é gerada a partir de `composer.lock`. Em uma cópia nova, rode os comandos na raiz do projeto.

```sh
composer install --no-plugins --no-scripts --no-interaction --prefer-dist
composer check-platform-reqs
composer audit --locked
php tests/contact.php
```

Os testes usam dados fictícios, um diretório temporário e composição MIME local. Eles não abrem conexão SMTP. Para visualizar as páginas localmente, use `php -S 127.0.0.1:8080`. O servidor de desenvolvimento do PHP ignora o arquivo `.htaccess`. Mantenha o acesso restrito à máquina local.

## Configuração do formulário

A aplicação espera uma pasta privada fora da raiz pública. Por padrão, procura `moby-private` ao lado da pasta do site. Para mudar o caminho, defina `MOBY_PRIVATE_DIR` no ambiente do processo PHP. O caminho precisa ser acessível à aplicação, inclusive pelas regras de `open_basedir`.

```text
diretorio-do-dominio/
├── moby-private/          # acesso restrito ao usuário da aplicação
│   ├── .env               # opcional se o processo fornece os valores
│   └── contact-limits.json  # criado pelo PHP
└── public_html/
    ├── .htaccess
    ├── index.html
    ├── contact.html
    ├── agradecimento.html
    ├── send_email.php
    ├── src/contact.php
    ├── src/email.php
    ├── vendor/autoload.php
    └── demais recursos públicos
```

1. Crie a pasta privada com permissão 0700 e acesso de escrita para o PHP. Ela é necessária mesmo quando as variáveis vêm do ambiente.
2. Use `.env.example` como modelo. Guarde o arquivo preenchido em `moby-private/.env`, com permissão 0600. Variáveis do processo têm precedência. O formulário não lê um `.env` na raiz pública.
3. Configure `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM`, `MAIL_FROM_NAME` e `MAIL_TO`. A porta 465 usa TLS implícito. As outras usam STARTTLS obrigatório. Em homologação, use caixa e credenciais de teste.

4. Para copiar os pedidos recebidos pela equipe, configure um único endereço em `MAIL_BCC` no ambiente privado. A confirmação do visitante não recebe cópia oculta. Deixe a variável vazia para desativar.

## Controles e diagnóstico

- O formulário envia POST do próprio site em formato `application/x-www-form-urlencoded`. O servidor valida texto UTF-8, presença, tamanho e formato de e-mail. Rejeita origens divergentes quando o navegador fornece os cabeçalhos de origem. Há um campo oculto para filtrar preenchimento automático indevido.
- O limite inicial é de cinco tentativas válidas por IP e cem no total em uma janela móvel de 15 minutos, incluindo falhas de SMTP. O arquivo local guarda horários e identificadores derivados dos IPs e e-mails. Para reduzir o uso indevido do formulário, há até três tentativas de confirmação para cada endereço em 15 minutos. Esse limite específico não interrompe a notificação da equipe. Registros vencidos são descartados na próxima reserva. O controle vale para processos que compartilham o mesmo arquivo.
- A identificação usa `REMOTE_ADDR`. Em homologação, confira se o servidor repassa o IP real do visitante por meio de um proxy confiável. Se todos compartilharem o IP do proxy, os limites também serão compartilhados.
- O sucesso redireciona com HTTP 303 para `agradecimento.html`. HTTP 422 indica dados inválidos. HTTP 429 inclui `Retry-After`. Em caso de HTTP 503, confira o acesso à pasta privada, a instalação das dependências, a configuração SMTP e os logs internos. Evite registrar dados do visitante e credenciais.

## Antes da publicação

- Confirmar a troca de qualquer credencial que já tenha sido exposta. Atualizar o segredo fora do Git e remover cópias antigas da configuração pública na janela autorizada de implantação.
- Preparar uma cópia limpa e executar `composer install --no-dev --no-plugins --no-scripts --prefer-dist --optimize-autoloader --no-interaction`. Incluir a pasta gerada `vendor/`, `src/`, o PHP, as três páginas, os recursos estáticos e o arquivo oculto `.htaccess`. Manter fora da raiz pública o histórico Git, arquivos de auditoria, modelos de configuração, testes, documentação e arquivos de desenvolvimento.
- Validar em homologação as regras do Apache ou LiteSpeed. Verificar o bloqueio de arquivos internos com dados fictícios, os cabeçalhos nas páginas, o carregamento de fontes, os contadores e a integração Rybbit. Conferir a entrega dos dois e-mails, o logo, a opção Responder nos dois sentidos e o tratamento de falhas com caixas de teste.
- Verificar a cobertura de HTTPS antes de ativar HSTS. Preparar uma reversão que preserve a configuração privada e as credenciais novas.
