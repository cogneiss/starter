import { useRef, useState } from 'react';
import type { DragEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { formatBytes } from '@/lib/bytes';
import { useTranslate } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type Props = {
    id: string;
    name: string;
    accept: string;
    file: File | null;
    onSelect: (file: File) => void;
    onClear: () => void;
    required?: boolean;
    disabled?: boolean;
    invalid?: boolean;
};

/**
 * One file, chosen or dropped. The native input stays the control, so keyboard
 * and screen-reader behaviour come from the browser.
 */
export default function FileDropZone({
    id,
    name,
    accept,
    file,
    onSelect,
    onClear,
    required,
    disabled,
    invalid,
}: Props) {
    const t = useTranslate();
    const input = useRef<HTMLInputElement>(null);
    const [dragging, setDragging] = useState(false);
    const [hint, setHint] = useState<string | null>(null);

    const extensions = accept
        .split(',')
        .map((part) => part.trim().toLowerCase())
        .filter((part) => part.startsWith('.'));

    const accepts = (candidate: File) =>
        extensions.length === 0 ||
        extensions.some((extension) =>
            candidate.name.toLowerCase().endsWith(extension),
        );

    const drop = (event: DragEvent<HTMLLabelElement>) => {
        event.preventDefault();
        setDragging(false);

        if (disabled) {
            return;
        }

        const files = Array.from(event.dataTransfer.files);

        if (files.length > 1) {
            setHint(t('file_drop.one_only'));

            return;
        }

        const dropped = files[0];

        if (!dropped) {
            return;
        }

        if (!accepts(dropped)) {
            setHint(t('file_drop.wrong_type'));

            return;
        }

        setHint(null);
        onSelect(dropped);
    };

    const clear = () => {
        if (input.current) {
            input.current.value = '';
        }

        setHint(null);
        onClear();
    };

    return (
        <div className="grid gap-2" data-test="file-drop-zone">
            <div className="relative">
                <input
                    ref={input}
                    id={id}
                    name={name}
                    type="file"
                    accept={accept}
                    required={required}
                    disabled={disabled}
                    className="peer sr-only"
                    onChange={(event) => {
                        const chosen = event.target.files?.[0];

                        if (chosen) {
                            setHint(null);
                            onSelect(chosen);
                        }
                    }}
                />

                {/* oxlint-disable-next-line jsx-a11y/no-noninteractive-element-interactions -- drag and drop is a pointer extra; the label and the input behind it carry the keyboard path */}
                <label
                    htmlFor={id}
                    data-dragging={dragging || undefined}
                    aria-invalid={invalid || undefined}
                    className={cn(
                        'flex min-h-24 cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border border-dashed p-4 text-center text-sm text-muted-foreground',
                        'peer-focus-visible:ring-2 peer-focus-visible:ring-ring peer-focus-visible:ring-offset-2',
                        'data-[dragging]:border-primary data-[dragging]:bg-muted',
                        'aria-invalid:border-destructive',
                        disabled && 'cursor-not-allowed opacity-50',
                    )}
                    onDragOver={(event) => {
                        event.preventDefault();
                        setDragging(true);
                    }}
                    onDragLeave={() => setDragging(false)}
                    onDrop={drop}
                >
                    {file ? (
                        <>
                            <span
                                className="font-medium text-foreground"
                                data-test="file-drop-name"
                            >
                                {file.name}
                            </span>
                            <span data-test="file-drop-size">
                                {formatBytes(file.size)}
                            </span>
                            <span>{t('file_drop.replace')}</span>
                        </>
                    ) : (
                        <span>{t('file_drop.prompt')}</span>
                    )}
                </label>
            </div>

            {file && (
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={disabled}
                        data-test="file-drop-clear"
                        onClick={clear}
                    >
                        {t('file_drop.clear')}
                    </Button>
                </div>
            )}

            <InputError
                message={hint ?? undefined}
                data-test="file-drop-hint"
            />
        </div>
    );
}
