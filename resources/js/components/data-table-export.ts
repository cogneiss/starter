import { useState } from 'react';

export type ExportFormat = 'csv' | 'xlsx';

const formats: Record<ExportFormat, string> = {
    csv: 'text/csv',
    xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
};

/**
 * Downloads the list's current query as a spreadsheet, and says when it has.
 */
export function useListExport(
    path: string,
    label: string,
    onFailed: (failed: boolean) => void,
) {
    const [exported, setExported] = useState(false);

    /**
     * The export asks the list endpoint it is already looking at for the same
     * query in another representation, so there is no second endpoint to keep
     * in step and no chance of exporting a different set of rows than the one
     * on screen. `Accept` is what picks the format; without that header the
     * server answers with the page and the download never appears.
     */
    async function exportList(format: ExportFormat) {
        setExported(false);

        const response = await fetch(path + window.location.search, {
            headers: { Accept: formats[format] },
        });

        if (
            !response.headers.get('content-type')?.startsWith(formats[format])
        ) {
            onFailed(true);

            return;
        }

        const url = URL.createObjectURL(await response.blob());
        const anchor = document.createElement('a');

        anchor.href = url;
        anchor.download = `${label.toLowerCase()}.${format}`;
        anchor.click();

        // Released on the next tick: revoking it in the same one cancels the
        // download the click just started.
        window.setTimeout(() => URL.revokeObjectURL(url), 0);

        setExported(true);
    }

    return { exported, exportList };
}
