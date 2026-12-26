import { Columns3 } from 'lucide-react';
import { useRef, type ComponentProps } from 'react';
import { DataTableColumnsPanel } from '@/components/data-table-columns';
import type { ExportFormat } from '@/components/data-table-export';
import { parameters } from '@/components/data-table-query';
import { DataTableViews } from '@/components/data-table-views';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useTranslate } from '@/lib/i18n';
import type { ResourceQuery } from '@/types/generated';

type ToolbarProps = {
    label: string;
    term: string;
    onSearch: (value: string) => void;
    columns: Array<{ id: string; label: string }>;
    isVisible: (id: string) => boolean;
    onToggleColumn: (id: string) => void;
    onReorderColumns: (order: string[]) => void;
    onResetColumns: () => void;
    saveable: string | undefined;
    searches: ComponentProps<typeof DataTableViews>['searches'];
    query: ResourceQuery;
    exportable: boolean;
    onExport: (format: ExportFormat) => void;
    exported: boolean;
};

export function DataTableToolbar({
    label,
    term,
    onSearch,
    columns,
    isVisible,
    onToggleColumn,
    onReorderColumns,
    onResetColumns,
    saveable,
    searches,
    query,
    exportable,
    onExport,
    exported,
}: ToolbarProps) {
    const t = useTranslate();
    const dragging = useRef(false);

    return (
        <div className="flex flex-wrap items-center gap-2">
            <Input
                type="search"
                aria-label={`Search ${label}`}
                data-test="table-search"
                placeholder="Search…"
                value={term}
                onChange={(event) => onSearch(event.target.value)}
                className="max-w-xs"
            />

            <Popover
                onOpenChange={(open, details) => {
                    if (
                        !open &&
                        dragging.current &&
                        details.reason === 'escape-key'
                    ) {
                        details.cancel();
                    }
                }}
            >
                <PopoverTrigger
                    render={
                        <Button
                            size="sm"
                            variant="outline"
                            data-test="column-controls"
                        />
                    }
                >
                    <Columns3 className="size-4" />
                    Columns
                </PopoverTrigger>
                <PopoverContent align="start" aria-label={t('columns.title')}>
                    <DataTableColumnsPanel
                        columns={columns}
                        isVisible={isVisible}
                        onToggle={onToggleColumn}
                        onReorder={onReorderColumns}
                        onReset={onResetColumns}
                        onDragging={(value) => {
                            dragging.current = value;
                        }}
                    />
                </PopoverContent>
            </Popover>

            {saveable !== undefined && (
                <DataTableViews
                    searches={searches}
                    resource={saveable}
                    current={parameters(query)}
                />
            )}

            {exportable && (
                <DropdownMenu>
                    <DropdownMenuTrigger
                        render={
                            <Button
                                size="sm"
                                variant="outline"
                                data-test="table-export"
                            />
                        }
                    >
                        {t('table.export')}
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start">
                        <DropdownMenuItem
                            data-test="table-export-csv"
                            onClick={() => onExport('csv')}
                        >
                            {t('table.export_csv')}
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            data-test="table-export-xlsx"
                            onClick={() => onExport('xlsx')}
                        >
                            {t('table.export_xlsx')}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            )}

            {exported && (
                <p
                    data-test="export-ready"
                    className="text-sm text-muted-foreground"
                >
                    Export downloaded.
                </p>
            )}
        </div>
    );
}
