import { useEffect, useRef, useState } from 'react';
import {
    Combobox,
    ComboboxClear,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxInput,
    ComboboxItem,
    ComboboxList,
} from '@/components/ui/combobox';
import { InputGroupAddon } from '@/components/ui/input-group';

export type SearchableOption = { value: string; label: string };

type Props = {
    id: string;
    name: string;
    options: SearchableOption[];
    value: string;
    onChange: (value: string) => void;
    onSearch: (term: string) => void;
    onBlur?: () => void;
    placeholder: string;
    emptyLabel: string;
    clearLabel?: string;
    required?: boolean;
};

/** Typing a name should be one request, not one per letter. */
const SEARCH_DEBOUNCE_MS = 300;

/**
 * A picker whose options the server filters: React never narrows the list. The
 * chosen option is remembered here, so its label stays visible when a later
 * search no longer returns it.
 */
export function SearchableSelect({
    id,
    name,
    options,
    value,
    onChange,
    onSearch,
    onBlur,
    placeholder,
    emptyLabel,
    clearLabel,
    required,
}: Props) {
    const debounce = useRef<number | undefined>(undefined);
    const [chosen, setChosen] = useState<SearchableOption | null>(
        () => options.find((option) => option.value === value) ?? null,
    );

    useEffect(() => () => window.clearTimeout(debounce.current), []);

    const current = value === '' ? null : chosen;

    return (
        <Combobox
            items={options}
            filter={null}
            name={name}
            required={required}
            value={current}
            isItemEqualToValue={(a, b) => a.value === b.value}
            itemToStringLabel={(option) => option.label}
            onValueChange={(option) => {
                setChosen(option);
                onChange(option?.value ?? '');
            }}
            onInputValueChange={(term, details) => {
                if (details.reason !== 'input-change') {
                    return;
                }

                window.clearTimeout(debounce.current);
                debounce.current = window.setTimeout(
                    () => onSearch(term),
                    SEARCH_DEBOUNCE_MS,
                );
            }}
        >
            <ComboboxInput
                id={id}
                showTrigger={false}
                placeholder={placeholder}
                data-test={`${name}-input`}
                onBlur={onBlur}
            >
                {clearLabel !== undefined && (
                    <InputGroupAddon align="inline-end">
                        <ComboboxClear
                            aria-label={clearLabel}
                            data-test={`${name}-clear`}
                        />
                    </InputGroupAddon>
                )}
            </ComboboxInput>
            <ComboboxContent>
                <ComboboxEmpty data-test={`${name}-empty`}>
                    {emptyLabel}
                </ComboboxEmpty>
                <ComboboxList>
                    {(option: SearchableOption) => (
                        <ComboboxItem
                            key={option.value}
                            value={option}
                            data-test={`${name}-option-${option.value}`}
                        >
                            {option.label}
                        </ComboboxItem>
                    )}
                </ComboboxList>
            </ComboboxContent>
        </Combobox>
    );
}
