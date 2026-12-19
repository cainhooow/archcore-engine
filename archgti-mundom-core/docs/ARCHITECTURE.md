# ArchGTi MundoM Core — arquitetura e inventário

Estado verificado em 27/11/2026: Core 1.0.5 ativo em produção, no motor nativo, selecionado pelo operador durante a validação; catálogo 1.1.1, compra 1.2.1, conta 2.4.0 e Modal API 1.2.0 registrados como adaptadores de tokens. API pública: 1.0.0; schema de configuração: 1. Este documento distingue implementação da migração dos consumidores.

## Responsabilidades

| Módulo | Responsabilidade | Limite |
|---|---|---|
| Runtime | Bootstrap, serviços e evento de registro | Não descobre nem executa código informado por administradores |
| Config/Registry e Defaults | Campos tipados, grupos e defaults | Somente cores HEX, números limitados, enums e booleanos |
| Config/Settings | Rascunho, validação, publicação e restauração | Não altera regras comerciais |
| Config/Repository | Ponteiro publicado, revisões privadas e auditoria | Lock de publicação e comparação de versão; sem restauração de banco |
| Assets/Compiler | CSS de tokens validado, arquivo imutável por SHA-256 | Rascunhos não são gravados em diretório público |
| Assets/Manager | Registro, dependências e carregamento por consumidor | Detecta ciclos; sem combinar arquivos automaticamente |
| Components/Library | Renderizadores PHP e contrato de componentes | Saída escapada; conteúdo rico restrito por wp_kses_post |
| Theme/Manager | Estado semântico, preferência e persistência | Motor nativo bloqueado se WP Dark Mode estiver ativo |
| Admin | Interface, prévia isolada e endpoints autenticados | Capacidade manage_archgti_mundom e nonce REST |
| Diagnostics | Módulos, versões, assets e integrações | Endpoints privados; nada de configurações administrativas públicas |

## Referência visual inspecionada

Paleta escura: texto #f4efeb, secundário #c7bdb6, superfícies em gradiente de #382d2d a #38382e, campos #49413d, bordas #8f8178, ação primária #d4c6b4, texto sobre ação #2d2926 e foco #b8bbff. A versão clara é uma paleta explícita. Imagens não são invertidas.

Os raios originais diferem legitimamente: catálogo 24px, conta/carrinho/modais 28px e ações em pílula 99px. A migração precisa conservar esses defaults por componente, inclusive seus valores responsivos.

## Inventário e divisão de propriedade

| Consumidor | Versão de produção na descoberta | Responsabilidade atual | Integração prevista |
|---|---|---|---|
| archgti-product-catalog-ui | 1.0.7 | Cards, produto, busca, favoritos e adaptadores Elementor | Tokens, campos de card, renderizador de ação e preview de produto; preservar consultas/AJAX |
| archgti-cart-checkout-ui | 1.1.4 | Apresentação do carrinho, checkout e drawer | Tokens e parâmetros próprios; preservar Fluid Checkout e gateways |
| account-manager | 2.3.2 | Conta, endpoints e formulários | Tokens e apresentação; autenticação/posse de pedidos ficam no consumidor |
| modal-api | 1.1.1 | API modal, foco e callbacks | Tokens/medidas; manter API pública e ciclo existentes inicialmente |
| mundo-m-cart | 1.5.8 | Endpoints de carrinho, fragments e quantidade | Regras intactas; apresentação já adaptada pelo plugin comercial |
| mundo-m-header | 1.7.6 após PERF-01 | Banner, navegação, busca e contador | Registrar integração visual posterior; controlador de vídeo já otimizado separadamente |
| mundo-m-best-salle-widget | 1.6.4 | Consulta e carregamento incremental | Preservar controlador; consumir apresentação compartilhada |
| mundo-m-advanced-query | 1.0.1 | Restrições/consultas | Independente do Core visual |
| woocommerce-filltros-avancados | 1.1 | Formulário/controlador de filtros | Tokens no adaptador de catálogo; consulta independente |
| WooCommerce | 11.3.1 | Preços, estoque, sessão, pedidos | Nenhuma transferência de lógica para o Core |
| Fluid Checkout | 5.0.1 | Etapas, validação e atualização do checkout | Independente; somente apresentação do consumidor |
| Elementor / PRO Elements | 4.4.1 / 4.4.0 | Documentos, widgets e renderização | Documentos preservados; nenhuma escrita em seus dados na migração de tokens |
| WP Dark Mode | 5.3.21 | Tema automático atual | Mantido em produção; substituição pertence à validação ARCH-THEME-01 |

