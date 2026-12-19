# ArchPanel 2.0 — SDK de extensão

Registre tudo dentro da ação `archpanel2/register`. Os módulos nativos (`src/modules/`) usam a mesma API; não há caminho privilegiado. Exemplo executável usado nos testes: `.codex-work/cro-claude/archpanel2/lab/sdk-example.php`.

```php
add_action('archpanel2/register', function () {
    archpanel2_settings([
        'id' => 'lab-config', 'label' => 'Minha extensão', 'module' => 'Extensões', 'icon' => 'plug', 'order' => 200,
        'cap' => 'manage_options',
        'fields' => [['key' => 'phrase', 'label' => 'Frase', 'type' => 'text', 'required' => true]],
        'get' => fn () => ['phrase' => get_option('minha_frase', '')],
        'save' => fn (array $data) => update_option('minha_frase', $data['phrase']) || true,
    ]);
});
```

## Funções

| Função | Uso |
|---|---|
| `archpanel2_resource($def)` | lista + cadastro (CRUD e ações) |
| `archpanel2_settings($def)` | formulário único |
| `archpanel2_view($def)` | painel somente leitura, com ações opcionais |
| `archpanel2_widget(['cap','order','render'])` | bloco na Visão geral; `render` devolve blocos |
| `archpanel2_lookup($id,$cap,$search)` | busca para campos `lookup`; `$search(string $q, array $ids)` |
| `archpanel2_health($rotulo,$fn)` | indicador no Diagnóstico; `$fn` devolve `[bool, string]` |
| `archpanel2_audit($acao,$recurso,$objeto,$campos)` | trilha (só nomes de campos) |
| `archpanel2_options($mapa)` | opções `valor => rótulo` |
| `archpanel2_error($msg,$status,$campos)` | erro exibido na tela e nos campos |

## Recurso

`id`, `label`, `singular`, `module`, `icon`, `order`, `help`, `caps{list,create,update,delete}`, `object_cap($verbo,$id)`, `columns[{key,label,type: image|status}]`, `filters`, `list(q{page,per_page,search,filters}) → {items,total}`, `fields` (lista ou `callable(?$id)`), `defaults`, `get($id)` (valores e `_title`, `_panels`, `_links`, `_status`), `create($data) → id`, `update($id,$data)`, `delete($id)`, `panels_last` (painéis abaixo do formulário), `actions{chave:{label,cap,confirm,danger,bulk,visible,fields,run}}`.

Operação sem capacidade declarada em `caps` não existe: o padrão é negar.

## Campos

`text, textarea, html, json, number, integer, money, boolean, select, multiselect, date, datetime, email, url, password, tags, media, gallery, lookup, repeater, rules, flow, readonly`. Opções: `required, createOnly, hidden, showIf, section, help, options, default`. `showIf` aceita valor ou lista e vale também dentro de `repeater` (que pode ser aninhado). `rules` usa `rule: {fields, values}` e o valor `{match, rules}`; `flow` usa `flow: {components, events, templates, segments, fields, values}` e o valor `{nodes}`. A normalização desses dois é do plugin dono. Campos não declarados são recusados pelo servidor.

## Blocos

`stats, table, chart, text, alerts, image, legacy`. Em `stats`, cada item aceita `note` (ex.: comparação com o período anterior). Tabela com `export: true` ganha o botão "Baixar planilha (CSV)", gerado no navegador.

## Filtros de tela (view)

`'filters' => lista|callable` de campos (`select`, `date`, `showIf`, `default`). A interface mostra a barra, guarda os valores na URL e o servidor os recebe em `blocks($params)`. Exemplo: `src/modules/25-sales-analytics.php`.

## Cadastro guiado (resource)

`'wizard' => lista|callable` com `steps[{id,title,intro,keys[],tips[],showIf,stage,optional,review,checks[]}]`. `keys` são chaves de `fields`; `showIf` mostra a etapa conforme outro campo (ex.: `type`); `stage: 'saved'` exige o registro já criado (a criação ocorre antes dela e a tela segue em `?guiado=<etapa>`). A etapa `review` lista `checks[{label,field,sub,level: required|warn,hint,showIf}]`: `required` bloqueia a publicação. Exemplo: produtos, em `10-catalog.php`.

## Estúdio (editores do Marketing)

`/dashboard/estudio/modelos` e `/dashboard/estudio/automacoes` hospedam os editores visuais originais do Marketing Engine no documento do ArchPanel, com a mesma API `agme/v1`. `Registry` aceita `'href'` na tela para abrir um destino próprio.

## Todas as telas

`/dashboard/telas` lê o menu que o WordPress monta para o usuário e abre cada tela original (plugins inclusive) numa moldura dentro do painel. Exige a autorização de administração legada. Caminhos fora da administração e editores de arquivos são recusados.

## Regras para extensões

