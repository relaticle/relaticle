/**
 * Behaviour for the documentation shell: search over the Pagefind index the
 * deploy builds, copy buttons on code blocks, and the on-this-page rail.
 *
 * Search is exposed on `window` because the shell drives it from Alpine.
 */

const PAGE_LIMIT = 8;
const SECTION_LIMIT = 2;
const PAGEFIND_URL = '/pagefind/pagefind.js';

// Counting each word once per page and weighting the category topic put the page of every
// hub question's search words first in 32 of 32 locale cases, where Pagefind's defaults put 31.
const RANKING = { pageLength: 0.25, termFrequency: 0, metaWeights: { topic: 3 } };

let pagefind = null;
let stopWords = new Set();

const MISS_DELAY_MS = 800;
const reportedMisses = new Set();
let missTimer = null;

function normalizedQuery(query) {
    return query.toLowerCase().replace(/\s+/g, ' ').trim();
}

// Pagefind runs in the browser, so the server hears of a search that found nothing only through this beacon.
function sendMiss(term, endpoint) {
    reportedMisses.add(term);

    const data = new FormData();
    data.set('_token', document.querySelector('meta[name=csrf-token]')?.content ?? '');
    data.set('query', term);
    data.set('locale', document.documentElement.lang);

    navigator.sendBeacon?.(endpoint, data);
}

// Pagefind wraps matches in <mark>. An inert template decodes the rest as text,
// so nothing from the index ever renders as markup.
function excerptSegments(excerpt) {
    const template = document.createElement('template');
    template.innerHTML = excerpt;

    return [...template.content.childNodes].map((node) => ({ text: node.textContent, mark: node.nodeName === 'MARK' }));
}

// Pagefind keeps only pages that hold every word, so a typed question's "how" or "I" would empty the results.
function searchTerm(query) {
    const term = query.trim();
    const words = term.split(/\s+/).filter((word) => {
        const bare = word.toLowerCase().replace(/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/gu, '');

        return bare.length > 1 && !stopWords.has(bare);
    });

    return term.includes('"') || words.length === 0 ? term : words.join(' ');
}

const matchWeight = (section) => section.weighted_locations.reduce((total, location) => total + location.balanced_score, 0);

// One row for the page, then its best matching sections under it, so a page's title shows once.
function pageRows(page) {
    const lead = page.sub_results.find((section) => section.url === page.url);
    const sections = page.sub_results
        .filter((section) => section !== lead)
        .sort((first, second) => matchWeight(second) - matchWeight(first))
        .slice(0, SECTION_LIMIT);

    return [
        {
            id: page.url,
            url: page.url,
            kind: 'page',
            title: page.meta.title,
            crumb: page.meta.crumb === page.meta.title ? '' : page.meta.crumb,
            snippet: lead ? excerptSegments(lead.excerpt) : [],
        },
        ...sections.map((section) => ({
            id: section.url,
            url: section.url,
            kind: 'section',
            page: page.meta.title,
            title: section.title,
            crumb: '',
            snippet: excerptSegments(section.excerpt),
        })),
    ];
}

const ANSWER_POLL_MS = 1500;
// The chat watchdog's window: past it the turn is reported as still working, never waited on forever.
const ANSWER_WAIT_MS = 125000;
const ANSWER_TAGS = ['p', 'br', 'hr', 'blockquote', 'pre', 'code', 'em', 'strong', 'del', 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'table', 'thead', 'tbody', 'tr', 'th', 'td'];
const DOCS_PATH = /^\/([a-z]{2}\/)?(help|developers)(\/|$|[?#])/;

let answerRenderer = null;

function loadAnswerRenderer() {
    answerRenderer ??= Promise.all([import('marked'), import('dompurify')])
        .then(([{ marked }, { default: DOMPurify }]) => ({ marked, DOMPurify }));

    return answerRenderer;
}

// A relative docs path stays on this host; any other relative path is an app page, such as a record.
function settleLink(link, appOrigin) {
    const href = link.getAttribute('href') ?? '';
    let url = null;

    if (href === '') {
        link.removeAttribute('href');

        return;
    }

    try {
        url = new URL(href, href.startsWith('/') && !DOCS_PATH.test(href) ? appOrigin : window.location.origin);
    } catch {}

    if (url === null || !['http:', 'https:'].includes(url.protocol)) {
        link.removeAttribute('href');

        return;
    }

    link.href = url.href;

    if (url.origin !== window.location.origin) {
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
    }
}

async function renderAnswer(text, appOrigin) {
    const { marked, DOMPurify } = await loadAnswerRenderer();
    const markdown = text
        .replace(/^[ \t]*\{\{block:\d+\}\}[ \t]*$/gm, '')
        .replace(/\[([^\]]+)\]\(null\)/g, '$1');
    const fragment = DOMPurify.sanitize(marked.parse(markdown), {
        ALLOWED_TAGS: ANSWER_TAGS,
        ALLOWED_ATTR: ['href', 'title', 'align'],
        RETURN_DOM_FRAGMENT: true,
    });

    fragment.querySelectorAll('a').forEach((link) => settleLink(link, appOrigin));

    const container = document.createElement('div');
    container.append(fragment);

    return container.innerHTML;
}

async function answerRequest(url, options = {}) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
            ...(options.headers ?? {}),
        },
    });

    return { status: response.status, body: await response.json().catch(() => ({})) };
}

