#!/usr/bin/env python3
"""Inventário de paridade nativa: telas legadas (inventario-bruto.json) × telas nativas. Gera PARIDADE.md e tests/parity.json.
Só conta como nativa a tela que cobre a função principal com interface própria; moldura (iframe) nunca conta."""
import json, re, pathlib, sys
root = pathlib.Path(__file__).resolve().parent.parent
ev = root.parent / '.codex-work/cro-claude/archpanel2'
inv = json.loads((ev / 'inventario-bruto.json').read_text())
src = ''.join(p.read_text() for p in (root / 'src').rglob('*.php'))
N, P, L, S = 'nativa', 'parcial', 'legado', 'bloqueada'
# (regex sobre "menu|rótulo|destino") -> (status, tela nativa, nota)
R = [
 (r'^Painel\|Início', N, 'inicio', ''), (r'update-core', N, 'atualizacoes', ''),
 (r'^Site Kit', L, '', 'OAuth do Google: exige conta real e tela do Google'),
 (r'^Elementor|^Modelos', L, '', 'Não recriar por decisão do operador; substituição progressiva pertence ao ArchCore'),
 (r'^Posts\|Todos|post-new\.php$|^Posts\|Adicionar', N, 'posts', ''), (r'taxonomy=category', N, 'categorias-de-posts', ''), (r'taxonomy=post_tag', N, 'tags-de-posts', ''),
 (r'^Mídia\|(Library|Adicionar)', N, 'midia', ''), (r'video-optimizer', N, 'video-config/videos-fila/videos-descoberta', 'Adaptador do serviço proprietário; originais preservados'),
 (r'^Páginas', N, 'paginas', 'Corpo em HTML; sem editor de blocos'),
 (r'^WooCommerce\|Início', N, 'inicio', ''), (r'wc-orders', N, 'pedidos', ''), (r'agce_campaign', N, 'campanhas-loja', 'Contrato REST público do Conversion Engine'),
 (r'agce-business', N, 'unidade-registro', ''), (r'agce-provider', N, 'suporte-archgti', ''), (r'path=/customers', N, 'clientes', ''),
 (r'coupons-moved|shop_coupon', N, 'cupons', ''), (r'^Melhor Envio.*Token', N, 'melhor-envio-token', 'Troca de token pelo serviço proprietário; valores nunca exibidos'), (r'melhor-integrador|^Melhor Envio', P, 'melhor-envio-config/melhor-envio-conta', 'Configuração nativa; OAuth real, pedidos de etiquetas e transações permanecem no serviço oficial'),
 (r'wc-reports', N, 'relatorio-vendas', ''), (r'wc-settings', N, 'config-loja', 'Abas aplicáveis e integrações estão discriminadas abaixo'),
 (r'agce-report', N, 'resultados-conversao', 'Mesma fonte agce_report, sem reabrir conciliação financeira'), (r'wc-status', N, 'status-woocommerce/ferramentas-woocommerce', 'Relatório exportável e ferramentas permitidas; não inclui exclusão em massa de dados'),
 (r'wc-addons|path=/extensions', L, '', 'Catálogo comercial externo; redundante à gestão de plugins e fora do produto nativo'),
 (r'^Produtos\|(Todos|Adicionar)', N, 'produtos', ''), (r'product_brand', N, 'marcas', ''), (r'product_cat', N, 'categorias-de-produto', ''), (r'product_tag', N, 'tags-de-produto', ''),
 (r'product_attributes', N, 'atributos', ''), (r'product-reviews', N, 'avaliacoes', ''),
 (r'^Fluid Checkout\|Configurações', P, 'fluid-checkout-config', 'Operação nativa; funcionalidades Pro e editor visual permanecem no fornecedor'), (r'^Fluid Checkout', L, '', 'Painel comercial e editor visual do fornecedor; não recriar'),
 (r'analytics/overview|analytics/revenue', N, 'vendas-resumo', ''), (r'analytics/(products|variations|categories)', N, 'vendas-produtos', ''), (r'analytics/orders', N, 'vendas-situacao', ''),
 (r'analytics/coupons', N, 'vendas-pagamento', ''), (r'analytics/taxes', N, 'vendas-situacao', 'Impostos por estado'), (r'analytics/stock', N, 'vendas-estoque', ''),
 (r'analytics/downloads', N, 'downloads-relatorio', 'Agregados do log nativo, sem dados pessoais'), (r'analytics/settings', L, '', 'Configuração da interface substituída; não recriar funcionalidade redundante'),
 (r'path=/marketing$|^Marketing\|Visão', N, 'desempenho-marketing/resultados-conversao', ''), (r'google/start', L, '', 'Conexão OAuth com o Google Merchant'),
 (r'themes\.php', N, 'temas', ''), (r'site-editor|font-library|widgets\.php', L, '', 'Composição pública pertence ao ArchCore; não recriar neste ciclo'), (r'nav-menus', N, 'menus', ''),
 (r'plugins\.php', N, 'plugins', ''), (r'plugin-install', N, 'instalar-plugin', 'Catálogo oficial HTTPS, capacidade install_plugins, confirmação e sem ativação automática'),
 (r'^Snippets', L, '', 'Gestão de código executável mantém o fornecedor sob permissão nominal; não duplicar editor de código no painel'),
 (r'users\.php|user-new', N, 'usuarios', ''), (r'profile\.php', N, 'meu-perfil', ''),
 (r'tools\.php\?page=action-scheduler', N, 'acoes-agendadas', ''), (r'tools\.php$', N, 'diagnostico', ''), (r'export\.php', N, 'exportar-conteudo', 'WXR pelo export_wp nativo; sem pedidos, clientes ou segredos'), (r'import\.php', L, '', 'Depende do importador oficial WXR ou de importadores especializados; não duplicar parser proprietário'),
 (r'site-health', N, 'saude-wordpress/saude-testes-remotos', 'Testes nativos diretos; consultas externas individuais sob demanda'), (r'export-personal-data|erase-personal-data', N, 'solicitacoes-de-dados', ''),
 (r'theme-editor|plugin-editor', S, '', 'Editores de arquivo desligados por segurança'),
 (r'options-general\.php$', N, 'config-geral', ''), (r'options-connectors', L, '', 'Conectores de IA do WordPress'), (r'options-writing', N, 'config-escrita', ''), (r'options-reading', N, 'config-leitura', ''),
 (r'options-discussion', N, 'config-discussao', ''), (r'options-media', N, 'config-midia', ''), (r'options-permalink', N, 'config-links', ''), (r'options-privacy', N, 'config-privacidade', ''),
 (r'akismet', L, '', 'Chave e serviço do Akismet'), (r'fluent-mail', P, 'smtp-conexoes', 'Diagnóstico nativo; credenciais, OAuth e roteamento completo permanecem no provedor'), (r'page=agco', N, 'consentimento', ''),
 (r'^Loco Translate', L, '', 'Editor de traduções de terceiro'),
]
WC = {'Geral': (N, 'config-loja/config-moeda', 'Endereço, impostos, países e geolocalização'), 'Produtos': (N, 'config-estoque/config-produtos', ''), 'Entrega': (N, 'entrega-zonas', ''), 'Pagamentos': (N, 'pagamentos', 'Campos de gateway com tipos próprios continuam no legado'),
      'Contas e privacidade': (N, 'config-contas/config-retencao', 'Compostos number/unit conservados; nenhuma rotina de exclusão é executada ao salvar'), 'E-mails': (N, 'emails-loja', ''), 'Integração': (N, 'integracoes-loja', 'Adaptador MaxMind com segredo somente para troca'),
      'Visibilidade do site': (N, 'config-visibilidade', ''), 'Ponto de venda': (L, '', 'Aplicativo próprio'), 'Fluid Checkout': (P, 'fluid-checkout-config', 'Configuração operacional nativa; recursos Pro e editor visual do fornecedor'), 'Avançado': (N, 'config-paginas/config-endpoints/webhooks/api-chaves/recursos-woocommerce', 'Migrações de armazenamento e recursos com dependência seguem protegidos')}
