# API de desenvolvimento — 1.0.0

Core de referência: 1.0.1. Configuração: schema 1. PHP mínimo: 8.1. Os exemplos são código confiável instalado por desenvolvedores; nenhuma dessas funções pode ser enviada por importação de configurações.

## Registro de uma extensão

O evento ocorre em plugins_loaded, prioridade 20, depois de os arquivos dos plugins ativos terem sido carregados. O consumidor não depende da ordem alfabética dos plugins. Sem o Core, o evento simplesmente não ocorre e os estilos/controladores do consumidor continuam disponíveis.

```php
add_action('archgti_mundom/register', static function ($core) {
    if (version_compare($core->apiVersion(), '1.0.0', '<')) return;
    $core->schema()->group('example.card', 'Meu componente', 'components');
    $core->schema()->register('example.radius', [
        'type' => 'number', 'default' => 24, 'min' => 0, 'max' => 48,
        'step' => 1, 'unit' => 'px', 'css' => '--ag-example-radius',
        'group' => 'example.card', 'label' => 'Arredondamento',
        'owner' => 'example-plugin', 'public' => true,
    ]);
    $core->ui()->register('example.card', [
        'label' => 'Meu componente', 'owner' => 'example-plugin',
        'version' => '1.0.0', 'assets' => ['components'],
        'tokens' => ['surface', 'example.radius'],
        'render' => static fn ($p) => '<section class="ag-card">'
            . esc_html($p['text'] ?? 'Exemplo') . '</section>',
    ]);
    $core->integrations()->register('example-plugin', [
        'label' => 'Meu plugin', 'version' => '1.0.0',
        'requires_api' => '1.0.0', 'components' => ['example.card'],
        'contexts' => ['example-page'], 'settings' => ['example.*', 'dark.*', 'light.*'],
        'active' => static fn () => is_page('exemplo'),
        'urls' => static fn () => [home_url('/exemplo/')],
    ]);
});
add_action('archgti_mundom/enqueue', static function ($assets) {
    if (is_page('exemplo')) {
        $assets->enqueue('components');
        $assets->enqueue('ui'); // Necessário para interações; não para HTML estático.
    }
});
```

Para usar o raio específico do exemplo, o CSS do consumidor declara `border-radius:var(--ag-example-radius,24px)`. Registrar a opção não aplica CSS a seletores arbitrários: o contrato exige que o consumidor utilize o token. A presença de uma integração no diagnóstico também não transfere suas regras de negócio ao Core.

Os arquivos reais includes/core-integration.php de catálogo, apresentação comercial, conta e Modal API são exemplos completos em uso. Seus controles aparecem automaticamente nos grupos do painel.

## Configurações e migrações

- Tipos: color (HEX de seis dígitos), number (limites/passo), enum (choices) e boolean. Chaves desconhecidas são recusadas.
- Grupos: sections colors, typography, components e layout. Campos admitem label, description, owner e public.
- CSS: nomes começam por --ag-. A unidade faz parte da definição confiável, nunca do valor recebido do painel.
- Um callback PHP validate pode impor validação adicional; serialize pode transformar enums em valores CSS. A saída não pode escapar da declaração nem conter url, import, expression ou tags.
- Campos com public=false não entram no CSS nem na exportação pública. Os endpoints de administração continuam restritos pela capacidade dedicada.
- Novos campos de uma extensão recebem seus defaults ao normalizar o estado e o rascunho. A restauração de revisões antigas também completa campos novos. Essa migração aditiva foi testada de 49 para 59 campos.
- O formato inicial é schema 1. Importações de versões desconhecidas são recusadas; uma futura migração de schema exige implementação e testes próprios. Não há execução de código recebido por importação.
- Se uma extensão foi removida, suas chaves deixam de ser editáveis. Para restaurar uma revisão com chaves dessa extensão, reative a versão compatível antes de restaurar. Não remova silenciosamente configurações de uma revisão antiga.

Validações cruzadas podem acrescentar verificações pelo filtro archgti_mundom/config_checks, que recebe a lista de verificações e a configuração normalizada. Cada verificação informa message e passed. Dependências de assets e componentes também são verificadas antes da publicação.

## Componentes PHP

```php
$ui = archgti_mundom()->ui();
echo $ui->render('button', ['text' => 'Continuar', 'href' => '/exemplo/']);
echo $ui->render('field', ['name' => 'contact_name', 'label' => 'Nome', 'required' => true]);
echo $ui->render('select', ['name' => 'size', 'choices' => ['p'=>'P','m'=>'M'], 'value'=>'m']);
echo $ui->render('table', [
    'caption'=>'Resumo', 'columns'=>['name'=>'Nome','status'=>'Estado'],
    'rows'=>[['name'=>'Exemplo','status'=>'Disponível']],
]);
echo $ui->render('tabs', ['items'=>[
    ['label'=>'Descrição','content'=>'<p>Descrição escapada com wp_kses_post.</p>'],
    ['label'=>'Informações','content'=>'<p>Informações adicionais.</p>'],
]]);
echo $ui->render('pagination', ['current'=>2,'total'=>30]);
```

O renderizador produz HTML; o consumidor solicita os assets antes de wp_head. O registro de assets no componente é metadado para integração e diagnóstico, não um carregador remoto automático. Estão implementados button, field, textarea, select, checkbox, card, badge, alert, modal, table, skeleton, tabs, pagination, quantity, loading, empty e tooltip.

