// Retakes the help center screenshots in public/help-assets from the showcase persona.
//
//   php artisan local:seed --only=showcase
//   node bin/help-screenshots.mjs [--only=<name>,<name>] [--out=<dir>]
//
// Seed before every run: the import shots create Ramp and Retool, and a second run would update them.
// The second import shot continues the first, so --only takes both or neither.
//
// Every shot is a 2x lossless PNG of a real screen, cropped to the part its page talks about. Needs oxipng.
// APP_URL defaults to this checkout's .env. Herd's Studio badge is blocked, and a stale
// public/hot (a Vite dev server the app's CSP rejects) stops the run before it shoots unstyled pages.
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../', import.meta.url));
const argument = (name) => process.argv.find((arg) => arg.startsWith(`--${name}=`))?.split('=')[1];
const only = argument('only')?.split(',');
const out = path.resolve(argument('out') ?? path.join(root, 'public/help-assets'));
const base = (process.env.APP_URL ?? fs.readFileSync(path.join(root, '.env'), 'utf8').match(/^APP_URL=(.*)$/m)?.[1] ?? '').replace(/["']/g, '');
const login = 'marcus@getnorthwind.com';
const password = 'password';

if (fs.existsSync(path.join(root, 'public/hot'))) {
    throw new Error('public/hot exists: stop the Vite dev server and delete it, or every page renders unstyled');
}

// The smallest element that holds every given text, so a crop follows the layout instead of pixel offsets.
const around = (page, texts, { pad = 0, scope = 'body' } = {}) => page.evaluate(({ texts, pad, scope }) => {
    const holders = texts.map((text) => {
        const walker = document.createTreeWalker(document.querySelector(scope), NodeFilter.SHOW_TEXT);
        const matches = [];
        while (walker.nextNode()) {
            if (walker.currentNode.textContent.trim() === text && walker.currentNode.parentElement.checkVisibility()) {
                matches.push(walker.currentNode.parentElement);
            }
        }
        if (matches.length === 0) {
            throw new Error(`no visible text "${text}"`);
        }
        return matches[matches.length - 1];
    });
    let node = holders[0];
    while (!holders.every((holder) => node.contains(holder))) {
        node = node.parentElement;
    }
    const rect = node.getBoundingClientRect();
    return { x: rect.x - pad, y: rect.y - pad, width: rect.width + pad * 2, height: rect.height + pad * 2 };
}, { texts, pad, scope });

const union = (...rects) => {
    const x = Math.min(...rects.map((r) => r.x));
    const y = Math.min(...rects.map((r) => r.y));
    return { x, y, width: Math.max(...rects.map((r) => r.x + r.width)) - x, height: Math.max(...rects.map((r) => r.y + r.height)) - y };
};

const box = async (locator, pad = 0) => {
    const rect = await locator.first().boundingBox();
    if (!rect) {
        throw new Error(`nothing to crop for ${locator}`);
    }
    return { x: rect.x - pad, y: rect.y - pad, width: rect.width + pad * 2, height: rect.height + pad * 2 };
};

// The main column below the top bar, so a crop never carries the sidebar or the avatar menu.
const main = async (page, bottom) => {
    const rect = await box(page.locator('.fi-main'));
    const top = (await box(page.locator('.fi-topbar'))).height;
    return { x: rect.x, y: top, width: rect.width, height: (bottom ?? rect.y + rect.height) - top };
};

const menu = (page) => page.locator('[role="listbox"]:visible, [role="menu"]:visible').last();
const person = async (page, go, name, tab, ready) => {
    await go('/people');
    await page.getByText(name, { exact: true }).first().click();
    await page.waitForLoadState('networkidle');
    const button = page.getByRole('tab', { name: new RegExp(`^${tab}`) }).first();
    await button.waitFor();
    await page.waitForTimeout(800);
    await button.click();
    await page.waitForFunction((el) => el.classList.contains('fi-active'), await button.elementHandle());
    await page.waitForLoadState('networkidle');
    await page.getByText(ready).first().waitFor({ timeout: 20000 });
    await page.waitForTimeout(500);
};
// The main column down to its lowest visible text, so a record page ends where its content does.
const record = async (page) => {
    const column = await main(page);
    const bottom = await page.evaluate(() => Math.max(...[...document.querySelectorAll('.fi-main *')]
        .filter((el) => el.childElementCount === 0 && el.textContent.trim() !== '' && el.checkVisibility({ opacityProperty: true, visibilityProperty: true }))
        .map((el) => el.getBoundingClientRect().bottom)));
    return { ...column, height: Math.min(bottom + 32, column.y + column.height) - column.y };
};
const attribute = async (page, go, entity, name) => {
    await go(`/workspace/custom-attributes?currentEntityType=${entity}`);
    const row = page.locator('[x-sortable-item]').filter({ has: page.getByText(name, { exact: true }) }).first();
    await row.getByRole('button', { name: 'Actions' }).click();
    await row.getByRole('menuitem', { name: 'Edit' }).click();
    await page.locator('.fi-modal-window:visible').first().waitFor();
    await page.waitForTimeout(600);
    await page.evaluate(() => document.activeElement?.blur());
};
// The help column is 654px wide and shows a shot at its pixel width, so a crop narrower than this loses its 2x sharpness.
const COLUMN = 672;
const dialog = async (page) => {
    await page.evaluate(() => document.activeElement?.blur());
    const window = await box(page.locator('.fi-modal-window:visible').last());
    const width = Math.max(window.width + 96, COLUMN);
    return { x: window.x - (width - window.width) / 2, y: window.y - 24, width, height: window.height + 48 };
};
const slideOver = (page) => box(page.locator('.fi-modal-window:visible').last());
const imported = 'Name,Domain,LinkedIn\nRamp,ramp.com,https://www.linkedin.com/company/ramp\nRetool,retool.com,https://www.linkedin.com/company/retool\n';

// Each shot takes the steps its page describes, then returns the rectangle to keep.
const sequence = async (page, go, settle, name) => {
    await go('/sequences');
    await page.getByText(name, { exact: true }).first().click();
    await page.locator('[data-entry]').waitFor();
    await settle();
};
// The showcase persona has connected mailboxes and no sequence, so the shots that need both start one from the ready-made list.
// A new seed connects the mailboxes again, so a sequence from an earlier run is reviewed and allowed again.
const sendingSequence = async (page, go, settle) => {
    await go('/sequences');
    const ready = page.locator('[data-ready-made="after_demo"]');
    if (await ready.count() > 0) {
        await ready.click();
        await page.locator('[data-entry]').waitFor();
        await settle();
        await page.locator('[data-step-mode]').first().selectOption('automatic');
        await settle();
        await page.locator('[data-publish]').click();
        await page.locator('[data-turn-on]').click();
        await page.locator('[data-next][data-enroll-version]').waitFor();
    } else {
        await sequence(page, go, settle, 'After a demo');
    }
    await page.locator('[data-tab="settings"]').click();
    for (const button of [page.locator('[data-activate]:visible'), page.getByRole('button', { name: 'Allow my mailbox' })]) {
        if (await button.count() > 0) {
            await button.first().click();
            await settle();
        }
    }
};

const SHOTS = {
    'ai-assistant/approve-what-the-assistant-changes-1': async ({ page, go }) => {
        await go('');
        await page.getByText('Figma proposal follow-up', { exact: true }).first().click();
        await page.getByRole('button', { name: 'Approve' }).first().waitFor();
        await page.waitForTimeout(800);
        return around(page, ['Send updated proposal to Figma', 'Approve'], { pad: 12 });
    },
    'ai-assistant/ask-questions-about-your-data-1': async ({ page, go }) => {
        await go('');
        await page.locator('.chat-editor:visible').click();
        await page.keyboard.type('Which opportunities close this month, and who owns each one?');
        await page.waitForTimeout(300);
        return box(page.locator('form:has(.chat-editor:visible)'), 16);
    },
    'ai-assistant/choose-an-ai-model-1': async ({ page, go }) => {
        await go('');
        await page.getByRole('button', { name: 'Select AI model' }).click();
        await page.waitForTimeout(400);
        return union(await box(page.locator('form:has(.chat-editor:visible)'), 16), await box(menu(page), 16));
    },
    'ai-assistant/connect-claude-or-chatgpt-1': async ({ page, go }) => {
        await go('/settings/access-tokens');
        await page.getByText('ChatGPT', { exact: true }).first().scrollIntoViewIfNeeded();
        return around(page, ['AI Connectors', 'ChatGPT'], { pad: 16 });
    },
    'custom-attributes/add-and-manage-fields-1': async ({ page, go }) => {
        await go('/workspace/custom-attributes?currentEntityType=company');
        return around(page, ['opportunities', 'VAT Number'], { pad: 16 });
    },
    'custom-attributes/control-where-a-field-appears-1': async ({ page, go }) => {
        await attribute(page, go, 'company', 'VAT Number');
        const modal = await slideOver(page);
        const settings = await box(page.locator('.fi-modal-window:visible fieldset').filter({ hasText: 'Visible in List' }).last());
        const top = (await box(page.locator('.fi-modal-window:visible .fi-fo-field-label').first())).y - 20;
        return { x: modal.x, y: top, width: modal.width, height: settings.y + settings.height + 20 - top };
    },
    'custom-attributes/edit-the-options-in-a-select-field-1': async ({ page, go }) => {
        await attribute(page, go, 'opportunity', 'Stage');
        const add = page.locator('.fi-modal-window:visible').getByRole('button', { name: 'Add Option' });
        await add.scrollIntoViewIfNeeded();
        await page.waitForTimeout(300);
        const modal = await slideOver(page);
        const top = (await box(page.locator('.fi-modal-window:visible fieldset').filter({ hasText: 'Enable Color Options' }).last())).y - 8;
        const bottom = await box(add);
        return { x: modal.x, y: top, width: modal.width, height: bottom.y + bottom.height + 20 - top };
    },
    'email-and-calendar/choose-who-sees-your-email-1': async ({ page, go }) => {
        await person(page, go, 'Maya Patel', 'Emails', 'Request access from Sofia Alvarez');
        await page.getByText('Re: Pricing for the 40-seat rollout').first().click();
        await page.getByRole('button', { name: /Sharing/ }).first().click();
        await page.getByText('Who can see this email?').waitFor();
        await page.waitForTimeout(500);
        return dialog(page);
    },
    'email-and-calendar/read-and-reply-to-email-1': async ({ page, go }) => {
        await person(page, go, 'Maya Patel', 'Emails', 'Request access from Sofia Alvarez');
        return record(page);
    },
    'email-and-calendar/see-meetings-and-link-them-to-records-1': async ({ page, go }) => {
        await person(page, go, 'Maya Patel', 'Meetings', 'Stripe discovery call');
        return record(page);
    },
    'email-and-calendar/connect-your-google-account-1': async ({ page, go }) => {
        await go('/workspace/email');
        return around(page, ['Email and calendar accounts', 'Connect Microsoft account'], { pad: 16 });
    },
    'email-and-calendar/connect-your-microsoft-account-1': async ({ page, go }) => {
        await go('/workspace/email');
        return around(page, ['Email and calendar accounts', 'Connect Microsoft account'], { pad: 16 });
    },
    'email-and-calendar/set-workspace-email-privacy-1': async ({ page, go }) => {
        await go('/workspace/email/privacy');
        return around(page, ['Accounts', 'getnorthwind.com'], { pad: 16 }).then((r) => ({ ...r, height: r.height + 40 }));
    },
    'getting-started/find-anything-with-search-and-filters-1': async ({ page, go }) => {
        await go('');
        await page.getByRole('searchbox', { name: 'Global search' }).click();
        await page.keyboard.type('Lin');
        await page.getByText('Linear Enterprise Rollout').first().waitFor();
        await page.waitForTimeout(600);
        const results = await box(page.locator('.fi-global-search-results-ctn:visible'));
        return { x: 0, y: 0, width: COLUMN, height: results.y + results.height + 24 };
    },
    'getting-started/find-anything-with-search-and-filters-2': async ({ page, go, settle }) => {
        await go('/opportunities');
        await page.getByRole('button', { name: /switch view/ }).click();
        await page.getByText('Closing in 60 days', { exact: true }).click();
        await page.waitForURL(/view=/);
        await settle();
        return main(page, (await box(page.locator('.fi-ta-table'))).y + (await box(page.locator('.fi-ta-table'))).height + 12);
    },
    'getting-started/import-your-existing-data-1': async ({ page, go, settle }) => {
        await go('/companies');
        await page.getByRole('button', { name: 'Import / Export' }).click();
        await page.getByText('Import companies').first().click();
        await page.waitForURL(/import/);
        await page.locator('input[type="file"]').first().setInputFiles({ name: 'companies.csv', mimeType: 'text/csv', buffer: Buffer.from(imported) });
        await page.getByText('Rows found').waitFor();
        await page.getByRole('button', { name: 'Continue' }).click();
        await page.getByText('Showing sample values').waitFor();
        await settle();
        return main(page);
    },
    'getting-started/import-your-existing-data-2': async ({ page, settle }) => {
        await page.getByRole('button', { name: 'Continue' }).click();
        await page.getByText('Needs Review').first().waitFor();
        await page.getByRole('button', { name: 'Continue' }).click({ timeout: 90000 });
        await page.getByRole('button', { name: 'Start Import' }).click();
        await page.getByRole('button', { name: /^Start import$/ }).last().click();
        await page.getByText('Import Complete').waitFor({ timeout: 90000 });
        await settle();
        return main(page);
    },
    'getting-started/invite-your-team-1': async ({ page, go }) => {
        await go('/workspace/members');
        await page.getByRole('button', { name: 'Invite workspace members' }).click();
        await page.locator('.fi-modal-window:visible textarea').fill('nina@getnorthwind.com, leo@getnorthwind.com');
        await page.waitForTimeout(300);
        return dialog(page);
    },
    'getting-started/track-a-deal-through-the-pipeline-1': async ({ page, go }) => {
        await go('/opportunities/board');
        return main(page, (await box(page.getByText('Add opportunity').nth(1))).y + 52);
    },
    'getting-started/use-custom-attributes-1': async ({ page, go }) => {
        await go('/workspace/custom-attributes?currentEntityType=opportunity');
        return around(page, ['opportunities', 'Lead Source'], { pad: 16 });
    },
    'getting-started/use-custom-attributes-2': async ({ page, go }) => {
        await go('/opportunities/board');
        await page.getByRole('button', { name: 'New opportunity' }).click();
        await page.getByText('Lead Source').last().waitFor();
        await page.waitForTimeout(600);
        await page.evaluate(() => document.activeElement?.blur());
        const form = await slideOver(page);
        return { ...form, height: (await box(page.locator('.fi-modal-window:visible').getByText('Lead Source', { exact: true }))).y + 76 - form.y };
    },
    'records/company-records-1': async ({ page, go, settle }) => {
        await go('/companies');
        await page.getByText('Stripe', { exact: true }).first().click();
        await page.waitForLoadState('networkidle');
        await page.getByText('Highlights', { exact: true }).waitFor();
        await page.getByText('View all').first().waitFor();
        await settle();
        return record(page);
    },
    'sequences/create-a-sequence-1': async ({ page, go, settle }) => {
        await sequence(page, go, settle, 'Second location quote review');
        // The buttons under a message show while it is being written.
        await page.locator('.ProseMirror').getByText('Would it help to split setup').click();
        await page.locator('[data-image-input]').first().waitFor({ state: 'attached' });
        await settle();
        return union(await box(page.locator('[data-entry]'), 16), await box(page.locator('article.sequence-card').nth(1), 8));
    },
    'sequences/enroll-people-in-a-sequence-1': async ({ page, go, settle }) => {
        await sendingSequence(page, go, settle);
        await page.locator('[data-next][data-enroll-version]').click();
        for (const name of ['Priya Nair', 'Daniel Okafor']) {
            await page.locator('[data-add-record]').fill(name);
            await page.locator('[data-result]').filter({ hasText: name }).first().click();
            await settle();
        }
        await page.locator('dialog[open] [data-row]').first().click();
        await settle();
        return box(page.locator('dialog[open]'));
    },
    'sequences/see-the-results-of-a-sequence-1': async ({ page, go, settle }) => {
        await sequence(page, go, settle, 'After the warehouse expo');
        await page.locator('[data-tab="recipients"]').click();
        await page.locator('[data-insights-toggle]').click();
        await page.locator('[data-weekly-chart] canvas').waitFor();
        await settle();
        return box(page.locator('[data-insights]'));
    },
    'sequences/share-a-sequence-1': async ({ page, go, settle }) => {
        await sendingSequence(page, go, settle);
        await go('/sequences');
        await page.getByRole('button', { name: 'Actions for After a demo', exact: true }).click();
        await page.locator('[data-share-sequence]:visible').click();
        await page.locator('[data-share-everyone]').selectOption({ label: 'Can view' });
        await settle();
        if (await page.locator('[data-shared-with]').count() === 0) {
            await page.locator('[data-add-person]').click();
            await page.locator('[data-person]:visible').first().click();
            await page.locator('[data-shared-with]').waitFor();
            await settle();
        }
        return dialog(page);
    },
    'sequences/work-through-the-steps-1': async ({ page, go, settle }) => {
        await sequence(page, go, settle, 'Warehouse pilot after a demo');
        await page.locator('.fi-main').getByText(/^\s*Recipients/).first().click();
        await page.getByText('Maya Brooks', { exact: true }).first().click();
        await page.getByRole('button', { name: 'Contact made' }).waitFor();
        await settle();
        return main(page, 900);
    },
    'tasks-and-notes/use-the-task-board-1': async ({ page, go }) => {
        await go('/tasks/board');
        return main(page, (await box(page.getByText('Answer Datadog security questionnaire'))).y + 150);
    },
    'workspace/manage-members-and-roles-1': async ({ page, go }) => {
        await go('/workspace/members');
        return around(page, ['Members', 'sofia@getnorthwind.com'], { pad: 12 });
    },
    'workspace/rename-or-delete-your-workspace-1': async ({ page, go }) => {
        await go('/workspace');
        // relaticle.com routes the panel by APP_PANEL_DOMAIN, so WorkspaceUrlPrefix shows its host there, not this checkout's.
        await page.getByText(`${new URL(base).host}/app/`, { exact: true }).evaluate((el) => { el.textContent = 'app.relaticle.com/'; });
        return box(page.locator('.fi-section').filter({ hasText: 'Workspace Slug' }).last(), 16);
    },
};

// Sofia's mailbox is the Microsoft one; a wider window shows more of the pipeline and the filter row.
const AS = {
    'email-and-calendar/connect-your-microsoft-account-1': 'sofia@getnorthwind.com',
    // The owner persona carries seeded sequences, so these three need `php artisan local:seed` for it as well.
    'sequences/create-a-sequence-1': 'owner@relaticle.test',
    // The browser remembers an open Insights panel, so this shot has its own session.
    'sequences/see-the-results-of-a-sequence-1': 'admin@relaticle.test',
    'sequences/work-through-the-steps-1': 'owner@relaticle.test',
};
const SIZE = {
    'getting-started/track-a-deal-through-the-pipeline-1': { width: 1600, height: 900 },
    'getting-started/find-anything-with-search-and-filters-2': { width: 1600, height: 900 },
    'sequences/create-a-sequence-1': { width: 1280, height: 1000 },
    'sequences/see-the-results-of-a-sequence-1': { width: 1280, height: 1000 },
    'tasks-and-notes/use-the-task-board-1': { width: 1600, height: 900 },
    'email-and-calendar/read-and-reply-to-email-1': { width: 1600, height: 900 },
    'email-and-calendar/see-meetings-and-link-them-to-records-1': { width: 1600, height: 900 },
    'records/company-records-1': { width: 1600, height: 900 },
    'getting-started/import-your-existing-data-1': { width: 1280, height: 640 },
    'getting-started/import-your-existing-data-2': { width: 1280, height: 640 },
    'custom-attributes/edit-the-options-in-a-select-field-1': { width: 1280, height: 1400 },
};

const browser = await chromium.launch();
const sessions = {};
const signIn = async (email) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2, ignoreHTTPSErrors: true, colorScheme: 'light', locale: 'en-US', timezoneId: 'America/New_York' });
    await context.addInitScript(() => window.localStorage.setItem('theme', 'light'));
    await context.route('**/herd-studio/**', (route) => route.abort());
    const page = await context.newPage();
    page.setDefaultTimeout(15000);
    await page.goto(`${base}/app/login`, { waitUntil: 'networkidle' });
    await page.locator('input[id="form.email"]').fill(email);
    await page.locator('form[wire\\:submit="authenticate"] button[type="submit"]').click();
    await page.locator('input[id="form.password"]').fill(password);
    await page.locator('form[wire\\:submit="authenticate"] button[type="submit"]').click();
    await page.waitForURL((url) => !url.pathname.endsWith('/login'), { timeout: 30000 });
    const tenant = new URL(page.url()).pathname.split('/').slice(0, 3).join('/');
    const settle = async () => {
        await page.evaluate(() => document.fonts.ready);
        await page.waitForLoadState('networkidle');
        await page.waitForTimeout(500);
        await page.evaluate(() => document.getElementById('herd-ai-root')?.remove());
    };
    const go = async (route) => {
        await page.goto(`${base}${tenant}${route}`, { waitUntil: 'networkidle' });
        await settle();
    };

    return { page, go, settle };
};

