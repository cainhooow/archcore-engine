# ArchPanel 1.0.0 — qualificação

O ArchPanel torna-se a entrada padrão de `/wp-admin/`. As rotas equivalentes de catálogo, pedidos, cupons e novo produto abrem os fluxos dedicados; demais telas administrativas recebem navegação, temas e adaptadores. Editores completos mantêm formulários, metaboxes e controles especializados. WordPress e WooCommerce continuam sendo o backend.

## Implementado e validado

- Shell responsivo, drawer, busca, favoritos, conta, notificações e barra móvel com cinco posições e FAB.
- Tema claro, escuro ou sistema por usuário, com tokens administrativos isolados do storefront.
- Dashboard por Analytics nativo, períodos e moeda/fuso da loja, pedidos recentes, estoque e alertas. Blocos carregam independentemente com skeleton contextual e preservação de conteúdo no refresh.
- Pedidos HPOS e armazenamento clássico: listagem, filtros, detalhes, notas, transição confirmada, criação manual nativa e acesso às ações completas/fiscais. Testes com pedidos sintéticos, sem processamento financeiro real.
- Produtos: opção manual ou guiada em cinco etapas, simples e variáveis, preços, atributos, variações, estoque, categorias, fotos e galeria; upload nativo com progresso real, editor completo e preservação de metadados.
- Cupons, clientes registrados e hubs de ferramentas, configurações, mídia e relatórios com permissões nativas. Contas privilegiadas e imagens fiscais privadas são protegidas.
- Modos global, piloto por conta e nativo, nonce e capacidade na configuração global, query de recuperação, constante de desativação e retorno ao painel original.

## Cobertura e limites

A matriz foi obtida pelo menu real de uma sessão administrativa no staging alinhado às fontes dos plugins ativos de produção. Foram abertos 159 destinos com HTTP 200, sem falha fatal. Dois são páginas externas originais dos fornecedores. Seis fluxos de configuração/importação/exportação foram preservados sem executar seus efeitos. “Renderizado” não significa que todas as ações de uma integração foram executadas: pagamentos, comunicações, licenças, APIs externas e ações destrutivas conservam seus controladores e não foram acionados em produção.

As ações comerciais dos módulos dedicados foram testadas com fixtures sintéticas. Links para as listas completas preservam lixeira, agendamentos e ações avançadas. Nove verificações adicionais cobriram filtros sem equivalente, histórico de busca de cupons e acesso às listas originais com shell. O Analytics nativo também foi conferido com métricas carregadas e contraste corrigido.

A nova rodada integrada passou em pedidos (7), operações nativas/fiscal (4), catálogo/mídia/cupons (6), segurança de catálogo (5) e carga parcial real (4). A recuperação e a ausência de assets públicos passaram no smoke de 9 verificações. As evidências anteriores de CPT/HPOS, clientes, capacidades, nonces e contraste são mantidas no checkpoint.

Gutenberg, Elementor, Personalizar e demais canvases em tela cheia preservam o editor nativo e o caminho de retorno. Isso mantém seus recursos especializados; não representa uma reimplementação desses editores. Telas de integrações usam conteúdo e operações originais com o shell/adaptadores.

Foram verificadas oito larguras (320–1920 px), ambos os temas, com 112 combinações de fluxos/telas e 12 combinações adicionais de integrações após correção de contraste e overflow. Capturas móveis e desktop foram inspecionadas. Firefox passou em cinco cenários. WebKit não iniciou por bibliotecas ABI ausentes no host. Não houve validação em aparelhos Android/iOS físicos; as larguras móveis são emulação de navegador desktop.

O criador de conteúdo com IA da Hostinger apresentou `$e is not a function` também na interface original. Dois 401 transitórios observados na página inicial do Loco não se repetiram em três novas aberturas com e sem ArchPanel. Essas ocorrências estão registradas, sem alterações no código dos fornecedores. Credenciais/contas dos serviços externos não foram copiadas para o laboratório.

## Desempenho e comparação

Na mesma rota de configurações, três amostras por interface registraram 520 consultas na maioria das execuções dos dois modos; uma amostra nativa teve 527. Os tempos variaram com o ambiente. Não foram encontrados scripts próprios duplicados nem assets do ArchPanel no storefront. O perfil por amostragem do dashboard registrou cerca de 34 ms de CPU em scripts próprios; não é uma garantia para outros aparelhos ou volumes de dados.

A consulta do mesmo pedido sintético a partir da entrada móvel exigiu quatro cliques no painel original e dois no ArchPanel. A execução automatizada levou aproximadamente 6,3 s e 9,0 s, respectivamente, incluindo rede/renderização. Isso demonstra redução de passos, sem alegar ganho de tempo humano não medido.

## Publicação e recuperação

A atualização autorizada substitui a instalação 0.1.0 já existente. O backup contém o pacote anterior e as opções nativas alteradas, com verificação de integridade. Não depende de restaurar um banco completo sobre pedidos posteriores. A implantação usa lock compartilhado, troca de diretórios e verificação de hashes dos demais plugins. O resultado efetivo da publicação e da conferência de produção é registrado separadamente no checkpoint e na evidência de implantação.

Consulte OPERATIONS.md para recuperação. Backups, fixtures, sessões, credenciais e o harness do laboratório não integram o ZIP distribuído.
