# Instalação, operação e recuperação

O ArchPanel substitui a entrada `/wp-admin/` por padrão. Os operadores autorizados recebem a nova navegação nas páginas administrativas e continuam sujeitos às permissões originais. WordPress e WooCommerce permanecem responsáveis pelos dados e pelas operações.

1. Faça backup e instale o ZIP versionado em Plugins > Adicionar plugin > Enviar plugin.
2. Ative ArchPanel. Abra `/wp-admin/` e confira dashboard, pedidos, catálogo e configurações.
3. Em Preferências, escolha claro, escuro ou sistema. Administradores podem alterar a interface padrão para piloto por conta. O modo nativo de emergência é controlado exclusivamente pela operação do servidor.
4. Para novos produtos, escolha criação guiada ou criação manual. A manual abre o editor completo e suas integrações dentro da interface modernizada.
5. Use o editor completo para recursos especializados, reembolsos, ações fiscais e configurações avançadas. Os respectivos plugins continuam executando suas validações e ações.

## Recuperação

A recuperação não é oferecida como link, atalho ou opção da navegação normal. Um administrador autorizado com acesso ao servidor pode acrescentar `?archpanel_native=1` à entrada administrativa, ou `&archpanel_native=1` a uma URL com parâmetros, apenas durante uma ocorrência operacional. Isso ignora shell e redirecionamento naquela requisição, sem alterar permissões ou dados.

Se necessário, defina `define('ARCHPANEL_DISABLED', true);` no wp-config.php ou desative apenas `archgti-panel` por WP-CLI. O plugin não altera arquivos do WordPress, WooCommerce ou integrações. A desativação restaura a entrada original; preferências pessoais inertes podem ser mantidas para uma futura reativação.

Em uma instalação nova, rollback: `wp --skip-plugins --skip-themes plugin deactivate archgti-panel`. Verifique o painel nativo antes de remover o diretório do plugin. Não restaure o banco completo sobre pedidos recebidos após a publicação.

## Compatibilidade

As páginas clássicas e de plugins usam seus formulários originais dentro do shell e de adaptadores de aparência. Gutenberg, Elementor, Personalizar e editores em tela cheia preservam seus próprios canvases e oferecem retorno ao ArchPanel. Páginas externas de fornecedores conservam seu destino. Não há processamento alternativo de pagamentos, estoque, frete, notas fiscais ou banco paralelo.

O roteador intercepta somente entradas GET equivalentes. POST, AJAX, ações com nonce, filtros especializados e URLs desconhecidas continuam nos controladores originais. Configurações e ações de terceiros dependem de suas licenças, credenciais e capacidades originais.

Backups e scripts do laboratório ficam fora do pacote distribuído. Nunca copie as fixtures, o bloqueio de e-mail/rede do laboratório ou credenciais para produção.
