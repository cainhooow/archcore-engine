# Contrato de leitura financeira — v1 e migração v2

Estado em 05/12/2026: candidato v1 `20261205T052831Z` aprovado independentemente
no laboratório (168/168 CPT e 168/168 HPOS). Homologação oficial PagBank/fiscal e
publicação permanecem pendentes. Ciclo de qualificação financeira encerrado por orientação do operador. O consumidor
e a interface manual locais ficam preservados. Contrato v2 adiado ao backlog;
não iniciar migração nem novo aceite financeiro nesta continuidade.
O histórico anterior de rejeição permanece preservado em
`../../.codex-work/2026-12-05-cross-agent-financial/RELATORIO.md`.

## Responsabilidades e compatibilidade

`agce_financial_confirmation_read(WC_Order $order): array` será a interface comum,
somente leitura local, sem HTTP, gravação, agendamento ou hooks comerciais durante
a leitura. Conversion Engine continua dono da consulta autoritativa, trava,
reconciliação e evidência. ArchPanel só apresenta; Marketing decide elegibilidade
para segmentos/fluxos; GA4 mantém consentimento e deduplicação existentes.
Não mover lógica financeira para Core ou criar cache/verificador no painel.

Preservar `agce_pagbank_verify`, `agce_reconcile_apply`, `agme_payment_state` e seus
consumidores atuais até migração coordenada e testada. O painel deixa de chamar
`agme_payment_state` na renderização, pois essa função faz HTTP síncrono e não
retorna idade da evidência. Na ausência do novo leitor, mostra indisponibilidade.
Não alterar silenciosamente os números dos relatórios nativos WooCommerce.

## Forma da resposta

```php
[
    'version' => 1,
    'state' => 'confirmed', // confirmed | unconfirmed | unknown
    'source' => 'pagbank', // pagbank | manual | local | trusted_gateway
    'freshness' => 'current', // current | stale | missing
    'checked_at' => 1796430000, // UTC Unix inteiro; null quando ausente
    'expires_at' => 1796430300, // UTC Unix inteiro; null quando ausente
]
```

`state` descreve a última evidência; somente `freshness=current` com timestamps
válidos permite tratá-la como confirmação atual. `unknown` significa que não foi
possível determinar, jamais recusa. Sem evidência: unknown/missing, datas null.
Falha de atualização não renova checked_at/expires_at nem ressuscita confirmação.
O painel projeta stale/missing em `state=unknown` e preserva `evidence_state` para
histórico, sem expor reason, resposta HTTP, credenciais ou payload do provedor.
Datas futuras, validade invertida ou superior a 900 segundos, tipo/versão/origem
inválidos falham fechados. O teto de 900 segundos integra a versão 1 do contrato;
qualquer mudança requer alinhar produtor e consumidores.
`freshness=stale` fornecido pelo produtor prevalece mesmo antes de expires_at.
A autorização do pedido é anterior ao leitor; listas e dashboard não o chamam.

Reembolso é dimensão separada: o painel já retorna `refunded` (registro WooCommerce)
e não o transforma em evidência do provedor. No produtor, planejar `refund` com
state none/partial/full/unknown, amount_minor, currency, source e checked_at próprios.
Pagamento histórico confirmado não desaparece por um reembolso. Elegibilidade de
compra líquida e atribuição de refund têm políticas próprias, com deduplicação.

## Disponibilidade, falhas e persistência — contrato v1 congelado

Os seis campos do exemplo são obrigatórios. `version` é o inteiro 1; `state`,
`source` e `freshness` são enums estritos. Datas são inteiros Unix UTC positivos,
`checked_at <= agora`, `checked_at < expires_at`, intervalo máximo 900 segundos.
Em `expires_at == agora`, a evidência já está vencida. Campos adicionais são
ignorados pelo consumidor v1; não podem redefinir os seis campos obrigatórios.
Não aumentar versão/TTL nem reutilizar os enums sem migração coordenada.

Ausência de evidência tem resposta canônica `version=1, state=unknown,
source=pagbank, freshness=missing, checked_at=null, expires_at=null` para PagBank.
`source` identifica o domínio consultado, não prova sucesso. O consumidor v1
normaliza essa resposta para unknown/missing e datas null. Embora tolere datas
válidas em missing, produtores novos devem usar a forma canônica sem histórico;
quando existe histórico válido, usar stale, preservando estado e datas originais.
Não adicionar um campo `available` obrigatório: disponibilidade é expressa por
missing/stale/current. `current + unknown` significa consulta recente inconclusiva;
`current + unconfirmed` exige evidência afirmativa de pagamento não confirmado,
nunca apenas falta de identificador ou status operacional WooCommerce.

