<?php
/** Built-in modules, registered early (not lazily with the panel) so storefront, cron and REST events see the same state. MUNDO-205. */
defined('ABSPATH') || exit;
// Inventário inicial: só entram recursos cujo desligamento é realmente aplicado pelo código.
archpanel2_module(['id' => 'audit', 'label' => 'Trilha de auditoria', 'category' => 'Segurança', 'required' => true, 'scope' => 'global',
    'description' => 'Registra quem alterou o quê no painel. Controle obrigatório.']);
archpanel2_module(['id' => 'order-integrity', 'label' => 'Consistência de pedidos, estoque e pagamento', 'category' => 'Segurança', 'required' => true, 'scope' => 'global',
    'description' => 'Reservas, baixa de estoque e conciliação de pagamentos. Controle obrigatório.']);
archpanel2_module(['id' => 'notifications', 'label' => 'Notificações da equipe', 'category' => 'Comunicação', 'default' => true,
    'description' => 'Avisos de pedidos, estoque e operação no painel e no celular.',
    'on_disable' => 'Novos avisos deixam de ser gerados. O histórico continua visível e nada é reenviado ao reativar.', 'config' => 'notificacoes']);
archpanel2_module(['id' => 'web-push', 'label' => 'Avisos no celular (Web Push)', 'category' => 'Comunicação', 'default' => true, 'depends' => ['notifications'],
    'description' => 'Envia os avisos para os aparelhos cadastrados.',
    'on_disable' => 'Nenhum aviso novo é enviado aos aparelhos. Os aparelhos cadastrados são mantidos.', 'config' => 'notificacoes']);
archpanel2_module(['id' => 'tracking', 'label' => 'Rastreio e linha do tempo dos pedidos', 'category' => 'Logística', 'default' => true,
    'description' => 'Código de rastreio interno em todo pedido e linha do tempo de eventos de entrega, transportadora e retirada.',
    'on_disable' => 'Novos eventos deixam de ser aceitos. Códigos e histórico continuam visíveis na equipe; nada é apagado.']);
archpanel2_module(['id' => 'tracking-public', 'label' => 'Rastreio para o cliente (Minha Conta e consulta por código)', 'category' => 'Logística', 'default' => false, 'depends' => ['tracking'],
    'description' => 'Mostra a linha do tempo ao cliente em Minha Conta e permite consultar por código. Começa desligado: ative só quando quiser publicar.',
    'on_disable' => 'A consulta pública e a linha do tempo em Minha Conta saem do ar; o histórico interno é mantido.']);
archpanel2_module(['id' => 'own-delivery', 'label' => 'Painel de entregas da loja', 'category' => 'Logística', 'default' => true, 'depends' => ['tracking'],
    'description' => 'Fila, agenda por dia, atribuição de motorista e ocorrências das entregas feitas pela própria loja. Não inclui transportadoras nem retirada.',
    'on_disable' => 'Novas atribuições deixam de ser aceitas. As entregas em curso continuam consultáveis e o histórico é mantido.']);
archpanel2_module(['id' => 'delivery-pin', 'label' => 'PIN de confirmação na entrega da loja', 'category' => 'Logística', 'default' => false, 'depends' => ['own-delivery'],
    'description' => 'Gera um PIN de uso único para o cliente informar ao entregador. Sem PIN, o comprovante mínimo (recebedor, quem recebeu e confirmação do endereço) continua obrigatório.',
    'on_disable' => 'Entregas já atribuídas mantêm a regra com que foram criadas; só as próximas atribuições deixam de gerar PIN.']);
archpanel2_module(['id' => 'delivery-prefs', 'label' => 'Preferências de entrega no checkout e Minha Conta', 'category' => 'Logística', 'default' => false, 'depends' => ['own-delivery'],
    'description' => 'Pergunta ao cliente melhor dia, faixa de horário e instruções quando a entrega é feita pela loja. É preferência, não promessa de horário. Começa desligado: ative só quando quiser publicar no checkout.',
    'on_disable' => 'Os campos saem do checkout e de Minha Conta. Preferências já gravadas nos pedidos e nas contas são mantidas.']);
archpanel2_module(['id' => 'agenda', 'label' => 'Agenda operacional', 'category' => 'Logística', 'default' => true, 'depends' => ['tracking'],
    'description' => 'Agenda única de retiradas agendadas e entregas da loja, com fila de pedidos sem data. Não inclui transportadoras.',
    'on_disable' => 'A agenda deixa de aceitar remarcações. Reservas e histórico continuam consultáveis.']);
archpanel2_module(['id' => 'pickup-scheduling', 'label' => 'Agendamento de retirada no checkout', 'category' => 'Logística', 'default' => false, 'depends' => ['tracking', 'agenda'],
    'description' => 'Cliente escolhe dia e faixa de horário da retirada, dentro do horário da loja e da capacidade informados por você. Começa desligado e só oferece vagas se houver horários configurados.',
    'on_disable' => 'O campo sai do checkout. Retiradas já agendadas mantêm a reserva e continuam na agenda.']);
