/*
 * Lucide icons as SVG, so the stroke width can be set in CSS (--pmm-icon-stroke in tokens.css).
 *
 * Templates keep writing <i class="icon-wallet" aria-hidden="true"></i>. This module puts the matching
 * Lucide SVG inside each such <i> (the <i> stays, so existing CSS, tooltips and class swaps keep working)
 * and hides the icon-font glyph, which remains only as a fallback when JavaScript is off.
 *
 * The bundled sprite (lucide-static, same origin) is fetched once and cached by the browser; only the
 * symbols a page uses are copied into one hidden <svg>. Icons added later (toasts, class changes such as
 * the password eye) are handled by a MutationObserver.
 */
import spriteUrl from 'lucide-static/sprite.svg?url';

const SVG_NS = 'http://www.w3.org/2000/svg';
const ICON_SELECTOR = 'i[class^="icon-"], i[class*=" icon-"]';
const PREFIX = 'pmm-lucide-';

let symbols = null; // Map name -> <symbol> once the sprite has loaded
let defs = null;
const pending = new Set();

function iconName(element) {
    const match = /(?:^|\s)icon-([a-z0-9-]+)/.exec(element.getAttribute('class') || '');
    return match ? match[1] : null;
}

function ensureSymbol(name) {
    if (!symbols || document.getElementById(PREFIX + name)) {
        return Boolean(symbols && document.getElementById(PREFIX + name));
    }
    const source = symbols.get(name);
    if (!source) {
        return false;
    }
    if (!defs) {
        const holder = document.createElementNS(SVG_NS, 'svg');
        holder.setAttribute('aria-hidden', 'true');
        holder.setAttribute('style', 'position:absolute;width:0;height:0;overflow:hidden');
        defs = document.createElementNS(SVG_NS, 'defs');
        holder.appendChild(defs);
        document.body.prepend(holder);
    }
    const symbol = document.importNode(source, true);
    symbol.id = PREFIX + name;
    defs.appendChild(symbol);
    // Renamed icons are aliases (<use href="#new-name">) inside the sprite: bring the target along.
    symbol.querySelectorAll('use[href^="#"]').forEach((use) => {
        const target = use.getAttribute('href').slice(1);
        if (ensureSymbol(target)) {
            use.setAttribute('href', `#${PREFIX}${target}`);
        }
    });
    return true;
}

function render(element) {
    const name = iconName(element);
    if (!name) {
        return;
    }
    if (!symbols) {
        pending.add(element);
        return;
    }
    if (!ensureSymbol(name)) {
        return; // unknown name: the font glyph (if any) stays
    }
    let svg = element.querySelector(':scope > svg.pmm-svg-icon');
    if (!svg) {
        svg = document.createElementNS(SVG_NS, 'svg');
        svg.setAttribute('class', 'pmm-svg-icon');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.appendChild(document.createElementNS(SVG_NS, 'use'));
        element.appendChild(svg);
    }
    svg.firstChild.setAttribute('href', `#${PREFIX}${name}`);
    if (!element.classList.contains('pmm-icon-svg')) {
        element.classList.add('pmm-icon-svg');
    }
}

function scan(node) {
    if (node.nodeType !== 1) {
        return;
    }
    if (node.matches(ICON_SELECTOR)) {
        render(node);
    }
    node.querySelectorAll(ICON_SELECTOR).forEach(render);
}

async function loadSprite() {
    const response = await fetch(spriteUrl, { credentials: 'same-origin' });
    if (!response.ok) {
        throw new Error(`Icon sprite: HTTP ${response.status}`);
    }
    const sprite = new DOMParser().parseFromString(await response.text(), 'image/svg+xml');
    symbols = new Map([...sprite.querySelectorAll('symbol[id]')].map((symbol) => [symbol.id, symbol]));
    pending.forEach(render);
    pending.clear();
}

export function initIcons(root) {
    scan(root.body);
    new MutationObserver((records) => {
        for (const record of records) {
            if (record.type === 'attributes') {
                if (record.target.matches?.(ICON_SELECTOR)) {
                    render(record.target);
                }
            } else {
                record.addedNodes.forEach(scan);
            }
        }
    }).observe(root.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class'] });

    loadSprite().catch(() => {
        // The icon font stays visible as the fallback.
        root.documentElement.classList.add('pmm-icons-font');
        pending.clear();
    });
}