Timeout, 429, 5xx, payload inválido ou falha de cron não substituem o último snapshot
válido por unknown/missing, não renovam datas e não alteram o estado financeiro
histórico. Enquanto não venceu, manter a validade original; quando vencer, retornar
stale com o estado original. Registrar tentativa/falha separadamente, sem segredos.
Exceção/retorno malformado do leitor degrada somente a apresentação para
unknown/missing; o consumidor não tem cache próprio para recuperar histórico.
Por isso o produtor deve capturar falhas de atualização e continuar lendo o último
snapshot válido. Em vínculo alterado, não servir a evidência do vínculo anterior.

Persistência pelo dono: CRUD WC_Order em CPT/HPOS, atualização atômica do snapshot
completo e proteção de concorrência pelo trabalhador existente. Persistir estado,
fonte, datas e vínculos de pedido/gateway/ambiente/referência/valor/moeda/tentativas;
falha não apaga o snapshot anterior. Metachave/esquema interno ficam a cargo do
Conversion Engine; não são API do painel. A publicação de snapshot, leitura e
backfill não podem disparar purchase, e-mail, segmentos ou ações comerciais.
Manual/local exigem atestação individual auditável e revogável. Refund não troca
confirmação histórica por recusa. Nenhuma inferência por processing/completed,
transaction_id ou date_paid substitui evidência financeira.

Fixtures e testes de compatibilidade: `archgti-panel/tests/financial-contract/`.
O runner isolado verifica as projeções do consumidor. O runner WP de produtor
exige manifesto de pedidos sintéticos preparados pelo dono e falha com código 2
se a API estiver ausente; não instala stub nem marca integração concluída. Para
aceite integrado, preparar também timeout após confirmação, reinício de processo,
CPT/HPOS e mudanças de vínculo conforme README. Atribuição/automação continuam
pendentes até qualificação compartilhada.

## Evidência limitada e atualização (proposta ao dono)

Uma única evidência compartilhada por pedido/tentativa, persistida por CRUD WC_Order
(CPT/HPOS), com vínculo a gateway, ambiente, referência, moeda, total em centavos e
conjunto de tentativas. Mudança desses vínculos invalida a leitura anterior. Não
copiar PII ou dados de cartão. Não tratar o último charge_id como histórico completo.

Proposta inicial de validade máxima: 5 minutos para pendente/em análise e 15 minutos
para conclusivo. É política de produção a homologar; o painel apenas valida o TTL recebido, sem emitir ou renovar evidência.
Atualizar nos caminhos já existentes de verificação/webhook/reconciliação, com
trava/cooldown existentes; adicionar ao mesmo trabalhador revisão limitada de
confirmações vencidas, sem criar segundo reconciliador. Teto existente: 15 consultas
por execução, parada após 3 falhas consecutivas, cooldown 429 de 30 minutos; manter
limites de tempo do HTTP e orçamento do trabalhador explicitamente mensuráveis.
A reconciliação atual só seleciona on-hold de até 10 dias: isso não cobre manutenção
de evidência confirmada. Sem expansão coordenada, ela deve expirar e ficar stale.

Registrar contadores checked/changed/unknown/stale, idade da fila, duração e motivo
de interrupção em logs administrativos, sem PII. Falha de cron é observável pela
idade da evidência. Não atualizar expires_at apenas porque o pedido foi aberto.

## Matriz original de integração (histórico anterior ao produtor)

A coluna de situação abaixo registra o diagnóstico anterior à implementação. Para
o estado observado depois do lote 14, consultar a matriz integrada no relatório
de aceite cruzado acima; não interpretar estas lacunas históricas como atuais.

| Cenário | Regra do contrato | Situação na leitura atual do código |
|---|---|---|
| PAID válido | confirmed após conferir ID, referência, valor, moeda e ambiente | Verificador confere ID/valor/moeda; referência não parseável retorna null e não bloqueia: corrigir com Claude |
| IN_ANALYSIS / Pix / boleto pendente | unconfirmed atual; nova tentativa limitada | Mapeamento do gateway consumido; Marketing condiciona antes a is_paid: rever |
| Charge cancelada/recusada | unconfirmed para essa tentativa; não apagar outra PAID válida | Verificador consulta apenas _pagbank_charge_id atual |
| Múltiplas tentativas | consultar conjunto limitado e vinculado, sem dupla compra; insuficiente => unknown | Histórico não agregado; não presumir cobertura |
| Identificador ausente | unknown por evidência insuficiente | Marketing retorna unconfirmed em alguns caminhos: alinhar |
| Timeout/429/5xx/resposta inválida | unknown, manter histórico vencido separado | Há trava/cooldown e unknown; faltam timestamps compartilhados |
| Parcial/integral | confirmação histórica separada do refund; líquido pode ser zero | Marketing remove compra por status/total líquido; sem dimensão financeira de refund |
| Manual/local legítimo | confirmed somente mediante evidência explícita, auditável e restrita por capacidade | Allowlist de gateways + data não é atestado individual; falta contrato de evidência manual |
| completed/payment_complete isolados | jamais prova financeira | GA4 possui guardas; Marketing antecipa decisão por status: não reutilizar como prova |
| CPT/HPOS | mesmas respostas via CRUD nativo | Consumidor testável nos dois; produtor novo ainda ausente |

