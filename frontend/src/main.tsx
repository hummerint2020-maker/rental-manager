import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import { MutationCache, QueryCache, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { App } from './App';
import { boot } from './boot';
import { Toaster } from './components/toaster';
import { I18nProvider } from './i18n';
import { reportProblem } from './lib/errors';
import ar from './locales/ar.json';
import en from './locales/en.json';
import './styles.css';

declare module '@tanstack/react-query' {
  interface Register {
    queryMeta: { silent?: boolean };
    mutationMeta: { silent?: boolean };
  }
}

function fallback(): string {
  return document.documentElement.lang === 'en' ? en.somethingWrong : ar.somethingWrong;
}

const queryClient = new QueryClient({
  queryCache: new QueryCache({
    onError: (error, query) => (query.meta?.silent ? undefined : reportProblem(error, fallback())),
  }),
  mutationCache: new MutationCache({
    onError: (error, _variables, _context, mutation) =>
      mutation.meta?.silent ? undefined : reportProblem(error, fallback()),
  }),
});
const root = document.getElementById('root');
if (!root) throw new Error('Rental Manager root element is missing');

createRoot(root).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <I18nProvider>
        <BrowserRouter basename={boot.basePath}>
          <App />
        </BrowserRouter>
        <Toaster />
      </I18nProvider>
    </QueryClientProvider>
  </StrictMode>,
);
