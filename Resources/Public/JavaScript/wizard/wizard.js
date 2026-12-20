/**
 * Issues module and wizard. Every step works without this file: it adds focus handling,
 * character counters, the record picker, AI drafts without a page load and confirm dialogs.
 */
import Modal from '@typo3/backend/modal.js';
import { SeverityEnum } from '@typo3/backend/enum/severity.js';
import { MessageUtility } from '@typo3/backend/utility/message-utility.js';
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';

const root = document.querySelector('[data-nl-wizard]');
const form = document.getElementById('nl-form');

const fill = (pattern, values) => pattern.replace(/\{(\w+)\}/g, (match, key) => (key in values ? String(values[key]) : match));

/** ICU plural patterns reach the script unformatted; only the simple one/other form is used here. */
const plural = (pattern, count) => {
  const found = pattern.match(/^\{count, plural, one \{(.*?)\} other \{(.*?)\}\}(.*)$/s);
  if (!found) {
    return fill(pattern, { count });
  }
  return (count === 1 ? found[1] : found[2]).replace('#', String(count)) + found[3];
};

/** A field can be a wrapper (editor, group of ticks): then its first control takes the focus. */
const focusTarget = (id) => {
  const element = document.getElementById(id);
  if (!element) {
    return null;
  }
  if (element.matches('input:not([type=hidden]), select, textarea, button, a[href], [tabindex]')) {
    return element;
  }
  return element.querySelector('[contenteditable=true], input:not([type=hidden]), select, textarea, button') || element;
};

const focus = (id) => {
  const target = focusTarget(id);
  if (!target) {
    return false;
  }
  if (!target.matches('input, select, textarea, button, a[href], [tabindex], [contenteditable=true]')) {
    target.setAttribute('tabindex', '-1');
  }
  target.focus();
  target.scrollIntoView({ block: 'center' });
  return true;
};

function initFocus() {
  const wanted = root.dataset.nlFocus;
  if (wanted) {
    // The heading sits at the top anyway: scrolling there would hide the steps above it.
    if (wanted === 'nl-heading') {
      document.getElementById('nl-heading')?.focus({ preventScroll: true });
    } else if (!focus(wanted)) {
      document.getElementById('nl-heading')?.focus({ preventScroll: true });
    }
  }
  document.querySelectorAll('[data-nl-error-link]').forEach((link) => {
    link.addEventListener('click', (event) => {
      if (focus(link.getAttribute('href').slice(1))) {
        event.preventDefault();
      }
    });
  });
}

function initCounters(scope = document) {
  scope.querySelectorAll('[data-nl-count]').forEach((input) => {
    const output = document.getElementById(input.dataset.nlCountTarget);
    if (!output || input.dataset.nlCounting) {
      return;
    }
    input.dataset.nlCounting = '1';
    const max = Number(input.dataset.nlCount);
    const advice = Number(input.dataset.nlCountAdvice || 0);
    const update = () => {
      const count = Array.from(input.value).length;
      let pattern = output.dataset.nlCountText;
      if (count > max) {
        pattern = output.dataset.nlCountOver;
      } else if (advice > 0 && count > advice && output.dataset.nlCountAdviceText) {
        pattern = output.dataset.nlCountAdviceText;
      }
      output.textContent = fill(pattern, { count, max, over: count - max, advice });
      output.classList.toggle('is-over', count > max);
      output.classList.toggle('is-advice', count <= max && advice > 0 && count > advice);
    };
    input.addEventListener('input', update);
    update();
  });
}

// Preview the selection without saving a change or losing the chosen device.
function initDesign() {
  const panel = document.querySelector('.nl-design-preview');
  if (!panel) {
    return;
  }
  const frame = panel.querySelector('iframe.nl-frame');
  const update = (link, preset) => {
    const url = new URL(link);
    url.searchParams.set('preset', preset);
    return url.href;
  };
  document.querySelectorAll('input[name="preset"]').forEach((radio) => {
    radio.addEventListener('change', () => {
      if (!radio.checked) {
        return;
      }
      if (!frame) {
        window.location.assign(update(window.location.href, radio.value));
        return;
      }
      frame.src = update(frame.src, radio.value);
      panel.querySelectorAll('.nl-switch a, .nav-tabs a').forEach((link) => {
        link.href = update(link.href, radio.value);
      });
    });
  });
}

function initToggles() {
  document.querySelectorAll('[data-nl-toggle]').forEach((box) => {
    const target = document.getElementById(box.dataset.nlToggle);
    if (!target) {
      return;
    }
    const update = () => {
      target.hidden = !box.checked;
    };
    box.addEventListener('change', update);
    update();
  });
}

function initPickers() {
  const kindField = document.querySelector('[data-nl-add-kind]');
  const valueField = document.querySelector('[data-nl-add-value]');
  if (!kindField || !valueField) {
    return;
  }
  let opener = null;
  document.querySelectorAll('[data-nl-pick]').forEach((button) => {
    button.addEventListener('click', () => {
      const base = top.TYPO3?.settings?.Wizards?.elementBrowserUrl;
      if (!base) {
        return;
      }
      opener = button;
      const url = new URL(base, window.location.origin);
      url.searchParams.set('mode', 'db');
      url.searchParams.set('fieldReference', 'nl-' + button.dataset.nlPick);
      url.searchParams.set('allowedTypes', button.dataset.nlPickTable);
      // The tree opens at the site, not at the top of the installation.
      url.searchParams.set('expandPage', button.dataset.nlPickStart);
      Modal.advanced({
        type: Modal.types.iframe,
        title: button.dataset.nlPickTitle,
        content: url.toString(),
        size: Modal.sizes.large,
      });
    });
  });
  window.addEventListener('message', (event) => {
    if (!opener || !MessageUtility.verifyOrigin(event.origin) || event.data?.actionName !== 'typo3:elementBrowser:elementAdded') {
      return;
    }
    if (event.data.fieldName !== 'nl-' + opener.dataset.nlPick) {
      return;
    }
    kindField.value = opener.dataset.nlPick;
    valueField.value = String(event.data.value);
    Modal.dismiss();
    submit('add');
  });
}