function refusal({ status, body }, text) {
    if (status === 401 || status === 419) {
        return { message: text.reload, actionUrl: null };
    }

    return {
        message: typeof body.message === 'string' && body.error ? body.message : text.error,
        actionUrl: body.top_up_url ?? body.upgrade_url ?? null,
    };
}

function answerPanel(config) {
    return {
        answer: { status: 'idle', question: '', html: '', message: '', continueUrl: null, actionUrl: null },
        answerCalls: 0,

        init() {
            this.$watch('query', (query) => {
                if (!['sending', 'running'].includes(this.answer.status) && query.trim() === '') {
                    this.answer = { status: 'idle', question: '', html: '', message: '', continueUrl: null, actionUrl: null };
                }
            });
        },

        canAsk() {
            const question = this.query.trim();

            return question.length >= 3 && !['sending', 'running'].includes(this.answer.status) && question !== this.answer.question;
        },

        async ask() {
            const call = ++this.answerCalls;
            const question = this.query.trim();
            const current = () => call === this.answerCalls;

            this.answer = { status: 'sending', question, html: '', message: '', continueUrl: null, actionUrl: null };

            const started = await answerRequest(config.store, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ query: question }),
            }).catch(() => ({ status: 0, body: {} }));

            if (!current()) {
                return;
            }

            if (started.status !== 200) {
                this.answer = { ...this.answer, status: 'error', ...refusal(started, config.text) };

                return;
            }

            this.answer = { ...this.answer, status: 'running', continueUrl: started.body.continue_url };
            await this.followAnswer(`${config.store}/${started.body.conversation_id}`, current);
        },

        async followAnswer(url, current) {
            const deadline = Date.now() + ANSWER_WAIT_MS;

            while (current()) {
                await new Promise((resolve) => setTimeout(resolve, ANSWER_POLL_MS));

                const reply = await answerRequest(url).catch(() => ({ status: 0, body: {} }));

                if (!current()) {
                    return;
                }

                if (reply.status === 404) {
                    this.answer = { ...this.answer, status: 'failed', message: config.text.failed };

                    return;
                }

                if (reply.status === 200 && reply.body.status !== 'running') {
                    await this.settleAnswer(reply.body);

                    return;
                }

                if (Date.now() >= deadline) {
                    this.answer = { ...this.answer, status: 'timeout', message: config.text.timeout };

                    return;
                }
            }
        },

        async settleAnswer({ status, answer, continue_url: continueUrl }) {
            const appOrigin = new URL(continueUrl, window.location.origin).origin;
            const html = status === 'done' && answer ? await renderAnswer(answer, appOrigin) : '';

            this.answer = { ...this.answer, status, html, continueUrl, message: config.text[status] ?? '' };
        },
    };
}

