// The pages and the panel read the same Markdown the same way: node tests/markdown.mjs
import { readFileSync, rmSync } from 'node:fs';
import { build } from '../../node_modules/vite/dist/node/index.js';

await build({ configFile: false, logLevel: 'error', build: { ssr: 'tests/render.tsx', outDir: '.dev/markdown', emptyOutDir: true, rollupOptions: { output: { entryFileNames: 'render.mjs' } } } });
const { html } = await import('../.dev/markdown/render.mjs');
let wrong = 0;
const all = JSON.parse(readFileSync('tests/markdown.json', 'utf8'));
for (const [text, want] of all) {
    const got = html(text).replaceAll('<br/>', '<br>');
    if (got !== want && ++wrong) console.log(`WRONG ${text}\n  wanted ${want}\n  got    ${got}`);
}
rmSync('.dev/markdown', { recursive: true, force: true });
console.log(`${all.length} asked, ${wrong} wrong`);
process.exit(wrong ? 1 : 0);
