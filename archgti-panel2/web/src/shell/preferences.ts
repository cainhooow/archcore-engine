import { useQuery, useQueryClient } from '@tanstack/react-query';
import { api, boot } from '../api';
import { useToast } from '../ui/core';
import type { Favorite, Preferences, Screen } from '../types';

export type Schema = { screens: Screen[]; preferences: Preferences };
/** O documento já traz o esquema (boot.schema): a primeira leitura não faz requisição; depois segue a regra normal de 60 s. */
const initial = boot.schema as Schema | undefined;
const initialAt = Date.now();
export const useSchema = () => useQuery({ queryKey: ['schema'], queryFn: () => api<Schema>('/schema'), staleTime: 60_000, initialData: initial, initialDataUpdatedAt: initialAt });

/** Preferências ficam no servidor, por usuário: acompanham a conta em qualquer aparelho. */
export function usePreferences() {
  const client = useQueryClient();
  const toast = useToast();
  const preferences = useSchema().data?.preferences ?? {};
  /** `quiet`: gravação de conveniência em segundo plano (ex.: recentes). Se falhar ou for interrompida por uma navegação completa, nada a avisar nem a recarregar. */
  const save = (patch: Preferences, opts?: { quiet?: boolean }) => {
    client.setQueryData<Schema>(['schema'], (old) => old && { ...old, preferences: { ...old.preferences, ...patch } });
    return api('/preferences', 'POST', patch, opts?.quiet ? { keepalive: true } : undefined).catch((e: Error) => { if (opts?.quiet) return; toast(e.message, true); client.invalidateQueries({ queryKey: ['schema'] }); });
  };
  const favorites: Favorite[] = preferences.favorites ?? [];
  const toggle = (id: string) => save({ favorites: favorites.some((f) => f.id === id) ? favorites.filter((f) => f.id !== id) : [...favorites, { id }] });
  return { preferences, favorites, recent: preferences.recent ?? [], save, toggle };
}
