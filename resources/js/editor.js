// A writing surface that looks like a plain textarea but can show italics.
// It reads and writes the format described in app/Support/LetterText.php:
// plain text, *italics* within a line, and \* or \\ for typed characters.

const MARKUP = /\\([\\*])|\*((?:[^*\\\n]|\\[\\*]|\\(?![\\*]))+)\*/g;
const BLOCKED = /^(format(?!Italic)|insert(Ordered|Unordered|Horizontal|Link))/;

export const escape = (text) => text.replace(/[\\*]/g, '\\$&');
const unescape = (text) => text.replace(/\\([\\*])/g, '$1');

function renderLine(line) {
    const div = document.createElement('div');
    let end = 0;
    for (const match of line.matchAll(MARKUP)) {
        div.append(line.slice(end, match.index));
        if (match[2] === undefined) {
            div.append(match[1]);
        } else {
            const italic = document.createElement('i');
            italic.textContent = unescape(match[2]);
            div.append(italic);
        }
        end = match.index + match[0].length;
    }
    div.append(line.slice(end));
    div.normalize();
    if (!div.textContent) div.replaceChildren(document.createElement('br'));
    return div;
}

function isItalic(el, inherited) {
    if (el.style.fontStyle) return el.style.fontStyle === 'italic';
    return inherited || el.matches('i, em');
}

// Browsers disagree on the markup they leave behind (bare text, nested divs,
// <br>s), so this reads lines the way they appear on screen.
function serialize(root) {
    const lines = [[]];
    let empty = true; // nothing on the current line yet
    let breakNext = false; // whatever comes next starts a new line

    const newLine = () => lines.push([]);
    const add = (text, italic) => {
        if (breakNext) newLine();
        breakNext = false;
        empty = false;
        text.split(/\r\n?|\n/).forEach((part, i) => {
            if (i) newLine();
            const line = lines.at(-1);
            if (line.at(-1)?.italic === italic) line.at(-1).text += part;
            else if (part) line.push({ text: part, italic });
        });
    };
    const walk = (parent, italic) => {
        for (const node of parent.childNodes) {
            if (node.nodeType === Node.TEXT_NODE) {
                if (node.data) add(node.data, italic);
            } else if (node.nodeName === 'BR') {
                if (breakNext) newLine();
                // A <br> that ends its block only holds the line open.
                breakNext = true;
                empty = false;
            } else if (node.nodeType === Node.ELEMENT_NODE) {
                const block = node.matches('div, p');
                if (block) {
                    if (!empty) newLine();
                    breakNext = false;
                    empty = true;
                }
                walk(node, isItalic(node, italic));
                if (block) breakNext = !empty;
            }
        }
    };
    walk(root, false);

    return lines.map((line) => line.map(({ text, italic }) => {
        if (!italic || !text.trim()) return escape(text);
        // Keep the spaces around a phrase outside its asterisks.
        const [, before, phrase, after] = text.match(/^(\s*)(.*?)(\s*)$/su);
        return `${before}*${escape(phrase)}*${after}`;
    }).join('')).join('\n');
}

export function letterEditor(root, { value = '', maxLength = Infinity, onInput, onItalicChange = () => {} }) {
    let current = '';
    let dragging = false;

    const load = (text) => {
        current = text;
        root.replaceChildren(...text.split(/\r\n?|\n/).map(renderLine));
        root.classList.toggle('is-empty', text === '');
    };

    const hasSelection = () => root.contains(getSelection().anchorNode);
    const reportItalic = () => onItalicChange(hasSelection() && document.queryCommandState('italic'));
    const room = () => maxLength - current.length + escape(getSelection().toString()).length;

    // execCommand is the only way to edit that keeps the browser's own undo.
    const insertText = (text) => {
        let left = room();
        let kept = '';
        for (const character of text.replace(/\r\n?/g, '\n')) {
            left -= escape(character).length;
            if (left < 0) break;
            kept += character;
        }
        if (kept) document.execCommand('insertText', false, kept);
    };

    const toggleItalic = () => {
        root.focus();
        document.execCommand('styleWithCSS', false, false);
        document.execCommand('italic');
        reportItalic();
    };

    root.addEventListener('input', () => {
        current = serialize(root);
        root.classList.toggle('is-empty', current === '');
        onInput(current);
    });

    root.addEventListener('beforeinput', (event) => {
        if (BLOCKED.test(event.inputType)) {
            event.preventDefault();
        } else if (event.inputType === 'insertFromDrop' && !dragging) {
            event.preventDefault();
            const [target] = event.getTargetRanges();
            if (target) getSelection().setBaseAndExtent(target.startContainer, target.startOffset, target.endContainer, target.endOffset);
            insertText(event.dataTransfer?.getData('text/plain') ?? '');
        } else if (/^insert(Text|Paragraph|LineBreak)$/.test(event.inputType) && room() <= 0) {
            event.preventDefault();
        }
    });

    root.addEventListener('paste', (event) => {
        event.preventDefault();
        insertText(event.clipboardData.getData('text/plain'));
    });

    root.addEventListener('keydown', (event) => {
        if ((event.metaKey || event.ctrlKey) && !event.altKey && !event.shiftKey && event.key.toLowerCase() === 'i') {
            event.preventDefault();
            toggleItalic();
        }
    });

    root.addEventListener('dragstart', () => { dragging = true; });
    root.addEventListener('dragend', () => { dragging = false; });
    document.addEventListener('selectionchange', reportItalic);

    document.execCommand('defaultParagraphSeparator', false, 'div');
    load(value);
    root.contentEditable = 'true';

    return {
        get value() { return current; },
        set value(text) { load(text); },
        toggleItalic,
    };
}