archpanel2_module(['id' => 'pickup-pin', 'label' => 'PIN de confirmação na retirada', 'category' => 'Logística', 'default' => false, 'depends' => ['tracking'],
    'description' => 'Gera um PIN de uso único para o cliente informar na loja. Independente do PIN de entrega. Sem PIN, a confirmação mínima (quem retirou) continua obrigatória.',
    'on_disable' => 'Retiradas já com PIN mantêm a regra com que foram criadas; só as próximas deixam de gerar PIN.']);
archpanel2_module(['id' => 'role-workspaces', 'label' => 'Funções operacionais da equipe', 'category' => 'Equipe', 'default' => false,
    'description' => 'Cria as funções Entregador, Vendedor, Atendimento e Separador com acesso mínimo. As permissões valem sempre; este controle só cria as funções.',
    'on_disable' => 'As funções e os usuários existentes continuam com as mesmas permissões; nada é removido.']);
archpanel2_module(['id' => 'packing-checklist', 'label' => 'Conferência de separação e embalagem', 'category' => 'Logística', 'default' => false, 'depends' => ['tracking'],
    'description' => 'Checklist por pedido pago: itens, avarias, embalagem, peso e medidas. Quando ligado, o despacho só é liberado após a conferência completa ou exceção de gestor.',
    'on_disable' => 'O despacho deixa de exigir conferência. Conferências já registradas são mantidas.']);
archpanel2_module(['id' => 'incidents', 'label' => 'Central de ocorrências e reagendamento', 'category' => 'Logística', 'default' => false, 'depends' => ['tracking', 'own-delivery'],
    'description' => 'Ocorrências com categoria, responsável, prazo e resolução; comentários internos e ao cliente; tentativa frustrada abre ocorrência. O cliente só reagenda a entrega se você informar a capacidade diária.',
    'on_disable' => 'Novas ocorrências deixam de ser abertas e o cliente não reagenda. O histórico é mantido.']);
archpanel2_module(['id' => 'checkout-abandonment', 'label' => 'Abandono e atrito do checkout', 'category' => 'Marketing', 'default' => false,
    'description' => 'Mede tentativas de checkout (tempo ativo, etapa, atrito observado) somente com consentimento de analytics. Não lê campos, endereços, documentos nem dados de cartão. Não envia mensagens.',
    'on_disable' => 'A coleta para na hora. Os registros existentes ficam até o prazo de retenção; nenhuma mensagem é enviada.']);
archpanel2_module(['id' => 'commercial-risk', 'label' => 'Risco comercial no checkout (observação)', 'category' => 'Segurança', 'default' => true, 'depends' => [],
    'description' => 'Registra sinais de tentativas de pagamento para revisão. Não bloqueia nada enquanto o bloqueio automático estiver desligado.']);
archpanel2_module(['id' => 'returns', 'label' => 'Trocas, devoluções e ajuda pós-compra', 'category' => 'Logística', 'default' => false, 'depends' => [],
    'description' => 'O cliente pede troca, devolução ou ajuda por item em Minha Conta, com protocolo e anexos privados; a equipe faz a triagem no Pós-venda. Não estorna, não cobra, não gera etiqueta nem mexe no estoque: a parte financeira é sua decisão.',
    'on_disable' => 'Novos pedidos deixam de ser aceitos (o cliente vê o canal alternativo). Solicitações em andamento continuam sendo atendidas e visíveis ao cliente.']);
archpanel2_module(['id' => 'post-sale-notices', 'label' => 'Avisos opcionais de entrega e retirada', 'category' => 'Logística', 'default' => false, 'depends' => ['tracking'],
    'description' => 'Avisos ao cliente quando o pedido sai para entrega, tem tentativa frustrada, é entregue, fica pronto para retirada, é reagendado ou atrasa. Você escolhe cada aviso e o texto. Começa em modo Teste (só registra) e nunca desliga os e-mails obrigatórios do WooCommerce nem reenvia histórico.',
    'on_disable' => 'Nenhum aviso opcional é enviado. Os e-mails obrigatórios do WooCommerce continuam normalmente.']);
archpanel2_module(['id' => 'public-shipping-labels', 'label' => 'Rótulos novos de entrega e retirada', 'category' => 'Logística', 'default' => false, 'depends' => [],
    'description' => 'Mostra "Entregue pela loja" no lugar de "Entrega local" e "Agendar retirada" no lugar de "Retirar na Loja" (este só quando o agendamento de retirada está de fato disponível). Só muda o texto: regras, preços e histórico ficam como estão.',
    'on_disable' => 'Os textos antigos voltam para novos pedidos; pedidos já feitos não mudam.']);

/* Coleta de abandono do checkout (Conversion Engine) só acontece com o módulo ligado, inclusive na vitrine. */
add_filter('agce_checkout_enabled', static fn($on) => \ArchGTi\Panel2\Modules::enabled('checkout-abandonment'));
