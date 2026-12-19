# ArchGTi MundoM Core

Autor: ArchGTi / Cainhooow. Core 1.0.5 · API pública 1.0.0 · configuração schema 1.

O painel **ArchGTi → MundoM Core** permite editar configurações tipadas, visualizar componentes em um iframe isolado, salvar rascunhos, validar contraste e dependências, publicar revisões e restaurar versões. O rascunho permanece privado. O estado de implantação e os resultados por ambiente constam no manifesto e no relatório técnico.

A capacidade manage_archgti_mundom é adicionada ao administrador na ativação. Clientes, editores e gerentes da loja não recebem essa permissão automaticamente. REST exige autenticação, capacidade e nonce; importação somente de configuração tipada, sem código executável.

Os consumidores mantêm os valores visuais originais como fallback. A primeira integração inclui catálogo, apresentação comercial, conta e Modal API; consultas, sessões, pedidos, estoque, frete e pagamentos continuam em seus módulos responsáveis.

Os tokens publicados têm arquivo imutável por SHA-256. Folhas até 8 KiB também seguem no HTML, uma única vez, sem requisição adicional. Apenas campos públicos entram no CSS/exportação. Tokens não são enviados para agregação/critical CSS; o adaptador WP Dark Mode preserva as cores semânticas sem percorrer o DOM.

O modo nativo de tema permanece bloqueado enquanto WP Dark Mode estiver ativo. O deploy inicial usa compatibilidade e não desativa o tema atual. A migração completa pertence à ARCH-THEME-01.

Ver docs/ARCHITECTURE.md e docs/DEVELOPER-API.md no pacote de desenvolvimento. O diretório tests é destinado exclusivamente ao laboratório localhost e não integra o pacote de produção.

No motor nativo, os vínculos CSS para apresentação legada cobrem rótulos de variação, preços e totais, formulários de autenticação, widgets textuais do Elementor e carrinho lateral. As regras usam tokens semânticos, são restritas a `body.ag-native-theme` e não executam recoloração ou varredura do DOM. Isso não registra automaticamente esses plugins como consumidores completos da API.
