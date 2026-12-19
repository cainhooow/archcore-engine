import type { Screen } from '../types';

/** Ordem e rótulos das áreas de trabalho (blueprint p.2). Quais telas entram em cada uma vem do servidor. */
export const WORKSPACES = [
  { id: 'visao', label: 'Visão geral', icon: 'home' },
  { id: 'vendas', label: 'Vendas', icon: 'cart' },
  { id: 'entrega', label: 'Entregas e retirada', icon: 'truck' },
  { id: 'catalogo', label: 'Catálogo', icon: 'box' },
  { id: 'clientes', label: 'Clientes', icon: 'users' },
  { id: 'marketing', label: 'Marketing', icon: 'send' },
  { id: 'analises', label: 'Análises', icon: 'chart' },
  { id: 'loja', label: 'Loja online', icon: 'store' },
  { id: 'config', label: 'Configurações', icon: 'gear' },
  { id: 'tecnica', label: 'Administração técnica', icon: 'shield' },
] as const;

/** Abas do espaço Análises; cada uma é uma tela de relatório já existente no servidor. */
export const TABS = [
  { id: 'vendas-resumo', label: 'Vendas' },
  { id: 'vendas-produtos', label: 'Produtos' },
  { id: 'vendas-clientes', label: 'Clientes' },
  { id: 'vendas-origem', label: 'Aquisição' },
  { id: 'vendas-pagamento', label: 'Pagamento e entrega' },
];

export const screenPath = (id: string) => (id === 'inicio' ? '/' : '/' + id);
export const workspaceOf = (screen?: Screen) => WORKSPACES.find((w) => w.id === (screen?.workspace ?? 'tecnica'))!;
const groupName = (module: string) => (module === 'E-mails da loja' ? 'E-mails' : module === 'Entrega' ? 'Entregas' : module);

export function navigation(screens: Screen[]) {
  return WORKSPACES.map((w) => {
    const groups = new Map<string, Screen[]>();
    for (const s of screens) if (s.nav && workspaceOf(s).id === w.id) { const g = s.group || groupName(s.module); groups.set(g, [...(groups.get(g) ?? []), s]); }
    const rank = (g: string) => { const i = ['Dia a dia', 'Cadastros', 'Configuração'].indexOf(g); return i < 0 ? 9 : i; };
    return { ...w, groups: w.id === 'entrega' ? [...groups].sort((a, b) => rank(a[0]) - rank(b[0])) : [...groups] };
  }).filter((w) => w.groups.length);
}

export const normalize = (text: string) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();
const SYNONYMS = [
  ['frete', 'entrega', 'envio', 'transportadora', 'motorista', 'melhor envio'],
  ['pagamento', 'pix', 'cartao', 'boleto', 'parcela'],
  ['email', 'e-mail', 'smtp'],
  ['cliente', 'comprador'],
  ['cupom', 'cupons', 'desconto'],
  ['relatorio', 'analise', 'desempenho'],
  ['aparencia', 'tema', 'layout'],
  ['studio', 'estudio', 'editor', 'elementor', 'pagina inicial'],
];

/** 0 = não corresponde. Rótulo vale mais que sinônimo; erro de digitação só é tolerado no rótulo. */
export function score(screen: Screen, query: string): number {
  const q = normalize(query);
  if (!q) return 0;
  const label = normalize(screen.label);
  const text = normalize(`${screen.label} ${screen.module} ${workspaceOf(screen).label} ${screen.help}`);
  if (label.startsWith(q)) return 100;
  if (label.includes(q)) return 80;
  if (q.split(/\s+/).every((word) => text.includes(word))) return 60;
  const group = SYNONYMS.find((g) => g.some((term) => term.startsWith(q) && q.length >= 3));
  // Sinônimos olham nome e módulo, não a ajuda: um "envio" citado no texto não torna a tela de frete.
  if (group?.some((term) => normalize(`${screen.label} ${screen.module}`).includes(term))) return 40;
  if (q.length >= 4) { let at = 0; for (const char of label) if (char === q[at]) at++; if (at === q.length) return 20; }
  return 0;
}

/** Rótulo da ação de criar ("Novo produto", "Nova campanha"). */
export const novo = (nome: string) => `${/^(\S+(ção|dade|gem)|campanha|lista|categoria|tag|página|zona|classe|alíquota|marca)(\s|$)/i.test(nome) ? 'Nova' : 'Novo'} ${nome.toLowerCase()}`;
/** Favoritos guardam a tela (`produtos`) ou o atalho de criar (`produtos/novo`). */
export const ACTION = '/novo';
export const isAction = (id: string) => id.endsWith(ACTION);
export const baseId = (id: string) => (isAction(id) ? id.slice(0, -ACTION.length) : id);
export const favoriteTitle = (id: string, screen: Screen) => (isAction(id) ? novo(screen.singular ?? screen.label) : screen.label);
export const favoritePath = (id: string) => (id === 'inicio' ? '/' : '/' + id);
