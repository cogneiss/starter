import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import { useTranslate } from '@/lib/i18n';
import { leavesPage } from '@/lib/unsaved-changes';

/**
 * Ask before a half-filled form is thrown away.
 *
 * Pass `form.isDirty`. Reloading or closing the tab raises the browser's own
 * warning; a link inside the app is stopped and put to the user through the
 * confirm dialog, and replayed if they agree. Inertia clears `isDirty` after a
 * successful submit, so saving never asks.
 *
 * Known limit: the browser's Back button inside the app is not caught (Inertia
 * fires no `before` event on `popstate`), nor is switching organization or
 * signing out, which are posts. Upgrade path: a history entry guard.
 */
export function useUnsavedChanges(dirty: boolean): void {
    const confirm = useConfirm();
    const t = useTranslate();
    const allowed = useRef(false);

    useEffect(() => {
        if (!dirty) {
            return;
        }

        const warn = (event: BeforeUnloadEvent) => event.preventDefault();

        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    useEffect(() => {
        if (!dirty) {
            return;
        }

        return router.on('before', (event) => {
            const visit = event.detail.visit;

            if (allowed.current) {
                allowed.current = false;

                return;
            }

            if (!leavesPage(visit, window.location.pathname)) {
                return;
            }

            // The event is synchronous and the dialog is not: cancel now,
            // replay the visit if the answer is yes.
            event.preventDefault();

            void confirm({
                title: t('unsaved_changes.title'),
                description: t('unsaved_changes.description'),
                confirmLabel: t('unsaved_changes.leave'),
                cancelLabel: t('unsaved_changes.stay'),
                intent: 'destructive',
            }).then((leave) => {
                if (!leave) {
                    return;
                }

                allowed.current = true;
                router.visit(visit.url, {
                    replace: visit.replace,
                    preserveScroll: visit.preserveScroll,
                    preserveState: visit.preserveState,
                });
            });
        });
    }, [dirty, confirm, t]);
}
