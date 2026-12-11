// Parses Mermaid sources with Mermaid itself and reports the ones it rejects.
//
//     node validate.mjs <file-or-directory>...
//
// A directory is searched for `canonical.mmd` files and Markdown files. In
// Markdown, every ```mermaid block is checked, unless the line above the
// fence is the comment `<!-- mermaid-check: skip -->` (for input that only
// the Atelier parser reads).

import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { JSDOM } from 'jsdom';

const dom = new JSDOM('<!DOCTYPE html><html><body></body></html>', { pretendToBeVisual: true });
globalThis.window = dom.window;
globalThis.document = dom.window.document;
globalThis.DOMParser = dom.window.DOMParser;
globalThis.Element = dom.window.Element;
Object.defineProperty(globalThis, 'navigator', { value: dom.window.navigator, configurable: true });

const { default: mermaid } = await import('mermaid');
mermaid.initialize({ startOnLoad: false });

const SKIP = '<!-- mermaid-check: skip -->';

function collect(path) {
    if (!statSync(path).isDirectory()) {
        return [path];
    }

    return readdirSync(path)
        .sort()
        .flatMap((entry) => {
            const child = join(path, entry);
            if (statSync(child).isDirectory()) {
                return collect(child);
            }

            return entry === 'canonical.mmd' || entry.endsWith('.md') ? [child] : [];
        });
}

function sources(file) {
    const content = readFileSync(file, 'utf8');
    if (!file.endsWith('.md')) {
        return [{ name: file, source: content }];
    }

    const lines = content.split('\n');
    const blocks = [];
    for (let index = 0; index < lines.length; index++) {
        if (lines[index].trim() !== '```mermaid') {
            continue;
        }

        const start = index + 1;
        while (index + 1 < lines.length && lines[index + 1].trim() !== '```') {
            index++;
        }

        let above = start - 2;
        while (above >= 0 && lines[above].trim() === '') {
            above--;
        }
        if (above < 0 || lines[above].trim() !== SKIP) {
            blocks.push({ name: `${file}:${start}`, source: lines.slice(start, index + 1).join('\n') + '\n' });
        }
    }

    return blocks;
}

const paths = process.argv.slice(2);
if (paths.length === 0) {
    console.error('Usage: node validate.mjs <file-or-directory>...');
    process.exit(2);
}

let checked = 0;
const failures = [];
for (const { name, source } of paths.flatMap(collect).flatMap(sources)) {
    checked++;
    try {
        await mermaid.parse(source);
    } catch (error) {
        failures.push({ name, message: String(error.message ?? error) });
    }
}

for (const { name, message } of failures) {
    console.log(`FAIL ${relative(process.cwd(), name)}`);
    console.log(message.split('\n').slice(0, 4).map((line) => `     ${line}`).join('\n'));
}

console.log(`${checked - failures.length} of ${checked} Mermaid sources accepted by Mermaid`);
process.exit(failures.length > 0 ? 1 : 0);
