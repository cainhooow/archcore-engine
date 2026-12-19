# ArchPanel 2.0 — Rotas e recuperação

| Endereço | Função |
|---|---|
| `/dashboard/` | Aplicação independente; sessão e capacidades nativas |
| `/dashboard/login/` | Redireciona ao formulário completo de `wp-login.php`; retorno seguro ao painel |
| `/dashboard/legacy/wp-admin/` | Alias do wp-admin, com permissão nominal e concessão da sessão |

O alias deve ser instalado e qualificado **antes** da proteção. Em Sistema → Rotas,
salvar com proteção desligada instala a regra externa via WordPress, sem fechar o caminho direto.
A ativação prepara o alias e mantém a proteção desligada. Em instalação por CLI, a primeira abertura autenticada por administrador prepara a regra pelo contexto HTTP, sem mudar a opção de proteção. Atualizações do plugin preservam a opção existente. Base configurável por opção ou `ARCHPANEL2_BASE`.

A proteção só vale se `archpanel2_routing=1`, a regra existir no `.htaccess` e a interface estiver compilada.
Sem proteção, o wp-admin direto segue normal; o alias já exige `archpanel_legacy` e concessão assinada.
A concessão dura até oito horas, é presa ao token de sessão e é revogada no logout.
As capacidades nativas por página e objeto continuam obrigatórias. Editores de arquivos permanecem negados.

Login, MFA, CAPTCHA, recuperação, limitação de tentativas, `login_head` e `login_footer` pertencem ao WordPress
e aos provedores instalados. O painel não cria um formulário alternativo nem dispensa segundo fator.
REST exige nonce `wp_rest` e sessão; a interface trata 401/nonce inválido como sessão expirada.

Fora do alias, permanecem compatíveis `admin-ajax.php`, `admin-post.php`, `async-upload.php`, `load-scripts.php`,
`load-styles.php`, `profile.php`, `upgrade.php`, `install.php`, `setup-config.php`, REST, WP-Cron, login,
site público e webhooks. Dentro do alias, autorização nominal também é exigida nos endpoints internos.
POSTs e retornos OAuth com concessão conservam o fluxo nativo. A barra oferece retorno ao painel.

## Autorização nominal

`wp user meta update <id> archpanel2_legacy 1`. Somente equipe com capacidade nativa deve ser autorizada.
A opção Rotas já exige administrador; com proteção ativa, exige também acesso nominal ao legado.

## Recuperação de emergência

Antes de proteger, provar uma rota de recuperação com acesso administrativo ao servidor e backup do `.htaccess`:

1. Criar `wp-content/archpanel2-recovery`: o wp-admin direto volta imediatamente.
2. Conferir login e acesso nativo; a autenticação não é removida.
3. Apagar o arquivo para restaurar a proteção; conferir o redirecionamento.

Alternativas: `ARCHPANEL2_ROUTING_OFF=true` no wp-config; apagar `archpanel2_routing`; desativar o plugin.
Desativar remove sua regra pelo WordPress. O rollback de arquivos é feito pelo `archdeploy.py` e seu manifesto.
Não restaurar banco automaticamente sobre vendas ocorridas após o backup.

## Cache e limites

Documentos do painel usam `DONOTCACHEPAGE`, exclusão LiteSpeed e `no-store/private`; REST também envia `no-store`.
Qualificação compara acessos repetidos autenticados e anônimos, sem HIT nem vazamento de boot/nonce.
Registrar observações reais do Cloudflare e LiteSpeed. Ausência de provedor MFA deve ser registrada como tal,
sem declarar que um desafio real foi testado. Nginx exige regra equivalente e continua fora da qualificação Apache/LiteSpeed.
