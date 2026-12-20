<?php
defined('ABSPATH') || exit;
/*
 * Ajuda do ArchPanel (MUNDO-149): uma tela pesquisável, sem código extra no navegador.
 * Lista só o que a conta pode abrir. Toda tela registrada precisa de descrição (a própria `help` ou a daqui):
 * tests/help.php falha quando uma tela nova chega sem explicação.
 */

/** Explicações das telas que não trazem `help` própria. @return array<string,string> */
function archpanel2_help_screens(): array {
    return [
        'inicio' => 'Primeira tela: o que precisa de atenção hoje, com atalhos para resolver.',
        'painel' => 'Números do dia que alimentam a tela inicial.',
        'categorias-de-produto' => 'Organize os produtos em grupos que o cliente usa para navegar na loja.',
        'tags-de-produto' => 'Palavras para agrupar produtos, como “lançamento”.',
        'marcas' => 'Marcas dos produtos, usadas em filtros e páginas da loja.',
        'cupons' => 'Crie descontos e defina validade, limite de uso e em quais produtos valem.',
        'paginas' => 'Páginas institucionais, como Sobre e Trocas.',
        'posts' => 'Notícias e textos do blog.',
        'categorias-de-posts' => 'Grupos dos textos do blog.',
        'tags-de-posts' => 'Palavras para relacionar textos do blog.',
        'padroes-sincronizados' => 'Blocos reutilizados em várias páginas: mude uma vez e todas acompanham.',
        'comentarios' => 'Aprove, responda ou descarte comentários do blog.',
        'menus-de-blocos' => 'Menus usados por temas de blocos.',
        'menus' => 'Itens e ordem dos menus da loja.',
        'midia' => 'Fotos e arquivos enviados. Preencha o texto alternativo para quem não vê a imagem.',
        'entregas' => 'Entregas de mensagens das campanhas e contatos bloqueados.',
        'desempenho-marketing' => 'Resultado dos envios de campanhas.',
        'resultados-conversao' => 'Resultado das campanhas exibidas na loja.',
        'modelos' => 'Textos prontos usados nas campanhas por e-mail.',
        'segmentos' => 'Grupos de clientes para escolher quem recebe uma campanha.',
        'avaliacoes' => 'Aprove, responda ou recuse avaliações de produtos.',
        'satisfacao' => 'O que os clientes disseram depois da compra.',
        'impostos-classes' => 'Grupos de alíquotas para produtos tributados de formas diferentes.',
        'impostos-aliquotas' => 'Percentuais cobrados por estado e cidade.',
        'downloads-relatorio' => 'Downloads feitos de produtos digitais.',
        'config-loja' => 'Endereço da loja e dados usados no cálculo de frete e imposto.',
        'config-privacidade' => 'Texto e página da política de privacidade.',
        'config-estoque' => 'Regras de estoque: reserva, avisos e o que acontece quando um item esgota.',
        'config-downloads' => 'Como os arquivos de produtos digitais são entregues.',
        'unidade-registro' => 'Endereço, horários e contato da loja de Registro.',
        'unidade-pariquera' => 'Endereço, horários e contato da loja de Pariquera-Açu.',
        'config-checkout' => 'Campos e regras da finalização da compra.',
        'config-produtos' => 'Avaliações e downloads dos produtos.',
        'mensagens-whatsapp' => 'Textos prontos dos botões de WhatsApp.',
        'suporte-archgti' => 'Como falar com o suporte técnico.',
        'config-email-aparencia' => 'Endereço de resposta e imagem do topo dos e-mails.',
        'config-pdv' => 'Dados impressos ou usados na venda no balcão.',
        'integracoes-loja' => 'Integrações registradas na loja.',
        'config-loja-extras' => 'Opções adicionais de catálogo, estoque e contas.',
        'config-geral' => 'Nome, endereço, fuso horário e formato de data do site.',
        'config-simulador-frete' => 'Calculadora de frete exibida na página do produto.',
        'config-leitura' => 'Página inicial do site e visibilidade para buscadores.',
        'config-discussao' => 'Regras de comentários.',
        'config-escrita' => 'Padrões usados ao criar textos.',
        'consentimento' => 'Aviso de cookies e escolhas do visitante.',
        'diagnostico' => 'Verificações e tarefas de manutenção da loja.',
        'registros' => 'Quem fez o quê no painel.',
        'status-woocommerce' => 'Dados técnicos da loja para suporte.',
        'relatorio-estoque' => 'Situação do estoque por produto.',
        'config-modulos' => 'Ligue ou desligue recursos opcionais.',
        'video-config' => 'Como os vídeos enviados são otimizados.',
        'videos-fila' => 'Vídeos aguardando ou em processamento, com o resultado de cada um.',
        'videos-descoberta' => 'Localiza vídeos existentes que ainda podem ser otimizados.',
        'checkout-brasil' => 'Campos brasileiros da finalização da compra, como CPF e endereço.',
        'temas' => 'Temas instalados no site.',
        'saude-testes-remotos' => 'Testes do WordPress que dependem de serviços externos, executados um a um.',
        'relatorio-clientes' => 'Quantidade e alcance de clientes da loja.',
    ];
}