window.RelaticleDocs = {
    answerPanel,

    // Moves only the container, never the window, so a linked heading keeps its place.
    revealCurrent(container) {
        const current = container?.querySelector('a[aria-current="page"]');

        if (!current) {
            return;
        }

        const centre = () => {
            const offset = current.getBoundingClientRect().top - container.getBoundingClientRect().top;
            container.scrollTop += offset - (container.clientHeight - current.offsetHeight) / 2;

            return container.scrollTop;
        };
        const placed = centre();

        // A web font that swaps in after load rewraps the links; re-centre unless the reader has scrolled.
        document.fonts?.ready.then(() => container.scrollTop === placed && centre());
    },

    async loadSearch() {
        const module = await import(/* @vite-ignore */ PAGEFIND_URL);
        stopWords = new Set(JSON.parse(document.querySelector('[data-search-stop-words]')?.dataset.searchStopWords ?? '[]'));
        await module.options({ ranking: RANKING });
        await module.init();

        pagefind = module;

        return (await module.filters()).area ?? {};
    },

    noteMiss(query, endpoint) {
        const term = normalizedQuery(query);

        if (term !== '' && !reportedMisses.has(term)) {
            missTimer = setTimeout(() => sendMiss(term, endpoint), MISS_DELAY_MS);
        }
    },

    async search(query, area) {
        clearTimeout(missTimer);

        const term = searchTerm(query);

        if (pagefind === null || term === '') {
            return [];
        }

        const response = await pagefind.search(term, { filters: area === '' ? {} : { area } });
        const pages = await Promise.all(response.results.slice(0, PAGE_LIMIT).map((result) => result.data()));

        return pages.flatMap(pageRows);
    },
};

const COPY_ICON = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>';
const CHECK_ICON = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>';

function addCopyButtons(root) {
    const copyLabel = root.dataset.copyLabel;

    root.querySelectorAll('pre').forEach((pre) => {
        if (pre.parentElement?.classList.contains('code-block-wrapper')) {
            return;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'code-block-wrapper';
        pre.parentNode.insertBefore(wrapper, pre);
        wrapper.appendChild(pre);

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'code-copy';
        button.setAttribute('aria-label', copyLabel);
        button.innerHTML = COPY_ICON;

        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(pre.querySelector('code')?.innerText ?? pre.innerText);
                button.classList.add('copied');
                button.innerHTML = CHECK_ICON;
                setTimeout(() => {
                    button.classList.remove('copied');
                    button.innerHTML = COPY_ICON;
                }, 1500);
            } catch {
                // Clipboard denied (insecure context or blocked permission).
                // The code is still selectable, so there is nothing to recover.
            }
        });

        wrapper.appendChild(button);
    });
}

const TAB_STORAGE_PREFIX = 'relaticle.docs.tab:';

function rememberedTab(key) {
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
}

function rememberTab(key, title) {
    try {
        localStorage.setItem(key, title);
    } catch {
        // Storage blocked (private mode or a full quota): the choice lasts for this page only.
    }
}

const tabGroups = [];

// A repeated title gets its occurrence number, so restoring a choice never lands on its twin.
function tabKeys(labels) {
    return labels.map((label, position) => `${label}#${labels.slice(0, position).filter((earlier) => earlier === label).length}`);
}

function buildTabList(panels, titles, labels, index) {
    const tablist = document.createElement('div');
    tablist.setAttribute('role', 'tablist');
    tablist.className = 'doc-tablist';

    const buttons = panels.map((panel, position) => {
        const button = document.createElement('button');
        const id = `doc-tabs-${index}-${position}`;
        button.type = 'button';
        button.id = `${id}-tab`;
        button.textContent = labels[position];
        button.setAttribute('role', 'tab');
        button.setAttribute('aria-controls', `${id}-panel`);
        panel.id = `${id}-panel`;
        panel.setAttribute('role', 'tabpanel');
        panel.setAttribute('aria-labelledby', button.id);
        panel.tabIndex = 0;
        titles[position].hidden = true;
        tablist.appendChild(button);

        return button;
    });

    return { tablist, buttons };
}

function tabFromKey(event, buttons) {
    const current = buttons.indexOf(document.activeElement);
    const last = buttons.length - 1;
    const next = { ArrowRight: current + 1, ArrowLeft: current - 1, Home: 0, End: last }[event.key];

    if (current === -1 || next === undefined) {
        return -1;
    }

    return next > last ? 0 : next < 0 ? last : next;
}