WT = {'Status do sistema': (N, 'status-woocommerce', 'Relatório nativo com exportação CSV'), 'Ferramentas': (N, 'ferramentas-woocommerce', 'Limpezas e recriação de páginas via API nativa; exclusão em massa de dados não recriada'), 'Logs': (N, 'logs-woocommerce', ''), 'Ações agendadas': (N, 'acoes-agendadas', '')}
rows = []
for m in inv['wp']:
    for label, href in m['items']:
        href = re.sub(r'https?://[^/]+/wp-admin/', '', href); key = f"{m['menu']}|{label}|{href}"
        hit = next(((s, n, t) for rx, s, n, t in R if re.search(rx, key)), (L, '', 'Sem mapeamento'))
        rows.append(('WP', key, *hit))
for k, (s, n, t) in WC.items(): rows.append(('WooCommerce > Configurações', k, s, n, t))
for k, (s, n, t) in WT.items(): rows.append(('WooCommerce > Status', k, s, n, t))
seen, uniq = set(), []
for r in rows:
    if r[1] in seen: continue
    seen.add(r[1]); uniq.append(r)
bad = [r for r in uniq if r[3] and not r[3].startswith('unidade-') and any(f"'id' => '{i}'" not in src and f"'id' => \"{i}\"" not in src and f"'{i}'" not in src and f'ap2_taxonomy_resource(\'{i}\'' not in src for i in r[3].split('/'))]
if bad: sys.exit('telas nativas inexistentes: ' + ', '.join(f'{r[1]}→{r[3]}' for r in bad))
from collections import Counter
c = Counter(r[2] for r in uniq); total = len(uniq)
(ev / 'tests').mkdir(exist_ok=True)
(ev / 'tests/parity.json').write_text(json.dumps({'total': total, **c, 'native_pct': round(c[N] / total * 100, 1), 'native_or_partial_pct': round((c[N] + c[P]) / total * 100, 1)}, indent=1))
f = ev.joinpath('tests/parity.json').read_text()
out = [f'# ArchPanel 2.0 — paridade nativa com o admin atual', '', 'Dois indicadores, nunca misturados:',
 '- **Matriz funcional original:** 112 capacidades (CAPABILITY-MATRIX.md). Medida de funcionalidade que o 2.0 se propôs; **não** mede paridade.',
 f'- **Paridade nativa real (este arquivo):** {total} telas legadas acessíveis. **Moldura (iframe) não conta.**', '',
 f'| Situação | Telas | % |', '|---|---|---|'] + [f'| {k} | {c[k]} | {c[k]/total*100:.1f}% |' for k in (N, P, L, S)] + ['',
 f'**Nativa completa: {c[N]/total*100:.1f}%. Nativa completa + parcial: {(c[N]+c[P])/total*100:.1f}%.** Alvo: 100% do tecnicamente viável; o restante está listado abaixo com a limitação exata e segue acessível pelo legado sob permissão (`archpanel_legacy`).', '',
 'Origem do inventário: menus do WordPress num laboratório com os plugins locais (`inventario-bruto.json`); produção pode ter itens a mais (PagBank, Melhor Envio, etc.).', '',
 '| Origem | Tela legada | Situação | Tela nativa | Limitação / observação |', '|---|---|---|---|---|']
for o, k, s, n, t in uniq: out.append(f"| {o} | {k.replace('|', ' › ')} | {s} | {n or '—'} | {t} |")
(ev / 'PARIDADE.md').write_text('\n'.join(out) + '\n'); print(f)
