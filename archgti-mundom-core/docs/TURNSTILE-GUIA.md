# Cloudflare Turnstile · guia de ativação (MUNDO-237)

A proteção vem **desligada**. **Colocar as chaves não liga nada.** Um fluxo só é protegido quando as três condições valem ao mesmo tempo:

1. `MUNDOM_TURNSTILE_SITE_KEY` e `MUNDOM_TURNSTILE_SECRET` definidas e não vazias no `wp-config.php`;
2. o interruptor daquele fluxo ligado em ArchPanel → Sistema → Proteção contra robôs (opção `mundom_turnstile`: `login`, `register`, `checkout`);
3. `MUNDOM_TURNSTILE_OFF` ausente ou `false`.

`login` também cobre a recuperação de senha; `checkout` cobre o pagamento de pedido pendente e a API da loja. A verificação por risco (módulo de risco comercial, desligada por padrão) pode exigir o checkout de quem já acumulou sinais, mesmo com o interruptor desligado. `wp-login.php` não é protegido.

## 1. Criar o widget
1. Entre em https://dash.cloudflare.com → **Turnstile** → **Adicionar widget**.
2. Nome: `Mundo Masculino`.
3. Hostnames: `mundomasculino12.com.br` (inclua `www.mundomasculino12.com.br` se a loja abrir por ele).
4. Modo: **Managed** (gerenciado). Pre-clearance: não.
5. Copie a **Site Key** (pública) e a **Secret Key** (segredo).

## 2. Onde colocar as chaves
No arquivo `<public_html>/wp-config.php`, antes da linha `/* That's all, stop editing! */`:

```php
define('MUNDOM_TURNSTILE_SITE_KEY', 'cole-a-site-key');
define('MUNDOM_TURNSTILE_SECRET', 'cole-a-secret-key');
```

Guarde a Secret Key apenas aí e no seu cofre de senhas. Não envie por chat, e-mail ou Git. Ela nunca aparece no HTML, na API, em registros ou exportações do painel.

Se a loja responder também por outro endereço, autorize-o com o filtro `mundom_turnstile_hostnames`.

## 3. Ativar (um de cada vez)
ArchPanel → **Sistema** → **Proteção contra robôs**. "Chaves do Cloudflare" deve mostrar **Configuradas**.
Ligue primeiro **login**, teste, depois **cadastro**, depois **pagamento**. Ligue o pagamento fora de horário de pico.

## 4. Conferir
Em janela anônima: Minha conta (entrar, cadastrar, recuperar senha) e o checkout como visitante. O selo do Cloudflare aparece e o envio funciona. No painel do Cloudflare → Turnstile as verificações aparecem contadas.
Não faça pagamento real só para testar: confira que o selo aparece e que o botão responde.

## 5. Problemas comuns
| Sintoma | Causa provável |
|---|---|
| Selo não aparece | chaves ausentes, item desligado, cache de página (limpe LiteSpeed/Cloudflare) |
| "não corresponde a esta loja" | hostname não cadastrado no widget ou filtro de hostnames |
| "já foi usada" / "expirou" | envio repetido ou página parada há mais de 5 minutos; aguarde o novo selo |
| "Não foi possível concluir" para todos | Cloudflare inacessível pelo servidor: a proteção falha fechada; desligue (item 7) |

PagBank (webhooks), tarefas agendadas e demais APIs **não** passam pela verificação.

## 6. Trocar a Secret Key
Cloudflare → widget → **Rotate secret key** (a antiga vale por algumas horas). Atualize o `wp-config.php` e teste o login.

## 7. Voltar atrás
- Desligar um item no painel; ou
- Emergência (inclusive sem conseguir entrar no painel): acrescente `define('MUNDOM_TURNSTILE_OFF', true);` ao `wp-config.php`.
O login do administrador (`wp-login.php`) não é protegido por este módulo, então você não fica trancado fora.