function enhanceTabGroup(group, index) {
    const panels = [...group.children].filter((child) => child.classList.contains('doc-tab'));
    const titles = panels.map((panel) => panel.querySelector(':scope > .doc-tab-title'));

    if (panels.length < 2 || titles.some((title) => title === null)) {
        return;
    }

    const labels = titles.map((title) => title.textContent.trim());
    const keys = tabKeys(labels);
    const storageKey = TAB_STORAGE_PREFIX + labels.join('|');
    const { tablist, buttons } = buildTabList(panels, titles, labels, index);

    const select = (position, { focus = false, remember = false } = {}) => {
        buttons.forEach((button, current) => {
            const active = current === position;
            button.setAttribute('aria-selected', active ? 'true' : 'false');
            button.tabIndex = active ? 0 : -1;
            panels[current].hidden = !active;
        });

        if (focus) {
            buttons[position].focus();
        }

        if (remember) {
            rememberTab(storageKey, keys[position]);
        }
    };

    tablist.addEventListener('click', (event) => {
        const position = buttons.indexOf(event.target.closest('[role="tab"]'));

        if (position !== -1) {
            select(position, { remember: true });
        }
    });

    tablist.addEventListener('keydown', (event) => {
        const position = tabFromKey(event, buttons);

        if (position !== -1) {
            event.preventDefault();
            select(position, { focus: true, remember: true });
        }
    });

    group.insertBefore(tablist, group.firstChild);
    group.dataset.enhanced = '';
    select(Math.max(0, keys.indexOf(rememberedTab(storageKey))));
    tabGroups.push({ panels, select });
}

function revealHashTarget() {
    let id = window.location.hash.slice(1);

    try {
        id = decodeURIComponent(id);
    } catch {}

    const target = id === '' ? null : document.getElementById(id);

    if (!target) {
        return;
    }

    let switched = false;

    for (const { panels, select } of tabGroups) {
        const position = panels.findIndex((panel) => panel.contains(target));

        if (position !== -1 && panels[position].hidden) {
            select(position);
            switched = true;
        }
    }

    if (switched) {
        target.scrollIntoView();
    }
}

function trackTableOfContents() {
    const toc = document.getElementById('docs-toc');

    if (!toc) {
        return;
    }

    const targets = [...toc.querySelectorAll('a[href^="#"]')]
        .map((link) => {
            const anchor = document.getElementById(decodeURIComponent(link.getAttribute('href').slice(1)));

            // The renderer puts the id on a permalink anchor inside the
            // heading, and that anchor is absolutely positioned, so measure the
            // heading instead.
            return anchor ? { link, anchor, element: anchor.closest('h2, h3, h4') ?? anchor } : null;
        })
        .filter(Boolean);

    if (targets.length === 0) {
        return;
    }

    const bar = document.querySelector('[data-docs-toc-bar]');
    const barLinks = new Map([...(bar?.querySelectorAll('a[href^="#"]') ?? [])].map((link) => [link.getAttribute('href'), link]));
    const barCurrent = bar?.querySelector('[data-docs-toc-current]');
    let active = null;

    const sync = () => {
        // A heading scrolled to lands at the page's scroll padding plus its anchor's scroll margin, so the line follows the CSS.
        const threshold = parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop)
            + parseFloat(getComputedStyle(targets[0].anchor).scrollMarginTop) + 8;
        let current = targets[0];

        for (const target of targets) {
            if (target.element.getBoundingClientRect().top <= threshold) {
                current = target;
            }
        }

        if (current === active) {
            return;
        }

        const linksOf = (target) => [target.link, barLinks.get(target.link.getAttribute('href'))].filter(Boolean);

        if (active) {
            linksOf(active).forEach((link) => link.removeAttribute('data-active'));
        }

        linksOf(current).forEach((link) => link.setAttribute('data-active', ''));

        if (barCurrent) {
            barCurrent.textContent = current.link.textContent.trim();
        }

        active = current;
    };

    let queued = false;

    const onScroll = () => {
        if (queued) {
            return;
        }

        queued = true;
        requestAnimationFrame(() => {
            queued = false;
            sync();
        });
    };

    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll, { passive: true });
    sync();
}

document.addEventListener('DOMContentLoaded', () => {
    const content = document.getElementById('documentation-content');

    if (content) {
        addCopyButtons(content);
        content.querySelectorAll('.doc-tabs, .doc-code-group').forEach(enhanceTabGroup);
        revealHashTarget();
        window.addEventListener('hashchange', revealHashTarget);
    }

    trackTableOfContents();
});
