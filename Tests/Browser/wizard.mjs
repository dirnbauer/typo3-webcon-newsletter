/**
 * Walks the seven steps of the wizard in a dry run with the keyboard only, scans every step for
 * accessibility violations and expects the issue to end as "Scheduled".
 *
 * It needs a running backend and writes one issue, so it is not part of the PHPUnit suites:
 *
 *   NEWSLETTER_BASE=https://example.ddev.site NEWSLETTER_USER=editor \
 *   NEWSLETTER_PASSWORD_FILE=/path/to/file NEWSLETTER_SITE=my-site NEWSLETTER_PRESET=evergreen \
 *   node Tests/Browser/wizard.mjs
 *
 * The site must run in the dry run, and NEWSLETTER_PRESET names a prepared selection of it
 * (plugin.tx_webconnewsletter.settings.presets) whose records all have a text. Playwright and
 * axe-core are taken from NEWSLETTER_NODE_MODULES, by default the node_modules of the working directory.
 */
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const env = (name, fallback) => {
  const value = process.env[name] ?? fallback;
  if (value === undefined) {
    throw new Error(`Set ${name}.`);
  }
  return value;
};
const base = env('NEWSLETTER_BASE').replace(/\/$/, '');
const modules = resolve(env('NEWSLETTER_NODE_MODULES', 'node_modules'));
const require = createRequire(modules + '/');
const { chromium } = require('playwright');
const axeSource = readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const password = readFileSync(env('NEWSLETTER_PASSWORD_FILE'), 'utf8').trim();
const site = env('NEWSLETTER_SITE');
const preset = env('NEWSLETTER_PRESET');
const name = 'Keyboard walk ' + new Date().toISOString().slice(0, 19).replace('T', ' ');

const browser = await chromium.launch();
const context = await browser.newContext({ ignoreHTTPSErrors: true, locale: 'en-US', viewport: { width: 1280, height: 900 } });
const page = await context.newPage();
const problems = [];
page.on('pageerror', (error) => problems.push('Script error: ' + error.message));

const check = (condition, message) => {
  if (!condition) {
    problems.push(message);
  }
};

/** The module's document: the backend shows a module in a frame. */
const frame = async () => {
  for (let i = 0; i < 150; i++) {
    const found = page.frames().find((f) => f !== page.mainFrame() && /\/module\/content\/newsletter/.test(f.url()));
    if (found) {
      try {
        await found.waitForLoadState('load');
        await found.waitForSelector('body');
        return found;
      } catch {
        // The frame navigated meanwhile: look again.
      }
    }
    await page.waitForTimeout(100);
  }
  throw new Error('The newsletter module did not open.');
};

/** Presses Tab until the focus is on the element. No pointer is used anywhere in this walk. */
const tabTo = async (selector) => {
  const f = await frame();
  for (let i = 0; i < 400; i++) {
    if (await f.evaluate((s) => document.activeElement?.matches(s) ?? false, selector)) {
      return;
    }
    await page.keyboard.press('Tab');
  }
  throw new Error(`Tab never reached ${selector} in "${await f.locator('h1').innerText()}".`);
};

/** Presses a key that submits the form and waits for the page that follows. */
const submit = async (key = 'Enter') => {
  const f = await frame();
  await f.evaluate(() => {
    window.nlBefore = true;
  });
  await page.keyboard.press(key);
  await page.waitForFunction(() => {
    const inner = document.querySelector('#typo3-contentIframe')?.contentWindow;
    try {
      return inner && !inner.nlBefore && inner.document.readyState === 'complete' && inner.document.body?.children.length > 0;
    } catch {
      return false;
    }
  }, null, { timeout: 90000 });
  await page.waitForTimeout(300);
  return frame();
};

/** After a step change the heading has the focus and no rule of WCAG 2.2 A or AA is broken. */
const arrive = async (heading) => {
  const f = await frame();
  const state = await f.evaluate(() => ({
    heading: document.querySelector('h1')?.innerText ?? '',
    errors: document.querySelector('#nl-errors')?.innerText ?? '',
    focus: document.activeElement?.id ?? '',
    sideways: document.documentElement.scrollWidth > window.innerWidth,
  }));
  check(state.heading === heading, `Expected "${heading}", found "${state.heading}". ${state.errors}`);
  check(state.focus === 'nl-heading', `${heading}: the focus is on "${state.focus}", not on the heading.`);
  check(!state.sideways, `${heading}: the page scrolls sideways.`);
  await f.evaluate(axeSource);
  const result = await f.evaluate(() => window.axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] }));
  for (const violation of result.violations) {
    problems.push(`${heading}: ${violation.id} (${violation.nodes.length}): ${violation.nodes[0].target.join(' ')} – ${violation.help}`);
  }
  console.log(`${heading}: ${result.violations.length} violations, ${result.passes.length} rules passed`);
  return f;
};

