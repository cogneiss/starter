/**
 * Rendered docs HTML. The HTML was rendered on the server with raw HTML escaped
 * and unsafe links dropped, which is what makes setting it directly safe.
 */
export function DocProse({ html }: { html: string }) {
    return (
        <div
            className="prose mt-8 max-w-none dark:prose-invert prose-code:before:content-none prose-code:after:content-none"
            dangerouslySetInnerHTML={{ __html: html }}
        />
    );
}
