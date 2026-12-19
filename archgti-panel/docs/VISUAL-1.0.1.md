# ArchPanel 1.0.1 — revisão visual

A atualização corrige a composição de cores das telas administrativas. A medição usa o texto renderizado sobre o fundo composto dos ancestrais, incluindo cores com transparência e `color-mix()`, nos temas claro e escuro. As transições de tema terminam antes da medição. Controles inativos e conteúdo oculto não entram na contagem.

## Alterações

- Contrato de tema administrativo carregado após os estilos nativos, com escopo restrito ao ArchPanel e à interface dos editores.
- Correções em textos, campos, tabelas, abas, menus, avisos, status, cartões, painéis de plugins e controles de editores. Inclui WordPress, WooCommerce, Core, Elementor, Hostinger, MailMint, Jetpack, LiteSpeed, Fluid Checkout, Code Snippets e demais integrações presentes no menu.
- Tabelas administrativas com quatro ou mais colunas mantêm largura legível e rolagem local no celular.
- O topo respeita o espaço reservado quando o Kodee abre sua lateral. O botão flutuante do fornecedor permanece acessível acima da navegação móvel.
- A abertura de drawers e diálogos preserva os dados de histórico usados pelos aplicativos das integrações.

Os canvases em iframe, as imagens e as prévias da loja conservam suas cores. Skeletons contextuais e carregamento independente dos módulos seguem o fluxo existente. As alterações não substituem validações, formulários ou controladores comerciais das integrações.

## Qualificação

A varredura inicial percorreu 138 destinos administrativos nos dois temas. As falhas encontradas foram corrigidas e submetidas a rechecagem. A rodada final acrescenta configurações internas do WooCommerce e FluentSMTP e os fluxos próprios do ArchPanel. A evidência detalhada e a conferência após publicação ficam no diretório privado de trabalho `archpanel-visual-fix`.

O resultado consolidado cobre 152 URLs administrativas em ambos os temas (304 estados URL/tema), com rechecagens das falhas após os ajustes localizados: nenhuma falha de contraste nos textos e controles medidos. Foram conferidos 56 cenários responsivos finais, sem transbordamento horizontal da página, além de oito cenários em Firefox. As capturas cobrem 375, 768, 1366 e 1920 px. A navegação e a inspeção são de leitura; nenhum produto, pedido, pagamento, e-mail ou configuração comercial real foi criado ou alterado. Medição automatizada de contraste e inspeção visual não equivalem a uma certificação completa de acessibilidade nem exercitam todas as ações condicionais dos fornecedores.

## Publicação e recuperação

A implantação usa ZIP versionado, backup verificado do plugin anterior e das opções efetivamente alteradas, troca atômica e conferência de hashes. A fonte dos demais plugins ativos é protegida por uma assinatura agregada. O rollback repõe o plugin anterior e suas opções, sem restaurar dados comerciais antigos sobre a loja em operação.

Os gráficos de Analytics foram medidos depois do carregamento: dez indicadores preenchidos e respostas nativas HTTP 200, com zero falhas nos textos medidos em ambos os temas. Conta, ações e drawer passaram na verificação de abertura, Escape e preservação do histórico. As larguras móveis são emulação; não houve ensaio em aparelhos físicos ou Safari nesta rodada.
