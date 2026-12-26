import { Component, type ReactNode } from 'react';
import { RotateCw } from 'lucide-react';
import { useI18n } from '../i18n';
import { Button } from './ui/button';
import { Card } from './ui/card';

/** A page that fails while drawing says so and offers a way on, instead of leaving the screen white. */
export class ErrorBoundary extends Component<{ children: ReactNode }, { failed: boolean }> {
  state = { failed: false };

  static getDerivedStateFromError() {
    return { failed: true };
  }

  render() {
    return this.state.failed ? <Crashed /> : this.props.children;
  }
}

function Crashed() {
  const { t } = useI18n();
  return (
    <main className="flex min-h-screen items-center justify-center bg-canvas px-4 text-start text-slate-900">
      <Card className="flex w-full max-w-md flex-col items-start gap-3" role="alert">
        <h1 className="text-lg font-bold">{t('crashTitle')}</h1>
        <p className="leading-7 text-slate-600">{t('crashHint')}</p>
        <Button onClick={() => window.location.reload()}>
          <RotateCw className="size-4" aria-hidden />
          {t('reload')}
        </Button>
      </Card>
    </main>
  );
}
