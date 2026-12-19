import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { App } from './App';
import './ui/kit.css';
import './ui/tokens.css';

// Publicação troca os nomes dos arquivos: aba antiga recarrega uma vez em vez de falhar.
addEventListener('vite:preloadError', (e) => { if (Date.now() - Number(sessionStorage.getItem('ap-reload') ?? 0) < 30_000) return; e.preventDefault(); sessionStorage.setItem('ap-reload', String(Date.now())); location.reload(); });

const client = new QueryClient({ defaultOptions: { queries: { retry: (count, error: any) => count < 1 && (error?.status ?? 0) >= 500, staleTime: 10_000 } } });
const root = document.getElementById('root');
if (root) createRoot(root).render(<StrictMode><QueryClientProvider client={client}><App /></QueryClientProvider></StrictMode>);
