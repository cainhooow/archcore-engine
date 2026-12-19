import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, boot } from '../api';
import { useToast } from '../ui/core';

export type Notice = { id: number; category: string; priority: number; title: string; body: string; link: string; created: string; read: boolean };
export type NoticeList = { items: Notice[]; unread: number; total: number; page: number; categories: { value: string; label: string }[] };

/** Atualiza sozinho a cada minuto com a aba visível; não há conexão permanente. */
const initialAt = Date.now();
export const useNotices = (query = '') => useQuery({ queryKey: ['notices', query], ...(query === 'per_page=5' && boot.notices ? { initialData: boot.notices as NoticeList, initialDataUpdatedAt: initialAt } : {}), queryFn: () => api<NoticeList>('/notifications' + (query ? '?' + query : '')), refetchInterval: 60_000, refetchIntervalInBackground: false, placeholderData: keepPreviousData });

export function useMarkRead() {
  const client = useQueryClient();
  const toast = useToast();
  return (body: { id: number; read?: boolean } | { all: true }) => api('/notifications/read', 'POST', body).catch((e: Error) => toast(e.message, true)).finally(() => client.invalidateQueries({ queryKey: ['notices'] }));
}

export function ago(iso: string, now = Date.now()) {
  const s = Math.max(0, (now - new Date(iso).getTime()) / 1000);
  if (s < 60) return 'Agora';
  if (s < 3600) return `Há ${Math.floor(s / 60)} ${s < 120 ? 'minuto' : 'minutos'}`;
  if (s < 86400) return `Há ${Math.floor(s / 3600)} ${s < 7200 ? 'hora' : 'horas'}`;
  if (s < 7 * 86400) return `Há ${Math.floor(s / 86400)} ${s < 2 * 86400 ? 'dia' : 'dias'}`;
  return new Date(iso).toLocaleDateString('pt-BR');
}
