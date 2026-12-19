import type { Boot } from './types';

export const boot: Boot = JSON.parse(document.getElementById('archpanel-boot')?.textContent || '{"rest":"","nonce":"","base":""}');

export class ApiError extends Error {
  constructor(message: string, public status: number, public fields: Record<string, string> = {}) { super(message); }
}
export const SESSION_EVENT = 'archpanel:session';

export async function api<T = any>(path: string, method = 'GET', body?: unknown, opts?: { keepalive?: boolean }): Promise<T> {
  const url = new URL(boot.rest + path.split('?')[0], location.origin);
  // Com links permanentes simples a rota vai em ?rest_route=, por isso os parâmetros são anexados.
  new URLSearchParams(path.split('?')[1] || '').forEach((v, k) => url.searchParams.append(k, v));
  const form = body instanceof FormData;
  let response: Response;
  try {
    response = await fetch(url, {
      method, credentials: 'same-origin',
      headers: { 'X-WP-Nonce': boot.nonce, ...(body && !form ? { 'Content-Type': 'application/json' } : {}) },
      body: form ? body : body ? JSON.stringify(body) : undefined,
      ...(opts?.keepalive ? { keepalive: true } : {}),   // gravação de conveniência: sobrevive a uma navegação completa em vez de ser cancelada
    });
  } catch {
    throw new ApiError('Sem conexão com a loja. Confira a internet e tente de novo.', 0);
  }
  const data = await response.json().catch(() => null);
  if (!response.ok) {
    if (response.status === 401 || data?.code === 'rest_cookie_invalid_nonce') dispatchEvent(new Event(SESSION_EVENT));
    throw new ApiError(data?.message || 'Não foi possível concluir (' + response.status + ').', response.status, data?.data?.fields || {});
  }
  return data as T;
}
