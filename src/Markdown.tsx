import { Fragment, type ReactNode } from 'react';

/**
 * Paragraphs, lists, **bold**, *italic*, `code` and [links](https://…). Everything else is text.
 * React writes the text itself, so nothing a writer types can become a tag. php/Markdown.php reads the same way; tests/markdown.json holds both to it.
 */
const INLINE = /`([^`\n]+)`|\*\*([^*\n]+)\*\*|\*([^*\s][^*\n]*)\*|\[([^\]\n]+)\]\((https?:\/\/[^\s()<>"]+)\)/gu;

export function Markdown({ text }: { text: string }) {
    return blocks(text).map(([kind, lines], n) => {
        if (kind === 'p') {
            return (
                <p key={n}>
                    {lines.map((line, m) => (
                        <Fragment key={m}>
                            {m > 0 && <br />}
                            {inline(line)}
                        </Fragment>
                    ))}
                </p>
            );
        }
        const List = kind;

        return (
            <List key={n}>
                {lines.map((line, m) => (
                    <li key={m}>{inline(line)}</li>
                ))}
            </List>
        );
    });
}

function blocks(text: string) {
    const all: ['p' | 'ul' | 'ol', string[]][] = [];
    let open: string | null = null;
    for (const raw of text.split(/\r\n|\r|\n/)) {
        const line = raw.replace(/^[ \t]+|[ \t]+$/g, '');
        if (!line) {
            open = null;
            continue;
        }
        const dash = /^[-*] +(.+)$/u.exec(line);
        const number = dash ? null : /^\d{1,3}[.)] +(.+)$/u.exec(line);
        const kind = dash ? 'ul' : number ? 'ol' : 'p';
        if (open !== kind) {
            all.push([kind, []]);
            open = kind;
        }
        all[all.length - 1]![1].push(dash?.[1] ?? number?.[1] ?? line);
    }

    return all;
}

function inline(line: string): ReactNode[] {
    const parts: ReactNode[] = [];
    let at = 0;
    for (const one of line.matchAll(INLINE)) {
        if (one.index > at) parts.push(line.slice(at, one.index));
        parts.push(
            one[1] !== undefined ? (
                <code key={one.index}>{one[1]}</code>
            ) : one[2] !== undefined ? (
                <strong key={one.index}>{one[2]}</strong>
            ) : one[3] !== undefined ? (
                <em key={one.index}>{one[3]}</em>
            ) : (
                <a key={one.index} href={one[5]} rel='noopener noreferrer nofollow'>
                    {one[4]}
                </a>
            ),
        );
        at = one.index + one[0].length;
    }
    if (at < line.length) parts.push(line.slice(at));

    return parts;
}
