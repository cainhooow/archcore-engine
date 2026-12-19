# ArchGTi — Performance

Versão **1.2.1** · PERF-01 · ArchGTi/Cainhooow.

Adaptação restrita ao runtime automático do WP Dark Mode 5.3.21. Mantém o plugin, dependências, opções e inicialização. O helper de exclusões passa a consultar os ancestrais do elemento com `closest()` em vez de varrer e modificar todos os elementos excluídos a cada regra CSS. Elementos sem correspondência no DOM retornam imediatamente.

O runtime original não é alterado. A cópia compatível é usada somente quando o SHA-256 do arquivo original corresponde a `239f5eb39fcd9e91540f69bdf8d4b6867427d1287406e48894eb965afad395f8`. Qualquer atualização do fornecedor faz o adaptador usar o runtime original, até nova revisão. A versão do asset é 1.0.0.

A classificação de exclusões foi comparada em elementos comuns, raízes excluídas, descendentes, SVG, exclusões manuais, conteúdo AJAX, seletores inválidos e elementos ausentes. O helper não carimba antecipadamente elementos sem relação com a consulta; marca apenas o ancestral correspondente. A aparência deve ser revalidada com mudanças nas exclusões ou no WP Dark Mode.

Não registra endpoints, não altera consultas WooCommerce e não modifica vídeo, dados comerciais, sessão, frete, estoque ou pagamentos. Não troca as configurações dos otimizadores existentes.

## Instalação e reversão

Ativar com `wp plugin activate archgti-performance`. Para reverter, executar `wp plugin deactivate archgti-performance` e invalidar somente as páginas/variantes afetadas e suas referências otimizadas. Não restaurar banco de pedidos ou sessões. Não apagar bundles antigos enquanto páginas em cache ainda puderem referenciá-los.

O relatório da PERF-01 e as evidências ficam no diretório do projeto, fora da raiz pública. Os benchmarks distinguem laboratório, navegação com interação e medições HTTP; os números não são intercambiáveis.

O arquivo JavaScript deriva do WP Dark Mode 5.3.21, sob GPL. A alteração do helper está identificada no cabeçalho do asset.

## Fonte de ícones

A versão 1.1.0 acrescenta a partição Unicode de 16 glifos do subconjunto Remix Icon já existente no cabeçalho. Contornos e métricas foram comparados à fonte completa. A folha original e todas as classes continuam disponíveis; símbolos fora da partição usam a fonte completa automaticamente. A fonte original fica como fallback para carregamento ou suporte incompatível. Fonte Remix Icon 4.6.0, Apache-2.0.

## Primeiro paint e dependências

A versão 1.2.0 prioriza somente a imagem 8833 da home, identificada como LCP, sem lazy loading. Reserva temporariamente o espaço do cabeçalho até a movimentação existente para o body e informa a proporção intrínseca do vídeo mobile para evitar seu tamanho padrão de 300 × 150. Essa reserva só se aplica aos dois arquivos de banner medidos e não muda o tamanho final do cabeçalho. Não recodifica o vídeo.

Na implantação PERF-01, a opção `litespeed.conf.guest_optm` foi desativada após reprodução de erros de dependência de PagBank, fragments e Wishlist com a otimização forçada de visitantes. O cache e o defer normal do LiteSpeed permanecem configurados como antes. O modo visitante também foi desativado após medir navegações extras e a diferença entre as variantes de cache. Essas opções são externas ao plugin: desativar o adaptador não as restaura. O backup privado contém `guest-optm-before.json` e `guest-before.json`; reverter a opção exige também invalidar o HTML otimizado.

A versão 1.2.1 usa uma classe temporária no body e um observador limitado aos filhos diretos, desconectado ao montar o cabeçalho. Isso evita a invalidação de estilos causada por seletores relacionais globais.