/** Sends the form as if a button with this action had been pressed. */
function submit(action) {
  const button = document.createElement('button');
  button.type = 'submit';
  button.name = 'action';
  button.value = action;
  button.hidden = true;
  form.append(button);
  form.requestSubmit(button);
}

function showDraft(item, uid, text) {
  const slot = item.querySelector('[data-nl-draft-slot]');
  const template = document.getElementById('nl-draft-template');
  slot.innerHTML = template.innerHTML.replaceAll('__UID__', uid);
  slot.querySelector('[data-nl-draft-text]').textContent = text;
  slot.querySelector('textarea').value = text;
  item.querySelector('[data-nl-suggest-row]').hidden = true;
  initCounters(slot);
  initDraftToggles(slot);
}

async function suggest(bar, button) {
  const item = button.closest('[data-nl-item]');
  const error = item.querySelector('[data-nl-suggest-error]');
  error.textContent = '';
  button.disabled = true;
  button.setAttribute('aria-busy', 'true');
  try {
    const response = await new AjaxRequest(TYPO3.settings.ajaxUrls.webcon_newsletter_suggest).post({
      issue: bar.dataset.nlAiIssue,
      item: button.dataset.nlSuggest,
    });
    const answer = await response.resolve();
    if (!answer.ok) {
      error.textContent = answer.message;
      return false;
    }
    showDraft(item, button.dataset.nlSuggest, answer.draft);
    return true;
  } catch {
    // Without an answer the plain form does the same on the server and shows its message.
    submit(button.value);
    return false;
  } finally {
    button.disabled = false;
    button.removeAttribute('aria-busy');
  }
}

function initAi() {
  const bar = document.querySelector('[data-nl-ai]');
  if (!bar) {
    return;
  }
  const status = bar.querySelector('[data-nl-ai-status]');
  document.querySelectorAll('[data-nl-suggest]').forEach((button) => {
    button.addEventListener('click', async (event) => {
      event.preventDefault();
      if (await suggest(bar, button)) {
        focus('item-' + button.dataset.nlSuggest + '-draft');
      }
    });
  });
  const all = bar.querySelector('[data-nl-ai-all]');
  all?.addEventListener('click', async (event) => {
    event.preventDefault();
    const buttons = Array.from(document.querySelectorAll('[data-nl-suggest][data-nl-empty="1"]')).filter(
      (button) => !button.closest('[data-nl-suggest-row]').hidden,
    );
    all.disabled = true;
    let done = 0;
    let failed = 0;
    for (const [index, button] of buttons.entries()) {
      status.textContent = fill(bar.dataset.nlAiProgress, { current: index + 1, total: buttons.length });
      if (await suggest(bar, button)) {
        done++;
      } else {
        failed++;
      }
    }
    const parts = [];
    if (done > 0) {
      parts.push(plural(bar.dataset.nlAiDone, done));
    }
    if (failed > 0) {
      parts.push(plural(bar.dataset.nlAiFailed, failed));
    }
    status.textContent = parts.join(' ');
    all.disabled = false;
  });
}

function initDraftToggles(scope = document) {
  scope.querySelectorAll('[data-nl-draft-toggle]').forEach((button) => {
    const draft = button.closest('[data-nl-draft]');
    const panel = draft.querySelector('[data-nl-draft-edit]');
    // After a failed "accept the changed text" the editor has to be open again.
    if (draft.querySelector('.nl-error')) {
      panel.hidden = false;
      button.setAttribute('aria-expanded', 'true');
    }
    button.addEventListener('click', () => {
      const open = panel.hidden;
      panel.hidden = !open;
      button.setAttribute('aria-expanded', String(open));
      draft.querySelector('[data-nl-draft-accept]').hidden = open;
      if (open) {
        panel.querySelector('textarea').focus();
      }
    });
  });
}

function initConfirms() {
  document.querySelectorAll('[data-nl-confirm]').forEach((button) => {
    button.addEventListener('click', (event) => {
      if (button.dataset.nlConfirmed) {
        return;
      }
      event.preventDefault();
      const modal = Modal.confirm(button.textContent.trim(), button.dataset.nlConfirm, SeverityEnum.warning, [
        { text: TYPO3.lang?.['button.cancel'] || 'Cancel', btnClass: 'btn-default', name: 'cancel', active: true },
        { text: button.dataset.nlConfirmOk, btnClass: 'btn-warning', name: 'ok' },
      ]);
      modal.addEventListener('button.clicked', (clicked) => {
        const name = clicked.target.getAttribute('name');
        modal.hideModal();
        if (name === 'ok') {
          button.dataset.nlConfirmed = '1';
          button.form.requestSubmit(button);
        }
      });
    });
  });
}

if (root) {
  initFocus();
  initCounters();
  initToggles();
  initDesign();
  initDraftToggles();
  initConfirms();
  if (form) {
    form.addEventListener('submit', (event) => {
      if (form.getAttribute('aria-busy') === 'true') {
        event.preventDefault();
      } else if (event.submitter?.dataset.nlPicture) {
        form.setAttribute('aria-busy', 'true');
        event.submitter.nextElementSibling.textContent = event.submitter.dataset.nlPicture;
        event.submitter.classList.add('disabled');
      }
    });
    initPickers();
    initAi();
  }
}