const failed = [];
for (const [name, take] of Object.entries(SHOTS)) {
    if (only && !only.includes(name)) {
        continue;
    }
    const email = AS[name] ?? login;
    sessions[email] ??= await signIn(email);
    const { page, go, settle } = sessions[email];
    await page.setViewportSize(SIZE[name] ?? { width: 1280, height: 900 });
    try {
        const clip = await take({ page, go, settle });
        await page.mouse.move(0, (SIZE[name]?.height ?? 900) - 1);
        await page.waitForTimeout(200);
        const file = path.join(out, `${name}.png`);
        fs.mkdirSync(path.dirname(file), { recursive: true });
        const rounded = Object.fromEntries(Object.entries(clip).map(([key, value]) => [key, Math.round(Math.max(0, value))]));
        await page.screenshot({ path: file, clip: rounded, animations: 'disabled', caret: 'hide' });
        execFileSync('oxipng', ['-q', '-o', '4', '--strip', 'safe', file]);
        console.log(`${name} ${rounded.width * 2}x${rounded.height * 2}`);
    } catch (error) {
        failed.push(name);
        const capture = path.join(os.tmpdir(), `help-screenshots-${name.replace('/', '-')}-failed.png`);
        await page.screenshot({ path: capture }).catch(() => {});
        console.error(`${name} failed: ${error.message.split('\n')[0]} (page: ${capture})`);
    }
}

await browser.close();
process.exitCode = failed.length > 0 ? 1 : 0;
