import { readdirSync, readFileSync } from 'node:fs';
import jsTokens from 'js-tokens';

const built = process.argv.includes('--built');
const excluded = new Set([
    'resources/views/admin', 'resources/views/emails', 'resources/views/account',
    'resources/views/messages', 'resources/views/profile', 'resources/views/services/edit.blade.php',
    'resources/views/auth/confirm-password.blade.php',
    'public/build', 'public/storage', 'public/js/filament', 'public/css/filament',
]);
let checked = 0;

function report(file, line, kind) {
    console.error(file + ':' + line + ' — public ' + kind + ' comment');
    process.exitCode = 1;
}

function isLicense(text) {
    return /@license\b|@preserve\b|\bcopyright\b|SPDX-License-Identifier|\bMIT License\b/i.test(text);
}

function checkScript(file, source, line = 1) {
    for (const { type, value } of jsTokens(source)) {
        if (type.endsWith('Comment') && !isLicense(value)) report(file, line, 'JS');
        if (value.includes('\n')) line += value.split('\n').length - 1;
    }
}

function checkStyle(file, source, line = 1) {
    // Include comments inside declarations and next to Blade directives. Skip quoted CSS values.
    for (const match of source.matchAll(/"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|\/\*[\s\S]*?\*\//g)) {
        if (match[0].startsWith('/*') && !isLicense(match[0])) {
            report(file, line + source.slice(0, match.index).split('\n').length - 1, 'CSS');
        }
    }
}

function checkPage(file, source) {
    const blank = text => text.replace(/[^\n]/g, ' ');
    if (file.endsWith('.blade.php')) {
        source = source.replace(/@verbatim\b([\s\S]*?)@endverbatim|{{--[\s\S]*?--}}|@php\b(?!\s*\()[\s\S]*?@endphp|<\?php[\s\S]*?\?>/g,
            (text, verbatim) => verbatim ?? blank(text));
    }
    const markup = source.replace(/<(script|style)\b[^>]*>([\s\S]*?)<\/\1\s*>/gi, (text, tag, body, offset) => {
        const line = source.slice(0, offset + text.indexOf('>')).split('\n').length;
        const check = tag.toLowerCase() === 'script' ? checkScript : checkStyle;
        check(file, body, line);
        return blank(text);
    });
    // Some Blade includes contain only a JS fragment, or Alpine code inside an attribute.
    for (const [i, line] of markup.split('\n').entries()) {
        if (/<!--|\/\*|(?:^|[\s;{})])\/\//.test(line) && !isLicense(line)) report(file, i + 1, 'markup/inline');
    }
}

function scan(directory) {
    for (const entry of readdirSync(directory, { withFileTypes: true })) {
        const file = directory + '/' + entry.name;
        if (excluded.has(file) || entry.isSymbolicLink()) continue;
        if (entry.isDirectory()) {
            scan(file);
            continue;
        }
        if (!/\.(?:blade\.php|html|svg|m?js|css)$/.test(file)) continue;
        if (built && /^admin(?:-dashboard)?-[\w-]+\.js$/.test(entry.name)) continue;
        const source = readFileSync(file, 'utf8');
        if (file.endsWith('.js') || file.endsWith('.mjs')) checkScript(file, source);
        else if (file.endsWith('.css')) checkStyle(file, source);
        else checkPage(file, source);
        checked++;
    }
}

if (built) scan('public/build/assets');
else {
    scan('resources/views');
    scan('public');
}
if (!checked) throw new Error('No public files found');
if (!process.exitCode) console.log('Checked ' + checked + ' public files for comments.');