Snippets ativos identificados: filtro de marcas, ocultação de drawer legado, total de vendas, responsive-page-home, estoque, integrações Ryviu/avaliações/Dashicons e dois trechos GTM. Não serão movidos automaticamente ao Core.

## Contratos de configuração

1. O consumidor registra os grupos/campos e os componentes em `archgti_mundom/register`.
2. A API completa os valores ausentes com defaults. Chaves desconhecidas, tipos inválidos e limites excedidos são recusados.
3. Salvar rascunho não troca o ponteiro publicado e não grava CSS público.
4. A prévia recebe o config por POST autenticado e retorna um documento para iframe sandbox. Não compartilha a origem administrativa.
5. Publicar valida tipos e contraste, verifica a revisão-base e o hash do rascunho, adquire um lock, grava CSS imutável e uma revisão privada e só então troca o ponteiro publicado em uma opção.
6. Restaurar não apaga nem reescreve uma revisão anterior: cria uma nova publicação com a configuração escolhida.
7. Exportar inclui apenas campos marcados públicos; importar exige o formato/versionamento e entra como rascunho.

## Integração visual neutra e fallback

Os primeiros consumidores migrados são catálogo 1.1.0, apresentação comercial 1.2.0, conta 2.4.0 e Modal API 1.2.0. Cada plugin mantém os valores atuais como fallback CSS. Se o Core estiver ausente ou incompatível, mantém o próprio carregamento, markup e controladores. A validação de neutralidade deve ocorrer antes de retirar qualquer declaração duplicada.

O cabeçalho, widgets e outros consumidores continuam explicitamente pendentes até seus testes. Registrar uma integração para diagnóstico não a transforma automaticamente em migração concluída.

## Isolamento

Homologação em WordPress 7.1.5 / PHP 8.3, MariaDB 11.4, containers próprios e banco sem dados de clientes. Porta somente 127.0.0.1:8877. Produção: PHP 8.5.13 / MariaDB 11.8.9. Credenciais temporárias do laboratório ficam fora do workspace, em diretório privado. Não copiar wp-config nem dados pessoais da produção.

O Core não usa shell, eval, funções de execução de código ou endpoints de operação genérica. Os callbacks de registro pertencem a código PHP confiável instalado por desenvolvedores; nunca são recebidos do painel ou de arquivos de configuração importados.

## Verificação de continuidade — 27/11/2026

A publicação e a restauração pelo painel foram verificadas em produção, incluindo catálogo paginado. A configuração do operador foi preservada; a revisão de restauração é 11364. O patch 1.0.2 reserva o espaço inicial do editor móvel e renderiza o escopo das integrações no HTML inicial. Os adaptadores de catálogo e compra removem apenas a precedência fixa de 99px nos botões da loja e do checkout.

O relatório `ARCH-CORE-01-VERIFICATION-REPORT.html`, na raiz do workspace de plugins, contém hashes, inventário de consumidores por campo, medições, limitações e rollback. Registrar padrões amplos de configuração em um adaptador não significa que toda propriedade seja aplicada a todo elemento legado. O inventário distingue biblioteca Core, adaptação parcial e integração direta.

## Contraste no motor nativo

O operador desativou o WP Dark Mode e publicou a revisão 11368 durante a validação. Essa seleção foi preservada. O CSS nativo inclui vínculos explícitos para widgets textuais do Elementor, autenticação MundoM, rótulos de variação, preços/totais, estados e menus legados. As regras usam tokens, ficam sob `body.ag-native-theme` e não implementam varredura nem recoloração por JavaScript. A prévia nativa recebe o mesmo marcador de tema. Esses vínculos representam integração visual parcial de consumidores adicionais, sem ampliar os quatro registros da API nem migrar suas regras comerciais.