Button aceita appearance=consumer para reutilizar a saída escapada com a classe visual do proprietário. A ação Explorar produtos no carrinho vazio já utiliza essa opção, preservando o filtro WooCommerce do destino. Não substitua woocommerce_template_loop_add_to_cart por uma aproximação: preço, disponibilidade, tipos de produto e hooks continuam com WooCommerce.

Campos preservam controles nativos. Tabelas recebem colunas/linhas; abas recebem itens; paginação recebe current/total e emite um evento para o consumidor carregar seus dados. Conteúdo rico passa por wp_kses_post; atributos de evento não são aceitos.

## Assets e conteúdo dinâmico

Assets::register aceita id, type (style/script), src, dependencies, version e owner. Dependências usam IDs do Core, incluindo tokens, components e ui. Os handles WordPress recebem o prefixo archgti-mundom-. Ciclos e dependências ausentes são diagnosticados. Scripts são carregados com defer e no rodapé.

Os quatro adaptadores atuais solicitam apenas tokens nas páginas em que seus estilos já estão enfileirados. O Core não acrescenta seu ui.js aos controladores comerciais existentes em modo de compatibilidade.

```javascript
const api = window.ArchGTiMundoM;
api.components.register('example.counter', (element) => {
    element.dataset.mounted = 'true';
});
// Depois de inserir conteúdo por AJAX, passe apenas o contêiner inserido:
document.dispatchEvent(new CustomEvent('archgti:content-ready', {
    detail: { root: document.querySelector('#resultado-atualizado') }
}));
```

Cada componente é montado uma vez por elemento, com WeakMap. Não há observador global de DOM no Core. As APIs expostas são ui.open/close, components.register/mount, theme.get/set e events.emit. Eventos: archgti:modal:open, archgti:modal:close, archgti:tab:changed, archgti:paginate e archgti:theme:changed. Paginação informa detail.page; carregar produtos/pedidos pertence ao consumidor.

## Publicação e cache

Salvar rascunho exige base_revision; publicar exige também o hash draft_version revisado. O lock e a comparação da revisão impedem uma publicação concorrente silenciosa. CSS validado é gravado em arquivo temporário, renomeado atomicamente e identificado por SHA-256. Somente depois a opção publicada é trocada. Restaurar cria uma nova revisão, sem reescrever a anterior.

Tokens até 8 KiB seguem uma vez no HTML, protegidos de agregação/critical CSS. O arquivo imutável continua disponível. Folhas maiores usam o arquivo versionado. A ponte de compatibilidade protege apenas os proxies das variáveis --ag- contra o WP Dark Mode 5.3.21, sem recolorir elementos ou mudar opções desse plugin.

Integrações declaram settings (padrões de chaves), active e urls para invalidação. URLs precisam ter a mesma origem/porta do site, usar HTTP(S) e não conter autenticação ou query. O filtro archgti_mundom/catalog_urls permite completar rotas específicas.

Um consumidor presente em todas as páginas declara html_scope=site. No WP Compress isso invalida apenas HTML, inclusive variantes paginadas/filtradas; CSS, JS, cache de objetos e sessões são preservados. Consumidores locais invalidam as URLs declaradas. LiteSpeed usa tags dos consumidores. O endpoint autenticado de diagnóstico retorna a última operação com escopo, provedores e avisos. O evento archgti_mundom/invalidate_urls permite integrar outros provedores; não faça flush de objetos ou sessões.

## Administração e tema

A capacidade é manage_archgti_mundom, atribuída aos administradores na ativação. Outras funções exigem concessão explícita e continuam sujeitas à política de acesso ao painel do WooCommerce. Todos os endpoints archgti-mundom/v1 exigem autenticação, capacidade e nonce REST; respostas são private/no-store. O limite de importação é 128 KiB.

O iframe da prévia usa sandbox sem same-origin. Links e envios comerciais são bloqueados; os componentes de demonstração continuam interativos. O rascunho não grava CSS público.

O modo compatibility mantém o motor atual. O modo native usa data-ag-theme, paletas explícitas, preferência do sistema e persistência opcional. A publicação do modo nativo é bloqueada se WP Dark Mode estiver ativo, inclusive em rede. A migração completa do site pertence à ARCH-THEME-01 e não é presumida pela existência da infraestrutura.

## Testes

Os scripts tests/contracts.php e tests/cache-scope.php só executam em WP-CLI com home localhost. Não devem ser usados em produção. A suíte de navegador e o manifesto de implantação ficam nas evidências do projeto; o relatório distingue laboratório e produção e registra os consumidores ainda pendentes.

## Verificação de release e compatibilidade

Release de continuidade: Core 1.0.5; API pública 1.0.0 e schema 1 permanecem compatíveis. O CSS de tokens de produção continua imutável por SHA-256. A revisão de configuração muda apenas por publicação/restauração, sem depender da versão do plugin. Alterações de assets dos consumidores requerem invalidar HTML dos seus contextos; preservar CSS/JS derivados e sessões.

A tabela de consumidores do relatório de 27/11/2026 distingue campos usados pela biblioteca compartilhada dos consumidos pelos quatro adaptadores. As paletas claras e as preferências do motor nativo devem ser homologadas fora do WP Dark Mode; não ativar um segundo motor em produção para tornar esses campos visíveis.

As prévias de configuração nativa incluem `ag-native-theme` no body do iframe. Os vínculos de compatibilidade nativa pertencem ao CSS público já versionado; novos fragmentos recebem as cores por cascata, sem observador adicional. O WP Dark Mode permanece instalado, mas estava desativado pelo operador na verificação final.