const next = async () => {
  await tabTo('button[value="next"]');
  return submit();
};

try {
  // Sign in and open a new issue. The password provider of the core, not single sign-on.
  await page.goto(base + '/typo3/login?loginProvider=1433416747');
  await page.locator('#t3-username').focus();
  await page.keyboard.type(env('NEWSLETTER_USER'));
  await page.keyboard.press('Tab');
  await page.keyboard.type(password);
  await page.keyboard.press('Enter');
  await page.waitForURL(/module|main/);
  await page.waitForSelector('[data-modulemenu-identifier="webcon_newsletter"]', { state: 'attached' });
  const module = await page.evaluate(() => {
    const entry = document.querySelector('[data-modulemenu-identifier="webcon_newsletter"]');
    return entry.getAttribute('href') || entry.dataset.link;
  });
  await page.goto(base + module.replace('/content/newsletter?', '/content/newsletter/issues/wizard?') + '&site=' + encodeURIComponent(site));

  let f = await arrive('Step 1 of 7: Issue');
  await tabTo('#title');
  await page.keyboard.press('ControlOrMeta+a');
  await page.keyboard.type(name);
  // Enter in a text field saves the draft and stays.
  f = await submit();
  check((await f.locator('h1').innerText()) === 'Step 1 of 7: Issue', 'Enter in a field left step 1.');
  f = await next();

  f = await arrive('Step 2 of 7: Content');
  await tabTo('#preset-' + preset);
  await page.keyboard.press('Space');
  await tabTo('button[value="collect"]');
  f = await submit();
  check((await f.locator('input[name="include[]"]').count()) > 0, 'Collecting found no item.');
  // A record of an earlier issue comes unticked, so a second run of this walk has to tick it.
  if ((await f.locator('input[name="include[]"]:checked').count()) === 0) {
    await tabTo('input[name="include[]"]');
    await page.keyboard.press('Space');
  }
  f = await next();

  f = await arrive('Step 3 of 7: Texts');
  f = await next();

  f = await arrive('Step 4 of 7: Recipients');
  await tabTo('input[name="lists[]"]');
  if (!(await f.locator('input[name="lists[]"]').first().isChecked())) {
    await page.keyboard.press('Space');
  }
  await tabTo('#consent');
  await page.keyboard.press('Space');
  f = await next();

  f = await arrive('Step 5 of 7: Design');
  f = await next();

  f = await arrive('Step 6 of 7: Checks');
  check((await f.locator('.nl-check--blocking').count()) === 0, 'A check blocks the hand-over: ' + (await f.locator('.nl-check--blocking').allInnerTexts()).join(' | '));
  f = await next();

  f = await arrive('Step 7 of 7: Hand-over');
  await tabTo('button[value="approve"]');
  f = await submit();
  check((await f.evaluate(() => document.activeElement?.id)) === 'handover', 'After the approval the focus is not on the hand-over.');
  const day = new Date(Date.now() + 3 * 86400000);
  const two = (number) => String(number).padStart(2, '0');
  await tabTo('#send_at');
  // The year takes up to six digits, so the arrow key moves on to the hour.
  await page.keyboard.type(two(day.getMonth() + 1) + two(day.getDate()) + day.getFullYear());
  await page.keyboard.press('ArrowRight');
  await page.keyboard.type('0930A');
  check((await f.locator('#send_at').inputValue()).endsWith('T09:30'), 'The time of sending was not typed: "' + (await f.locator('#send_at').inputValue()) + '".');
  await tabTo('button[value="schedule"]');
  f = await submit();

  const heading = await f.locator('h1').innerText();
  check(heading.includes(name) && heading.includes('Scheduled'), `The issue did not end as scheduled: "${heading}". ${await f.locator('#nl-errors').innerText().catch(() => '')}`);
  check((await f.locator('body').innerText()).includes('Dry run'), 'The detail screen does not say that this was a dry run.');
} catch (error) {
  problems.push(error.message);
} finally {
  await browser.close();
}

if (problems.length > 0) {
  console.error(problems.join('\n'));
  process.exit(1);
}
console.log('OK: seven steps with the keyboard only, issue scheduled in the dry run.');
