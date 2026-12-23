export type Option = { value: string; label: string };
export type Field = {
  key: string; label: string; type: string; required?: boolean; options?: Option[]; help?: string; section?: string;
  showIf?: Record<string, unknown>; fields?: Field[]; hidden?: boolean; fixed?: boolean; compact?: boolean; static?: boolean; sortable?: boolean;
  source?: string; multiple?: boolean; storage?: string; illustration?: string; max?: number; min?: number; default?: unknown;
  rule?: import('./ui/rules').RuleOptions; flow?: import('./ui/flow').FlowOptions;
};
export type Action = { id: string; label: string; confirm: string; danger: boolean; bulk: boolean; featured?: boolean; fields: Field[] };
export type Screen = { href?: string; component?: string; id: string; type: 'resource' | 'settings' | 'view'; label: string; module: string; icon: string; nav: boolean; help: string; workspace?: string; group?: string; create?: boolean; singular?: string };
export type Favorite = { id: string; label?: string };
export type Preferences = { theme?: string; favorites?: Favorite[]; recent?: string[]; widgets?: { id: string; on: boolean; size?: string }[] };
export type Link = { label: string; url?: string; legacy?: string; to?: string; external?: boolean };
export type Block = {
  type: 'stats' | 'table' | 'chart' | 'text' | 'alerts' | 'image' | 'legacy' | 'preview' | 'lines'; html?: string; text_alt?: string; title?: string; note?: string; collapsed?: boolean; ext?: boolean; totals?: { label: string; value: string }[]; empty?: string; text?: string; url?: string;
  items?: { label?: string; value?: string; text?: string; to?: string; note?: string; delta?: string; icon?: string; key?: string }[]; export?: boolean; columns?: string[]; id?: string; kind?: 'line'; money?: boolean; rows?: { cells: string[]; to?: string }[];
  points?: { label: string; value: number }[]; links?: { label: string; path: string }[];
};
export type Listing = {
  summary?: { label: string; value: string; note: string; set: Record<string, string> }[];
  items: Record<string, string>[]; total: number; page: number; per_page: number; label: string; singular: string; help: string; upload?: boolean;
  columns: { key: string; label: string; type?: string }[]; filters: { key: string; label: string; options: Option[] }[];
  can: { create: boolean; open: boolean }; bulk: Action[];
};
export type Values = Record<string, unknown>;
export type RecordData = {
  id: string; values: Values; fields: Field[]; revision: string; title: string; singular: string; label: string; panelsLast?: boolean; editor?: { tabs?: boolean; publish?: boolean; form?: string } | null; wizard?: import('./ui/wizard').WizardDef | null;
  panels: Block[]; links: Link[]; actions: Action[]; can: { update: boolean; delete: boolean };
};
export type Boot = {
  rest: string; core?: string; nonce: string; base: string; login: string; logout: string; version: string; schema?: unknown; notices?: unknown;
  site: { name: string; url: string }; user: { id: number; name: string; legacy: boolean };
};
