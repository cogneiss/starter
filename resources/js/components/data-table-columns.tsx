import {
    closestCenter,
    DndContext,
    KeyboardSensor,
    PointerSensor,
    useSensor,
    useSensors,
    type DragEndEvent,
} from '@dnd-kit/core';
import {
    arrayMove,
    SortableContext,
    sortableKeyboardCoordinates,
    useSortable,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { GripVertical } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useTranslate } from '@/lib/i18n';
import { sortableTransition, transitionStyle } from '@/lib/motion';

type Column = { id: string; label: string };

type PanelProps = {
    columns: Column[];
    isVisible: (id: string) => boolean;
    onToggle: (id: string) => void;
    onReorder: (order: string[]) => void;
    onReset: () => void;
    onDragging: (dragging: boolean) => void;
};

function ColumnRow({
    column,
    checked,
    onToggle,
}: {
    column: Column;
    checked: boolean;
    onToggle: () => void;
}) {
    const t = useTranslate();
    const { attributes, listeners, setNodeRef, transform, transition } =
        useSortable({ id: column.id, transition: sortableTransition() });

    return (
        <li
            ref={setNodeRef}
            style={{
                ...transitionStyle('rise'),
                transform: CSS.Transform.toString(transform),
                transition: transition ?? undefined,
            }}
            className="flex items-center gap-2 rounded-md bg-popover px-1 py-1"
        >
            <button
                type="button"
                data-test={`column-grip-${column.id}`}
                aria-label={`${t('columns.move')} ${column.label}`}
                className="cursor-grab rounded-sm p-1 text-muted-foreground hover:text-foreground"
                {...attributes}
                {...listeners}
            >
                <GripVertical className="size-4" />
            </button>
            <label className="flex flex-1 items-center gap-2">
                <Checkbox
                    data-test={`column-${column.id}`}
                    checked={checked}
                    onCheckedChange={onToggle}
                />
                {column.label}
            </label>
        </li>
    );
}

/**
 * The Columns panel: show or hide a column, and drag it, or move it with the
 * keyboard, to where this person wants it. The panel is a popover rather than a
 * menu because a menu takes over the arrow keys and Space the keyboard sensor
 * needs.
 */
export function DataTableColumnsPanel({
    columns,
    isVisible,
    onToggle,
    onReorder,
    onReset,
    onDragging,
}: PanelProps) {
    const t = useTranslate();
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
        useSensor(KeyboardSensor, {
            coordinateGetter: sortableKeyboardCoordinates,
        }),
    );
    const ids = columns.map((column) => column.id);
    const label = (id: string) =>
        columns.find((column) => column.id === id)?.label ?? id;
    const position = (id: unknown) => ids.indexOf(String(id)) + 1;

    /**
     * Escape cancels a pick-up and must not also close the popover. The flag
     * is cleared a frame late so the popover still sees it as set.
     */
    function settle() {
        requestAnimationFrame(() => onDragging(false));
    }

    function end(event: DragEndEvent) {
        settle();

        const { active, over } = event;

        if (over === null || active.id === over.id) {
            return;
        }

        onReorder(
            arrayMove(
                ids,
                ids.indexOf(String(active.id)),
                ids.indexOf(String(over.id)),
            ),
        );
    }

    return (
        <div className="flex flex-col gap-2">
            <p className="font-medium">{t('columns.title')}</p>
            <DndContext
                sensors={sensors}
                collisionDetection={closestCenter}
                onDragStart={() => onDragging(true)}
                onDragEnd={end}
                onDragCancel={settle}
                accessibility={{
                    screenReaderInstructions: {
                        draggable: t('columns.instructions'),
                    },
                    announcements: {
                        onDragStart: ({ active }) =>
                            `${t('columns.picked_up')} ${label(String(active.id))}`,
                        onDragOver: ({ active, over }) =>
                            `${t('columns.moved')} ${position(over?.id ?? active.id)}`,
                        onDragEnd: ({ active, over }) =>
                            `${t('columns.dropped')} ${position(over?.id ?? active.id)}`,
                        onDragCancel: () => t('columns.cancelled'),
                    },
                }}
            >
                <SortableContext
                    items={ids}
                    strategy={verticalListSortingStrategy}
                >
                    <ul className="flex flex-col gap-1">
                        {columns.map((column) => (
                            <ColumnRow
                                key={column.id}
                                column={column}
                                checked={isVisible(column.id)}
                                onToggle={() => onToggle(column.id)}
                            />
                        ))}
                    </ul>
                </SortableContext>
            </DndContext>
            <Button
                size="sm"
                variant="outline"
                data-test="columns-reset"
                onClick={onReset}
            >
                {t('columns.reset')}
            </Button>
        </div>
    );
}