A lógica de negócio continua no plugin dono; o adaptador só chama as funções dele. Não devolva segredos em `get`. A interface não aceita HTML ou JavaScript de terceiros. Os rótulos devem ser em PT-BR.

## Extensões nativas e ArchCore Studio (SDK 1)

`archpanel2_extension()` registra uma aplicação do plugin dono em `/dashboard/extensao/<id>/`.
A sessão normal e a capacidade própria são obrigatórias. O documento independente fornece
`#archpanel-extension` e JSON em `#archpanel-extension-boot`: `sdk`, `id`, `rest`, `wp`, `nonce`,
`home`, `login`, `logout`, `base`, `locale`, `version`. Scripts ES modules e CSS precisam estar
sob a URL local de plugins. Não há iframe, HTML de wp-admin ou dependência de Elementor.

```php
add_action('archpanel2/register', static function () {
    archpanel2_extension([
        'id' => 'archcore-studio', 'label' => 'ArchCore Studio', 'module' => 'Conteúdo',
        'cap' => 'manage_archgti_mundom', 'rest_namespace' => 'archcore/v1',
        'script' => plugins_url('assets/studio.js', ARCHCORE_PLUGIN_FILE),
        'styles' => [plugins_url('assets/studio.css', ARCHCORE_PLUGIN_FILE)],
        'version' => ARCHCORE_VERSION,
    ]);
});
```

O ArchCore mantém composição pública, templates, componentes, tokens globais e edição visual.
O ArchPanel mantém hospedagem administrativa, sessão, navegação e auditoria. O dono da extensão
valida capacidades por objeto e nonce em cada endpoint; trata 401 e `rest_cookie_invalid_nonce`
como sessão expirada; usa `private, no-store` e exclusão LiteSpeed nos seus endpoints. O nonce
é o padrão `wp_rest`, não uma credencial que permita acesso sem sessão. Configurações arbitrárias
e segredos não entram no boot. O pacote desta qualificação entrega o SDK e uma fixture sintética,
sem implementar nem publicar o editor ou o redesign da vitrine.

## ArchCore Studio e publicação corretiva

`/dashboard/estudio/layout` consome `archcore/v1/components`, layouts, presets, design, rotas, produtos e termos. Nenhuma lista de tipos de componentes é compilada no editor. Extensões do Core registradas em `archgti_mundom/layout/register` aparecem na próxima abertura do Studio. Declare `label`/`description` e, por propriedade, `label`, `description`, `option_labels` em PT-BR; o inspetor usa os metadados fornecidos e o tipo/schema como fonte. `control=product|products|term|layout` escolhe seletores sem acoplar a UI ao tipo de componente. Os componentes atuais recebem rótulos de propriedades comuns em PT-BR pelo cliente. Defaults, limites e opções continuam pertencendo ao Core.

O editor mantém autosave serializado, histórico local, prévia responsiva, modelos, seletores e revisões/publicação/rollback pelo serviço do Core. A edição e os tokens públicos não são alterados pela escolha de tema administrativo. Mensagens do canvas somente são aceitas da janela do iframe corrente. Importação, validação e renderização do documento continuam no Core. O adaptador administrativo `StudioContract` acrescenta `X-ArchCore-Revision` às respostas de modelos; o editor envia o fingerprint nas mutações. A gravação REST é serializada por modelo e uma versão obsoleta recebe 409, sem substituir o rascunho atual. Consumidores anteriores que não enviam o cabeçalho preservam o contrato; nenhuma regra de renderização ou persistência do Core é duplicada.

Visual QA é obrigatório para qualquer pacote corretivo. O adaptador em `.codex-work/2026-12-06-archpanel-production/visual-qa/` importa `inspect.js` e `provenance.js` do auditor ArchCore; não duplica o motor. A coleta exige todas as rotas descobertas no schema, estados de lista/registro/novo, 375/768/1366/1920px e ambos os temas, JSON e PNG. O gate rejeita erros, falta de cobertura, violações críticas/graves e mudanças de fontes durante/depois da coleta. Elementos completamente recortados por um contêiner rolável ficam registrados com o motivo da exclusão geométrica; a superfície branca da prévia isolada de e-mail é uma exceção visual intencional documentada.

```bash
node .codex-work/2026-12-06-archpanel-production/visual-qa/run.cjs --label=release-final
node .codex-work/2026-12-06-archpanel-production/visual-qa/gate.cjs .codex-work/2026-12-06-archpanel-production/visual-qa/release-final
python archgti-panel2/tests/package.py --visual-gate .codex-work/2026-12-06-archpanel-production/visual-qa/release-final/gate.json --out <diretório-novo>
```

O pacote inclui `assets/archcore-*`, além de `src`, `dist` e `docs`; a montagem anterior omitiria esses assets. A implantação continua via archdeploy, preflight contra a produção atual, backup completo validado e trava exclusiva. Histórico de releases/evidências não é apagado para gerar um corretivo.