/** Passo a passo das rotinas principais: [tela, tarefa, passos, atenção]. */
function archpanel2_help_guides(): array {
    return [
        ['pedidos', 'Atender um pedido', 'Abra o pedido, confira pagamento, itens e endereço. Use a situação do pedido para registrar o andamento.', '“Concluído” não prova que o pagamento entrou: confira a transação no meio de pagamento.'],
        ['produtos', 'Cadastrar um produto', 'Crie o produto, envie as fotos, informe preço, estoque e peso/medidas. Para tamanho ou cor, use variações. Salve e confira na loja.', 'Sem peso e medidas o frete pode não ser calculado.'],
        ['separacao', 'Separar um pedido pago', 'Abra o pedido na lista, confira cada item, a embalagem, o peso e as medidas e registre a conferência.', 'Com a conferência ligada, o despacho só é liberado depois dela.'],
        ['retiradas', 'Retirada na loja', 'Marque como pronta quando o pedido estiver separado. Na entrega ao cliente, confirme a retirada (com PIN, se ativado).', 'Se o cliente não vier, registre o não comparecimento.'],
        ['entregas-loja', 'Entrega pela própria loja', 'Atribua motorista e dia, acompanhe a rota e confirme a entrega ou registre a ocorrência.', ''],
        ['pos-venda', 'Troca ou devolução', 'Abra o pedido de troca, responda ao cliente e mude o andamento conforme a peça chega.', 'Esta tela não devolve dinheiro, não gera etiqueta e não mexe no estoque.'],
        ['reembolsos', 'Registrar um reembolso', 'Primeiro devolva o dinheiro no meio de pagamento; depois registre aqui, no pedido certo.', 'O registro manual só anota: não devolve dinheiro.'],
        ['cupons', 'Criar um cupom', 'Informe o código, o tipo e o valor do desconto, a validade e o limite de usos. Salve.', 'Teste o cupom no carrinho antes de divulgar.'],
        ['vitrine', 'Montar uma coleção', 'Adicione um grupo, dê um nome, fixe os produtos na ordem desejada e, se quiser, escolha como completar as vagas. Deixe como rascunho até conferir a prévia; depois desmarque e salve.', 'A prévia só atualiza depois de salvar.'],
        ['vitrine', 'Agendar ou repetir uma seleção', 'No grupo, escolha os produtos agendados, o início e o fim. Em “Repetir”, escolha toda semana, todo mês ou todo ano. Confira as datas no Calendário da vitrine.', 'Repetição exige uma data de fim.'],
        ['vitrine', 'Montar um look', 'No grupo, fixe as peças, marque quais são opcionais, indique substitutas e envie a capa. Salve e, no Studio, use “Compre o look” com o Código do grupo.', 'Se uma peça obrigatória esgotar sem substituta da mesma categoria, o look sai da loja.'],
        ['studio', 'Editar uma página da loja', 'Escolha a página, altere os blocos, confira no celular e publique.', 'Salvar rascunho não muda a loja; publicar muda.'],
        ['campanhas', 'Enviar uma campanha', 'Crie o texto, escolha o grupo de clientes, envie um teste para você e só então aprove o envio conferindo a quantidade de destinatários.', 'Envio aprovado não pode ser desfeito. Só recebe quem consentiu.'],
        ['entrega-zonas', 'Configurar frete', 'Crie a zona pela região, adicione as formas de entrega e os valores. Confira no Diagnóstico de entrega.', ''],
        ['usuarios', 'Dar acesso a uma pessoa', 'Crie a conta com a função adequada. A pessoa define a própria senha em “Esqueci minha senha”.', 'Dê só o acesso necessário para o trabalho.'],
    ];
}

/** Telas que a conta atual pode abrir, com explicação. @return array<int,array{id:string,module:string,label:string,text:string}> */
function archpanel2_help_index(): array {
    $extra = archpanel2_help_screens();
    $out = [];
    foreach (\ArchGTi\Panel2\Api::schema()['screens'] as $screen) {
        $def = \ArchGTi\Panel2\Registry::get($screen['id']);
        if (!$def || $screen['id'] === 'ajuda') continue;
        $out[] = ['id' => $screen['id'], 'module' => (string) $screen['module'], 'label' => (string) $screen['label'], 'text' => (string) (($def['help'] ?? '') !== '' ? $def['help'] : ($extra[$screen['id']] ?? ''))];
    }
    return $out;
}

archpanel2_view(['id' => 'ajuda', 'label' => 'Ajuda', 'module' => 'Início', 'icon' => 'book', 'order' => 90, 'cap' => 'read',
    'help' => 'Como fazer as rotinas da loja. Aparecem só as telas que a sua conta pode abrir.',
    'filters' => [['key' => 'busca', 'label' => 'Buscar na ajuda']],
    'blocks' => static function (array $params) {
        $term = remove_accents(mb_strtolower(trim((string) ($params['busca'] ?? ''))));
        $has = static fn(string ...$texts): bool => $term === '' || str_contains(remove_accents(mb_strtolower(implode(' ', $texts))), $term);
        $screens = [];
        foreach (archpanel2_help_index() as $s) $screens[$s['id']] = $s;
        $guides = [];
        foreach (archpanel2_help_guides() as [$id, $task, $steps, $warn]) {
            if (isset($screens[$id]) && $has($task, $steps, $warn, $screens[$id]['label'])) $guides[] = ['cells' => [$task, $screens[$id]['label'], $steps, $warn], 'to' => $id];
        }
        $rows = [];
        foreach ($screens as $s) if ($has($s['module'], $s['label'], $s['text'])) $rows[] = ['cells' => [$s['label'], $s['module'], $s['text']], 'to' => $s['id']];
        return [
            ['type' => 'table', 'title' => 'Como fazer', 'columns' => ['Tarefa', 'Tela', 'Passos', 'Atenção'], 'rows' => $guides, 'empty' => 'Nenhuma rotina com esse termo.'],
            ['type' => 'table', 'title' => 'Para que serve cada tela', 'columns' => ['Tela', 'Área', 'Para que serve'], 'rows' => $rows, 'empty' => 'Nenhuma tela com esse termo.'],
        ];
    },
]);
