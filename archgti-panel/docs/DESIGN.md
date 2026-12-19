# Sistema visual administrativo

As referências aprovadas orientam o shell, o dashboard, o drawer móvel e a folha de ações. O tema escuro usa fundo #11141B, navegação #191E27, superfícies #1B202A e #202530, bordas #303746, destaque #819BFA, texto #F1F3F8 e secundário #939DAF. O tema claro tem seus próprios pares de contraste. Controles possuem borda mais forte para manter sua identificação.

Os tokens administrativos são registrados na API 1.0 do ArchGTi Core em namespace privado, sem publicar alterações de cor no storefront. Existem defaults para instalação sem o Core. Ícones são SVGs da mesma família, tipografia de sistema, cantos discretos e espaçamento compartilhado.

Tema claro, escuro ou sistema é salvo por usuário. A resolução ocorre antes da primeira pintura. O shell aplica navegação lateral no desktop, drawer no celular e cinco posições inferiores com FAB central. O conteúdo dos fluxos dedicados tem rolagem independente acima das barras. Safe areas e teclado virtual ajustam a área útil.

Skeletons representam métricas, gráfico, linhas, detalhes, notas e variações. Cada seção libera seu próprio conteúdo quando sua requisição termina. Refresh preserva conteúdo pronto; erros são apresentados no bloco afetado. Progresso de upload usa os bytes enviados pelo XHR nativo; o processamento posterior é identificado separadamente. Não há cronômetro de progresso ou polling do dashboard.

Foco visível, rótulos, regiões de status, navegação por teclado, Escape, retorno de foco dos diálogos, reduced motion e alvos de toque fazem parte dos componentes. As telas clássicas e de integrações recebem adaptadores com escopo administrativo. Os canvases dos editores permanecem sob seus próprios controles.