Manual/local não podem virar "recusado" por falta de integração. Atestação deve
identificar operador autorizado, instante, valor/moeda e referência segura, com
revogação; não habilitar automaticamente COD, BACS ou todo gateway por nome.
Não criar essa mutação no leitor nem alterar atribuição/fluxos enquanto pendente.

## Aceite independente do v1 — 05/12/2026

A release exata `20261205T052831Z` (CE 0.9.5 / Marketing 0.8.2) passou no gate
independente: **168/168 CPT e 168/168 HPOS**, com manifesto da release conferido,
baselines e deltas reconstruídos somente após SHA256 válido, candidato ro e
checksums antes/depois. Este resultado substitui a retenção pelos cinco achados
anteriores somente para esse candidato e contrato v1. Não homologa PagBank/fiscal
oficial, não autoriza publicação e não se estende a alterações posteriores.
Relatório: `../../.codex-work/2026-12-05-independent-acceptance/RELATORIO.md`.
A evidência anterior permanece rejeitada; reproduções não são originais perdidos.

## Backlog adiado — contrato v2 proposto, sem migração autorizada nesta continuidade

O consumidor aceita v1 sem reinterpretar seu TTL. A migração do produtor CE e de
Marketing exige coordenação com Claude, outro candidato e qualificação própria.
O suporte do consumidor não é prova de produtor v2 disponível.

A versão 2 conserva os campos v1 e exige `validity`:

| Evidência | validity | checked_at | expires_at | Regra |
|---|---|---|---|---|
| PagBank/local/trusted_gateway | expires | instante original da consulta | inteiro maior que checked_at, intervalo <=900 s | Expira na fronteira; falha não renova |
| Manual | until_revoked | instante original da atestação | null | Vigente até revogação ou invalidação do vínculo |

O produtor é responsável pelo vínculo de atestação: pedido, método, valor, moeda e
reembolsos registrados. Mudança desses dados ou mudança financeira relevante
invalida o atestado; somente nova ação explícita autoriza nova atestação. Retornar
unknown/missing sem datas quando não houver atestação válida. Não transformar TTL
vencido v1 em atestado permanente. O consumidor rejeita manual v2 com TTL e origem
não manual com validade ilimitada. A versão 2 não habilita gateway por nome.
Leitura e renderização nunca escrevem, consultam provedor ou renovam timestamps.

A interface nativa WooCommerce (CPT/HPOS) é o metabox “Atestação de recebimento
manual”. Usa APIs CE, manage_woocommerce + edit_shop_order por pedido, nonce,
confirmação explícita, referência de 4–80 caracteres, revisão financeira e token
idempotente. Mantém trilha de notas com operador, valor/moeda e revisão. Formulário
externo associado evita aninhamento no formulário nativo de edição. A tela continua
informando expiração v1 enquanto o produtor não migrar. Atestar não altera status
operacional nem dispara coleta GA4; efeitos comerciais pertencem ao produtor.

## Projeção de reembolsos no ArchPanel

A tela separa confirmação histórica, atualidade financeira, situação do reembolso,
valor na evidência, registro WooCommerce e líquido retido. `state=confirmed` continua
significando recebimento histórico com evidência vigente; não é métrica de receita.
O rótulo para integral informa ausência de receita retida, inclusive quando o
status operacional continua processing/completed.

A extensão `refund` só é aceita quando valor inteiro em centavos, moeda, origem,
instante e estado none/partial/full concordam com o recebimento validado e total.
Valor negativo, excesso, moeda ou instante divergentes não viram líquido confirmado.
Registros WooCommerce e provedor podem representar o mesmo estorno: não são somados;
a projeção usa o maior valor registrado e avisa divergência. Valores das duas fontes
continuam visíveis separadamente. Sem recebimento e refund válidos e vigentes, o
líquido é “Não determinado”; histórico stale não representa saldo atual.
Reembolso WooCommerce não é apresentado como prova consultada no provedor.
Os relatórios nativos não são reescritos por essa projeção.
