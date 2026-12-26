import { Component } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { useTranslate } from '@/lib/i18n';

type ErrorBoundaryProps = {
    fallback: (reset: () => void) => ReactNode;
    children: ReactNode;
};

type ErrorBoundaryState = {
    failed: boolean;
};

/**
 * Keeps one component that throws while rendering from blanking the app.
 *
 * React already logs the caught error, so there is no `componentDidCatch`. The
 * error is never handed to the fallback: its message is not a sentence for a
 * person.
 */
export class ErrorBoundary extends Component<
    ErrorBoundaryProps,
    ErrorBoundaryState
> {
    override state: ErrorBoundaryState = { failed: false };

    static getDerivedStateFromError(): ErrorBoundaryState {
        return { failed: true };
    }

    reset = (): void => {
        this.setState({ failed: false });
    };

    override render(): ReactNode {
        if (this.state.failed) {
            return this.props.fallback(this.reset);
        }

        return this.props.children;
    }
}

/**
 * The panel that takes the place of the content when it fails. The sidebar and
 * header around it stay usable.
 */
function ErrorPanel({ reset }: { reset: () => void }) {
    const t = useTranslate();

    return (
        <div
            role="alert"
            data-test="error-panel"
            className="m-4 flex flex-col gap-3 rounded-lg border p-6"
        >
            <p className="font-medium">{t('error_boundary.title')}</p>
            <p className="text-sm text-muted-foreground">
                {t('error_boundary.description')}
            </p>
            <div className="flex gap-2">
                <Button type="button" onClick={reset}>
                    {t('error_boundary.retry')}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => window.location.reload()}
                >
                    {t('error_boundary.reload')}
                </Button>
            </div>
        </div>
    );
}

/** The content fallback as a plain function, so callers define no component while rendering. */
export function renderErrorPanel(reset: () => void): ReactNode {
    return <ErrorPanel reset={reset} />;
}

/**
 * Known limit: this renders outside the Inertia page context, so it cannot use
 * `useTranslate()` and its text is English only. The upgrade path is a locale
 * baked into the document by the server. `lib/http-errors.ts` has the same limit.
 */
export function renderRootErrorFallback(): ReactNode {
    return (
        <div
            role="alert"
            data-test="root-error"
            className="flex min-h-svh flex-col items-center justify-center gap-4 p-8 text-center"
        >
            <p className="font-medium">This part of the page stopped working</p>
            <p className="max-w-prose text-sm text-muted-foreground">
                Nothing you saved is lost. Reload the page, or go back to the
                start.
            </p>
            <div className="flex items-center gap-4">
                <Button type="button" onClick={() => window.location.reload()}>
                    Reload page
                </Button>
                <a href="/" className="text-sm underline underline-offset-4">
                    Go to the start
                </a>
            </div>
        </div>
    );
}
