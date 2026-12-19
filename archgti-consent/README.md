# ArchGTi Consent 0.2.3

Card de consentimento e bloqueio de coleta opcional. Instalar e ativar não muda o site: ligar em ArchPanel → Consentimento
(ou Configurações → Consentimento). Exige Conversion Engine 0.9.6 para valer nas medições dele.

## Funcionamento
- `includes/gate.php`: troca `type` dos scripts opcionais por `text/plain` no HTML (igual para todos, compatível com
  cache) e tira prefetch/noscript de terceiros. Scripts reconhecidos ficam fora da concatenação do Jetpack Boost.
- `assets/consent.js`: Consent Mode v2 básico, ativação após permissão, retirada com limpeza e recarga.
- Cookie `agco_consent=v<política>.<medição><publicidade><personalização><diagnóstico>.<timestamp>`.
- Pedido guarda `_agco_consent`; consentimento posterior não libera envio de pedido antigo.
- API: `agco_allows($categoria, $pedido = null)`, `window.agco.allows()`, filtro `agco_rules`, `[agco_preferencias]`.

## Fora do alcance do plugin
- Cloudflare Web Analytics é injetado na borda: o plugin envia `Cache-Control: no-transform` para impedir a injeção;
  conferir no HTML servido após publicar (LiteSpeed/CDN podem descartar o cabeçalho).
- Iframes incorporados (vídeos, mapas) não são bloqueados.
- Scripts inseridos por outro JavaScript só são cobertos se a origem for bloqueada ou se houver regra adicional.
- Registros transacionais e erros PHP no servidor não são medição de comportamento e seguem ativos.

## Publicar (exige autorização)
CE 0.9.6 e este plugin; ativar com a opção desligada; ligar; limpar LiteSpeed/CDN; conferir rede e cookies nos três
estados; atualizar a seção de cookies da política. Reverter: desligar a opção e limpar o cache.
