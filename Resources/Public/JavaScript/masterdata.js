/**
 * Master data form: warns before unsaved changes are lost, and brings a message into view.
 * The form works without this file.
 */
const form = document.getElementById('newsletter-masterdata');
if (form) {
  let dirty = form.dataset.dirty === '1';
  let saving = false;
  const note = document.getElementById('newsletter-unsaved');
  const mark = () => {
    dirty = true;
    if (note) {
      note.hidden = false;
    }
  };
  form.addEventListener('input', mark);
  form.addEventListener('change', mark);
  form.addEventListener('submit', () => {
    saving = true;
  });
  window.addEventListener('beforeunload', (event) => {
    if (dirty && !saving) {
      event.preventDefault();
    }
  });

  // After a failed save the list of errors is the first thing to read.
  const errors = document.getElementById('newsletter-errors');
  if (errors) {
    errors.focus();
  }

  // A link to a field inside a closed block opens the block first.
  const reveal = () => {
    const target = location.hash.length > 1 ? document.getElementById(location.hash.slice(1)) : null;
    const block = target ? target.closest('details') : null;
    if (block && !block.open) {
      block.open = true;
      target.scrollIntoView();
    }
  };
  window.addEventListener('hashchange', reveal);
  reveal();
}
